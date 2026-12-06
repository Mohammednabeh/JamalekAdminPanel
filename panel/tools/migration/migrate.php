<?php
/**
 * Migration harness — SQLite (legacy app.db) -> MySQL (v2).
 *
 * Modes (CLI only, never from the web):
 *   php migrate.php --check     Validate mapping.json against the copied app.db
 *                               and check the migration SQL files exist.
 *   php migrate.php --dry-run   (default) Produce a diff report: row counts per
 *                               table, samples, and the KB-absorption preview
 *                               (4 confirmed prices, EGS expansion, plasmage).
 *                               Writes work/dry-run-report.{md,json}.
 *   php migrate.php --dump-sql  Emit migration-dump.sql next to the source
 *                               DB (outside the repo — live data, R17).
 *                               No live MySQL needed.
 *
 * The harness NEVER writes to the source database: every sqlite3 call opens
 * the copy with mode=ro, and the copy itself lives OUTSIDE the repo, in the
 * sibling directory jamalek-admin-panel-v2-work/ (R17 — it holds real
 * password hashes and client data, so it must never enter the tree, a
 * release zip, or git). The harness finds it there by default; --db=
 * overrides the path. Reports still go to work/ (gitignored); the SQL dump
 * (--dump-sql) is written next to the source DB, outside the repo, because
 * it is a full copy of the same live data.
 * A live MySQL server is NOT required for any mode above; --apply (real load)
 * is a later step owned by the installer (S1) and the cutover plan (S7).
 */
declare(strict_types=1);

const MIGRATION_DIR = __DIR__;
const WORK_DIR = MIGRATION_DIR . '/work';
// Live-data directory: sibling of the repo root (R17). The legacy app.db
// copy and the generated SQL dump live here, outside the project tree.
// define() (not const) because the value needs dirname() at runtime.
define('EXTERNAL_WORK_DIR', dirname(MIGRATION_DIR, 3) . '-work');
const MAPPING_FILE = MIGRATION_DIR . '/mapping.json';
const SQL_DIR = MIGRATION_DIR . '/sql';

function fail(string $msg, int $code = 1): never
{
    fwrite(STDERR, "ERROR: {$msg}\n");
    exit($code);
}

function runSqlite(string $dbUri, string $sql): array
{
    $cmd = 'sqlite3 ' . escapeshellarg($dbUri) . ' ' . escapeshellarg($sql) . ' 2>&1';
    $out = [];
    $code = 0;
    exec($cmd, $out, $code);
    if ($code !== 0) {
        fail('sqlite3 failed (' . $code . '): ' . implode("\n", $out));
    }
    return $out;
}

function sqliteValue(string $dbUri, string $sql): ?string
{
    $rows = runSqlite($dbUri, $sql);
    return $rows[0] ?? null;
}

/** Tables that must never be dumped or migrated. */
function isExcludedTable(string $table): bool
{
    return $table === '__drizzle_migrations' || str_starts_with($table, 'sqlite_');
}

function loadMapping(): array
{
    if (!is_file(MAPPING_FILE)) {
        fail('mapping.json not found at ' . MAPPING_FILE);
    }
    $data = json_decode((string) file_get_contents(MAPPING_FILE), true);
    if (!is_array($data) || !isset($data['tables'])) {
        fail('mapping.json is not valid JSON with a "tables" key.');
    }
    return $data;
}

function findSourceDb(?string $optDb): string
{
    $candidates = [];
    if ($optDb !== null) {
        $candidates[] = $optDb;
    }
    // Default: the read-only copy outside the repo (R17). No work/app.db
    // fallback — a live-data file must never be reintroduced into the tree.
    $candidates[] = EXTERNAL_WORK_DIR . '/app.db';
    foreach ($candidates as $path) {
        if (is_file($path)) {
            return $path;
        }
    }
    fail('No source database found. Place the read-only legacy app.db copy at '
        . EXTERNAL_WORK_DIR . '/app.db (outside the repo) or pass --db=path/to/app.db '
        . '(cp, never move; the original must stay untouched).');
}

/** Count soft-deleted and demo rows for a table, when the columns exist. */
function tableFlags(string $dbUri, string $table, array $columns): array
{
    $names = array_column($columns, 'name');
    $flags = ['soft_deleted' => null, 'demo' => null];
    if (in_array('deleted_at', $names, true)) {
        $flags['soft_deleted'] = (int) (sqliteValue(
            $dbUri, "SELECT COUNT(*) FROM \"{$table}\" WHERE deleted_at IS NOT NULL;") ?? 0);
    }
    if (in_array('demo', $names, true)) {
        $flags['demo'] = (int) (sqliteValue(
            $dbUri, "SELECT COUNT(*) FROM \"{$table}\" WHERE demo = 1;") ?? 0);
    }
    return $flags;
}

function cmdCheck(array $mapping, string $dbUri): void
{
    $errors = [];
    $tables = array_keys($mapping['tables']);
    $live = runSqlite($dbUri, "SELECT name FROM sqlite_master WHERE type='table';");
    foreach ($tables as $table) {
        if (!in_array($table, $live, true)) {
            $errors[] = "table missing in source DB: {$table}";
            continue;
        }
        $liveCols = runSqlite($dbUri, "PRAGMA table_info('{$table}');");
        $liveNames = [];
        foreach ($liveCols as $line) {
            $parts = explode('|', $line);
            $liveNames[] = $parts[1] ?? '';
        }
        foreach ($mapping['tables'][$table]['columns'] as $col) {
            if (!in_array($col['name'], $liveNames, true)) {
                $errors[] = "column missing in {$table}: {$col['name']}";
            }
        }
        $count = (int) (sqliteValue($dbUri, "SELECT COUNT(*) FROM \"{$table}\";") ?? -1);
        if ($count !== (int) $mapping['tables'][$table]['rows']) {
            $errors[] = "row count drift in {$table}: mapping says "
                . $mapping['tables'][$table]['rows'] . ", source has {$count}";
        }
    }
    foreach (glob(SQL_DIR . '/0*.sql') ?: [] as $file) {
        if (filesize($file) < 100) {
            $errors[] = "suspiciously small migration file: {$file}";
        }
    }
    if ($errors !== []) {
        echo "CHECK FAILED (" . count($errors) . " problems):\n";
        foreach ($errors as $e) {
            echo "  - {$e}\n";
        }
        exit(1);
    }
    echo "CHECK OK: " . count($tables) . " tables, "
        . array_sum(array_column($mapping['tables'], 'rows')) . " rows, mapping matches source.\n";
}

function sampleRows(string $dbUri, string $table, string $cols, int $limit = 2): array
{
    $lines = runSqlite($dbUri, "SELECT {$cols} FROM \"{$table}\" ORDER BY id LIMIT {$limit};");
    return $lines;
}

function cmdDryRun(array $mapping, string $dbUri): void
{
    $report = [];
    $report[] = '# Migration dry-run report (S0 — DRAFT)';
    $report[] = '';
    $report[] = 'Source: read-only copy of the legacy `app.db` kept outside the repo (sibling `jamalek-admin-panel-v2-work/app.db`).';
    $report[] = 'Target: MySQL/MariaDB utf8mb4, DDL in `sql/0001..0007` (SDD §3.5, split §3.9).';
    $report[] = 'No live MySQL is used or required for this report.';
    $report[] = '';
    $report[] = '## Row counts per table';
    $report[] = '';
    $report[] = '| table | rows | migration | soft-deleted | demo |';
    $report[] = '|---|---:|---|---|---:|---:|';
    $json = ['tables' => [], 'totals' => ['rows' => 0, 'soft_deleted' => 0, 'demo' => 0]];
    foreach ($mapping['tables'] as $name => $t) {
        $flags = tableFlags($dbUri, $name, $t['columns']);
        $report[] = sprintf('| %s | %d | %s | %s | %s |', $name, $t['rows'], $t['migration'],
            $flags['soft_deleted'] ?? 'n/a', $flags['demo'] ?? 'n/a');
        $json['tables'][] = ['table' => $name, 'rows' => $t['rows'],
            'migration' => $t['migration']] + $flags;
        $json['totals']['rows'] += (int) $t['rows'];
        $json['totals']['soft_deleted'] += (int) ($flags['soft_deleted'] ?? 0);
        $json['totals']['demo'] += (int) ($flags['demo'] ?? 0);
    }
    $report[] = '';
    $report[] = sprintf('**Total: %d rows across %d tables** (plus %d `__drizzle_migrations` bookkeeping rows, not migrated).',
        $json['totals']['rows'], count($mapping['tables']),
        (int) (sqliteValue($dbUri, "SELECT COUNT(*) FROM __drizzle_migrations;") ?? 0));
    $report[] = sprintf('Soft-deleted rows carried over: %d. Demo rows (demo=1): %d.',
        $json['totals']['soft_deleted'], $json['totals']['demo']);
    $report[] = '';
    $report[] = '## Samples (first 2 rows, key tables)';
    $report[] = '';
    foreach (['services' => 'id, kb_id, name, price_egp, price_kind, price_status',
              'bookings' => 'id, client_id, service_id, branch, status, price_egp',
              'clients' => 'id, name, phone, demo',
              'payments' => 'id, booking_id, amount, method'] as $t => $cols) {
        $report[] = "### {$t}";
        $report[] = '';
        foreach (sampleRows($dbUri, $t, $cols) as $line) {
            $report[] = '  ' . $line;
        }
        $report[] = '';
    }
    $report[] = '## KB absorption preview (one-time, KB -> system)';
    $report[] = '';
    $report[] = 'The 4 prices are CONFIRMED by the owner (2026-12-06) and are absorbed with';
    $report[] = "`price_status='confirmed'` and `price_source='kb_live_2026-12-06'`.";
    $report[] = '';
    $report[] = '| kb_id | service_id | current price | current kind/status | proposed |';
    $report[] = '|---|---|---|---|---|';
    $abs = $mapping['kb_absorption']['prices'];
    $json['kb_absorption_preview'] = [];
    foreach ($abs as $p) {
        $cur = $p['found']
            ? ($p['current']['price_egp'] ?? 'NULL') . ' / ' . $p['current']['price_kind']
              . ' / ' . $p['current']['price_status']
            : 'NOT FOUND';
        $report[] = sprintf('| %s | %s | %s | %s | %s %s |', $p['kb_id'],
            $p['found'] ? (string) $p['service_id'] : '—',
            $p['found'] ? (string) ($p['current']['price_egp'] ?? 'NULL') : '—',
            $cur, $p['found'] ? (string) $p['proposed']['price_egp'] : '—',
            $p['found'] ? $p['proposed']['price_status'] : '');
        $json['kb_absorption_preview'][] = $p;
    }
    $report[] = '';
    $report[] = 'Proposed SQL (preview only — applied by the S2 absorption step, not here):';
    $report[] = '';
    $report[] = '```sql';
    foreach ($abs as $p) {
        if (!$p['found']) {
            continue;
        }
        $report[] = sprintf(
            "UPDATE services SET price_egp = %d, price_kind = 'fixed',"
            . " price_status = 'confirmed', price_source = 'kb_live_2026-12-06'"
            . " WHERE kb_id = '%s'; -- id %d, was price NULL / kind 'none'",
            $p['proposed']['price_egp'], $p['kb_id'], $p['service_id']);
    }
    $report[] = '```';
    $report[] = '';
    foreach ($mapping['kb_absorption']['notes'] as $note) {
        $report[] = '- **' . ($note['kb_id'] ?? $note['topic']) . '**: ' . $note['action'];
    }
    $report[] = '';
    $report[] = '## Warnings';
    $report[] = '';
    $report[] = '- The 4 absorbed services currently carry `price_status=\'confirmed\'` with NO price —';
    $report[] = '  a data contradiction the absorption fixes (see table above).';
    $report[] = '- Demo rows migrate flagged (`demo=1`) and are excluded from production seeds.';
    $report[] = '- Test accounts never migrate; the installer creates the first admin instead.';
    $report[] = '- `price_status` vocabulary differs between system and KB; the final mapping is SDD work.';
    $report[] = '';

    $md = implode("\n", $report);
    if (!is_dir(WORK_DIR)) {
        mkdir(WORK_DIR, 0755, true);
    }
    file_put_contents(WORK_DIR . '/dry-run-report.md', $md);
    file_put_contents(WORK_DIR . '/dry-run-report.json',
        json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    echo $md;
    echo "\nWrote work/dry-run-report.md and work/dry-run-report.json\n";
}

function cmdDumpSql(array $mapping, string $dbUri): void
{
    // Live-data dump: written next to the source DB, OUTSIDE the repo (R17),
    // never into work/ — a full INSERT dump of the live DB must not sit in
    // the tree where a naive packaging step could ship it.
    if (!is_dir(EXTERNAL_WORK_DIR)) {
        mkdir(EXTERNAL_WORK_DIR, 0755, true);
    }
    $out = EXTERNAL_WORK_DIR . '/migration-dump.sql';
    $fh = fopen($out, 'wb');
    if ($fh === false) {
        fail('cannot write ' . $out);
    }
    fwrite($fh, "-- Generated INSERT dump from the read-only app.db copy (S0 dry-run artifact).\n"
        . "-- Generated: " . date('Y-m-d H:i:s') . " — review before any load; never load blindly.\n"
        . "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");
    $total = 0;
    foreach ($mapping['tables'] as $name => $t) {
        if ($t['rows'] === 0) {
            continue;
        }
        fwrite($fh, "-- {$name} ({$t['rows']} rows)\n");
        $cmd = 'sqlite3 ' . escapeshellarg($dbUri)
            . ' ".mode insert ' . $name . '" "SELECT * FROM \\"' . $name . '\\";" 2>&1';
        $lines = [];
        $code = 0;
        exec($cmd, $lines, $code);
        if ($code !== 0) {
            fail("sqlite3 dump failed for {$name}: " . implode("\n", $lines));
        }
        $columns = array_column($t['columns'], 'name');
        $colList = '`' . implode('`, `', $columns) . '`';
        foreach ($lines as $line) {
            // sqlite3 ".mode insert" already terminates each statement with ';'.
            // Rewrite to an explicit column list: the MySQL target may carry
            // extra v2 columns (e.g. services.price_source) that the legacy
            // dump has no values for — those keep their defaults.
            $line = preg_replace(
                '/^INSERT INTO ' . preg_quote($name, '/') . ' VALUES\(/i',
                "INSERT INTO {$name} ({$colList}) VALUES(",
                rtrim($line), 1);
            fwrite($fh, (str_ends_with($line, ';') ? $line : $line . ';') . "\n");
            $total++;
        }
        fwrite($fh, "\n");
    }
    fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n");
    fclose($fh);
    echo "Wrote {$out} ({$total} INSERT statements).\n";
}

function main(array $argv): void
{
    $mode = '--dry-run';
    $optDb = null;
    foreach (array_slice($argv, 1) as $arg) {
        if ($arg === '--check' || $arg === '--dry-run' || $arg === '--dump-sql') {
            $mode = $arg;
        } elseif (str_starts_with($arg, '--db=')) {
            $optDb = substr($arg, 5);
        } elseif ($arg === '--help' || $arg === '-h') {
            echo "Usage: php migrate.php [--check|--dry-run|--dump-sql] [--db=path/to/app.db]\n";
            exit(0);
        } else {
            fail("unknown argument: {$arg}");
        }
    }
    if (PHP_SAPI !== 'cli') {
        fail('migrate.php is CLI-only.');
    }
    $which = trim((string) shell_exec('command -v sqlite3') ?: '');
    if ($which === '') {
        fail('sqlite3 CLI not found in PATH; it is required to read the legacy copy.');
    }
    $dbPath = findSourceDb($optDb);
    $dbUri = 'file:' . $dbPath . '?mode=ro';
    $mapping = loadMapping();
    match ($mode) {
        '--check' => cmdCheck($mapping, $dbUri),
        '--dry-run' => cmdDryRun($mapping, $dbUri),
        '--dump-sql' => cmdDumpSql($mapping, $dbUri),
    };
}

main($argv);
