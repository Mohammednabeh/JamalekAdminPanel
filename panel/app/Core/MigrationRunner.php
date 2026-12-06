<?php
/**
 * MigrationRunner — applies the numbered SQL files in panel/tools/migration/sql/
 * in order, exactly once each.
 *
 * - Applied files are recorded in `migrations` (SDD §3.5 / §3.9: id,
 *   migration filename, batch, applied_at); a re-run skips them, so the
 *   installer is safe to run twice. One install run = one batch.
 * - Table prefix (REQ-INST-02, optional): when a prefix is given, every
 *   table reference in the migration files (CREATE TABLE, REFERENCES,
 *   INSERT INTO, ALTER TABLE, CREATE INDEX ... ON) is rewritten with the
 *   prefix — the files themselves are never edited. The tracking table
 *   itself is prefixed too (`{prefix}migrations`).
 * - Sequence discipline (SDD §3.9, R21): file numbers must run 1..N with
 *   no gap; run() refuses to apply anything when a gap is found.
 * - MySQL DDL causes implicit commits, so a file cannot roll back as one
 *   transaction. Rollback (SDD §7.5) is the installer's job, not a
 *   transaction: on any failure during execution the installer drops
 *   every table this run created (createdTables(), measured as the
 *   before/after diff of SHOW TABLES, so pre-existing tables are never
 *   touched) and deletes config.php — never a half-installed system.
 *   Files stay idempotent by construction (CREATE TABLE IF NOT EXISTS,
 *   INSERT IGNORE in seeds), so a re-run after an interruption resumes
 *   where it stopped instead of duplicating anything.
 * - The runner executes the migration FILES; it never contains DDL itself.
 *   (The installer wizard calls this — it does not write CREATE TABLE by hand.)
 *
 * Statement splitting: the migration files are generated with one statement
 * per `;`-terminated block and no stored routines, so a small splitter that
 * respects single/double quotes, backticks and -- / # / block comments
 * is sufficient and stays dependency-free.
 */
declare(strict_types=1);

namespace Jamalek\Admin\Core;

use PDO;

final class MigrationRunner
{
    /** @var list<string> tables this run created (prefixed names). */
    private array $createdTables = [];

    private string $prefix = '';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** Set the optional table prefix (validated; '' = none). */
    public function setPrefix(string $prefix): void
    {
        if (!Database::validPrefix($prefix)) {
            throw new \InvalidArgumentException('Invalid table prefix: ' . $prefix);
        }
        $this->prefix = $prefix;
    }

    public function prefix(): string
    {
        return $this->prefix;
    }

    /** Name of the tracking table, prefix applied (SDD §3.5: `migrations`). */
    public function trackingTable(): string
    {
        return $this->prefix . 'migrations';
    }

    /** @return list<string> filenames (sorted) found in the migrations dir. */
    public static function listMigrations(string $dir): array
    {
        $files = glob(rtrim($dir, '/') . '/0*.sql') ?: [];
        sort($files);
        return array_map('basename', $files);
    }

    /**
     * Validate the numbering sequence (SDD §3.9): filenames NNNN_*.sql must
     * run 1..N with no gap. Returns the sorted numbers.
     *
     * @param list<string> $files
     * @return list<int>
     * @throws \RuntimeException on a gap or an unnumbered file.
     */
    public static function validateSequence(array $files): array
    {
        $numbers = [];
        foreach ($files as $file) {
            if (!preg_match('/^(\d+)_.*\.sql$/', $file, $m)) {
                throw new \RuntimeException("Migration file has no sequence number: {$file}");
            }
            $numbers[] = (int) $m[1];
        }
        sort($numbers);
        $expected = 1;
        foreach ($numbers as $n) {
            if ($n !== $expected) {
                throw new \RuntimeException(
                    "Migration sequence gap: expected {$expected}, found {$n}"
                    . ' — refusing to apply migrations out of order (SDD §3.9).');
            }
            $expected++;
        }
        return $numbers;
    }

    /** @return list<string> filenames already applied. */
    public function appliedMigrations(): array
    {
        $this->ensureMigrationsTable();
        $rows = $this->pdo->query(
            'SELECT migration FROM `' . $this->trackingTable() . '` ORDER BY migration')
            ->fetchAll(PDO::FETCH_COLUMN);
        return array_map('strval', $rows ?: []);
    }

    /**
     * Apply every not-yet-applied migration, in order.
     *
     * @return list<string> filenames applied by this call.
     * @throws \RuntimeException on a sequence gap or a failed file.
     */
    public function run(string $dir): array
    {
        $files = self::listMigrations($dir);
        self::validateSequence($files);
        // Full table set for prefix rewriting: every table any file
        // declares, plus the tracking table (a file may ALTER a table
        // declared in another file, e.g. 0006 alters `services`).
        $this->prefixedTableSet = self::declaredTables($dir, $files);
        $this->prefixedTableSet[] = 'migrations';
        $before = $this->existingTables();
        $applied = [];
        // One install run = one batch (SDD §3.9).
        $batch = $this->currentBatch() + 1;
        try {
            $done = $this->appliedMigrations();
            foreach ($files as $file) {
                if (in_array($file, $done, true)) {
                    continue;
                }
                $sql = (string) file_get_contents(rtrim($dir, '/') . '/' . $file);
                $this->applyFile($file, $sql, $batch);
                $applied[] = $file;
            }
        } catch (\Throwable $e) {
            // Record what THIS run created so the installer can roll it
            // back (drop only these tables + delete config.php).
            $this->createdTables = array_values(array_diff($this->existingTables(), $before));
            throw $e;
        }
        $this->createdTables = array_values(array_diff($this->existingTables(), $before));
        return $applied;
    }

    /**
     * Tables created by the last run() call (prefixed names), in creation
     * order. Empty before any run. Pre-existing tables are never listed.
     *
     * @return list<string>
     */
    public function createdTables(): array
    {
        return $this->createdTables;
    }

    /**
     * Rewrite table references in migration SQL with the prefix.
     * Only table positions are rewritten — CREATE TABLE, REFERENCES,
     * INSERT [IGNORE] INTO, ALTER TABLE and CREATE [UNIQUE] INDEX ... ON.
     * Column names, index names and constraint names are untouched (a
     * backticked column can share a table's name; a blanket replace
     * would corrupt it).
     */
    public function applyPrefix(string $sql, array $tableNames): string
    {
        if ($this->prefix === '' || $tableNames === []) {
            return $sql;
        }
        $prefix = $this->prefix;
        $names = array_flip($tableNames);
        $pattern = '/(CREATE TABLE(?: IF NOT EXISTS)? |REFERENCES |INSERT (?:IGNORE )?INTO |ALTER TABLE |ON )`([A-Za-z0-9_]+)`/';
        return (string) preg_replace_callback($pattern, static function (array $m) use ($prefix, $names): string {
            if (!isset($names[$m[2]])) {
                return $m[0];
            }
            return $m[1] . '`' . $prefix . $m[2] . '`';
        }, $sql);
    }

    /**
     * Table names declared by CREATE TABLE in the given files (unprefixed).
     *
     * @param list<string> $files filenames
     * @return list<string>
     */
    public static function declaredTables(string $dir, array $files): array
    {
        $names = [];
        foreach ($files as $file) {
            $sql = (string) file_get_contents(rtrim($dir, '/') . '/' . $file);
            if (preg_match_all('/CREATE TABLE(?: IF NOT EXISTS)? `([A-Za-z0-9_]+)`/', $sql, $m)) {
                foreach ($m[1] as $name) {
                    $names[$name] = true;
                }
            }
        }
        return array_keys($names);
    }

    private function applyFile(string $file, string $sql, int $batch): void
    {
        // NOTE: MySQL DDL (CREATE/ALTER TABLE) causes an implicit commit, so
        // a migration file is NOT wrapped in a transaction — PDO would throw
        // "no active transaction" at commit() time after the first DDL
        // statement. Files are idempotent by construction (CREATE TABLE IF
        // NOT EXISTS, INSERT IGNORE in seeds) and a failure stops the run
        // with the file recorded as NOT applied. The installer rolls back
        // by dropping the tables this run created (see createdTables()).
        // The bookkeeping INSERT below is a single statement and therefore
        // atomic on its own.
        try {
            $sql = $this->prefixSql($sql);
            foreach (self::splitStatements($sql) as $stmt) {
                $trimmed = trim($stmt);
                if ($trimmed === '') {
                    continue;
                }
                $this->pdo->exec($trimmed);
            }
            $ins = $this->pdo->prepare(
                'INSERT INTO `' . $this->trackingTable() . '` (migration, batch, applied_at) VALUES (?, ?, ?)');
            $ins->execute([$file, $batch, (int) (microtime(true) * 1000)]);
        } catch (\Throwable $e) {
            throw new \RuntimeException("Migration {$file} failed: " . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Prefix the SQL text of one file. The table set comes from the file
     * itself (its CREATE TABLE names) plus the tracking table, so a file
     * that only references other files' tables (e.g. ALTER TABLE) is
     * rewritten correctly too — run() precomputes the full set.
     */
    private function prefixSql(string $sql): string
    {
        if ($this->prefix === '') {
            return $sql;
        }
        return $this->applyPrefix($sql, $this->prefixedTableSet);
    }

    /** @var list<string> full table set for prefix rewriting (set by run()). */
    private array $prefixedTableSet = [];

    private function currentBatch(): int
    {
        $this->ensureMigrationsTable();
        $max = $this->pdo->query(
            'SELECT MAX(batch) FROM `' . $this->trackingTable() . '`')->fetchColumn();
        return $max === false || $max === null ? 0 : (int) $max;
    }

    private function ensureMigrationsTable(): void
    {
        // SDD §3.5 shape: id, migration (filename), batch, applied_at.
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS `' . $this->trackingTable() . '` ('
            . '`id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, '
            . '`migration` VARCHAR(191) NOT NULL UNIQUE, '
            . '`batch` INT NOT NULL, '
            . '`applied_at` BIGINT NOT NULL'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }

    /** @return list<string> table names currently in this database. */
    private function existingTables(): array
    {
        $rows = $this->pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_NUM);
        $names = [];
        foreach ($rows ?: [] as $row) {
            $names[] = (string) $row[0];
        }
        sort($names);
        return $names;
    }

    /** Split SQL text into statements on top-level semicolons. */
    public static function splitStatements(string $sql): array
    {
        $statements = [];
        $current = '';
        $len = strlen($sql);
        $quote = null; // ', ", or `
        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];
            $next = $sql[$i + 1] ?? '';
            if ($quote !== null) {
                $current .= $ch;
                if ($ch === $quote) {
                    if ($next === $quote) { // escaped quote
                        $current .= $next;
                        $i++;
                    } else {
                        $quote = null;
                    }
                }
                continue;
            }
            if ($ch === "'" || $ch === '"' || $ch === '`') {
                $quote = $ch;
                $current .= $ch;
                continue;
            }
            if (($ch === '-' && $next === '-' && ($sql[$i + 2] ?? '') <= ' ')
                || $ch === '#') {
                // Line comment: copy to end of line.
                while ($i < $len && $sql[$i] !== "\n") {
                    $current .= $sql[$i];
                    $i++;
                }
                $current .= "\n";
                continue;
            }
            if ($ch === '/' && $next === '*') {
                $end = strpos($sql, '*/', $i + 2);
                $end = $end === false ? $len : $end + 2;
                $current .= substr($sql, $i, $end - $i);
                $i = $end - 1;
                continue;
            }
            if ($ch === ';') {
                $statements[] = $current;
                $current = '';
                continue;
            }
            $current .= $ch;
        }
        if (trim($current) !== '') {
            $statements[] = $current;
        }
        return $statements;
    }
}
