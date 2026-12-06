<?php
/**
 * Smoke test (S0) — runs in CI with no database at all.
 *
 *   php tests/smoke.php            no-DB checks (classes, routing, Bearer
 *                                  auth header, password rules, currencies,
 *                                  SQL splitter)
 *   php tests/smoke.php --with-db  also runs the installer path against a
 *                                  live MySQL (env: JAP_TEST_DB_HOST,
 *                                  JAP_TEST_DB_PORT, JAP_TEST_DB_NAME,
 *                                  JAP_TEST_DB_USER, JAP_TEST_DB_PASS,
 *                                  JAP_TEST_DB_SOCKET). The CI workflow does
 *                                  NOT set these, so CI stays DB-free; the
 *                                  local verification run sets them.
 *
 * Exit code 0 = green. Every failure prints its name and stops the run.
 */
declare(strict_types=1);

$panelRoot = dirname(__DIR__);
require $panelRoot . '/app/autoload.php';

use Jamalek\Admin\Core\Currencies;
use Jamalek\Admin\Core\EnvironmentCheck;
use Jamalek\Admin\Core\Installer;
use Jamalek\Admin\Core\MigrationRunner;
use Jamalek\Admin\Core\Router;
use Jamalek\Admin\Shared\Codes;
use Jamalek\Admin\Sync\KbClient;

$failures = 0;

function check(string $name, bool $ok, string $detail = ''): void
{
    global $failures;
    if ($ok) {
        echo "PASS {$name}\n";
    } else {
        $failures++;
        echo "FAIL {$name}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
    }
}

// 1. Environment check runs and reports the real runtime.
$checks = EnvironmentCheck::run($panelRoot);
check('env-check-runs', count($checks) >= 8, count($checks) . ' checks');
$phpCheck = $checks[0];
check('env-php-version', $phpCheck['ok'], $phpCheck['detail']);

// 2. The 25-currency list is intact.
check('currencies-25', count(Currencies::ALL) === 25, count(Currencies::ALL) . ' found');
check('currencies-egp', (Currencies::find('EGP')['symbol_ar'] ?? '') === 'ج.م');
check('currencies-unknown-null', Currencies::find('XXX') === null);

// 3. Router dispatches {param} segments.
$router = new Router();
$router->get('/services/{id}', static fn (array $p) => 'service-' . $p['id']);
$params = [];
$result = $router->dispatch('GET', '/services/42', $params);
check('router-dispatch', $result === 'service-42' && $params['id'] === '42');
check('router-404', $router->dispatch('GET', '/nope') === null);

// 4. KB Bearer auth header is exactly one standard header (SDD §4.3.2).
check('kb-bearer-header', KbClient::bearerHeader('secret') === 'Authorization: Bearer secret');
check('kb-bearer-no-custom-headers', !str_contains(KbClient::bearerHeader('secret'), 'X-JAP'));

// 5. Password rules (same bar as the legacy KB users.php: >= 12 chars).
check('password-weak-short', Installer::passwordProblems('Short1!') !== []);
check('password-weak-no-symbol', Installer::passwordProblems('LongPassword123') !== []);
check('password-strong', Installer::passwordProblems('Str0ng!Passw0rd') === []);

// 6. Daily-serial code parsing (P17122026-001).
$parsed = Codes::parse('P17122026-001');
check('codes-parse', $parsed !== null && $parsed['prefix'] === 'P' && $parsed['serial'] === 1);
check('codes-parse-bad', Codes::parse('not-a-code') === null);

// 7. Migration SQL splitter respects quotes, comments and semicolons in strings.
$sql = "-- comment;\nCREATE TABLE `t` (\n  `a` TEXT NOT NULL DEFAULT 'x;y',\n  `b` TEXT\n);\nINSERT INTO `t` VALUES ('a;b');\n";
$parts = MigrationRunner::splitStatements($sql);
$nonEmpty = array_values(array_filter(array_map('trim', $parts), static fn ($s) => $s !== ''));
check('splitter-count', count($nonEmpty) === 2, count($nonEmpty) . ' statements');
check('splitter-keeps-semicolon-in-string', str_contains($nonEmpty[0], "'x;y'"));

// 8. Migration files exist and are numbered in order.
$files = MigrationRunner::listMigrations($panelRoot . '/tools/migration/sql');
check('migrations-present', count($files) === 7, count($files) . ' files: ' . implode(',', $files));
check('migrations-ordered', $files[0] === '0001_core.sql' && end($files) === '0007_kb_sync.sql');

// 9. Installer generates a proper KB secret and is not locked in a fresh tree.
$installer = new Installer($panelRoot);
$secret = Installer::generateKbSecret();
check('installer-secret', strlen($secret) === 64 && ctype_xdigit($secret));
check('installer-not-locked', !$installer->isLocked());

// 10. mapping.json is valid and covers the migrated tables.
$mapping = json_decode((string) file_get_contents($panelRoot . '/tools/migration/mapping.json'), true);
check('mapping-valid', is_array($mapping) && ($mapping['totals']['tables'] ?? 0) === 52);
check('mapping-rows', ($mapping['totals']['rows'] ?? 0) === 3487, (string) ($mapping['totals']['rows'] ?? '?'));
check('mapping-absorption-4', count($mapping['kb_absorption']['prices'] ?? []) === 4);

// --- Optional live-DB leg (only with JAP_TEST_DB_* set) ---
if (in_array('--with-db', $argv, true)) {
    $socket = getenv('JAP_TEST_DB_SOCKET') ?: '';
    $host = getenv('JAP_TEST_DB_HOST') ?: '127.0.0.1';
    $port = getenv('JAP_TEST_DB_PORT') ?: '3306';
    $name = getenv('JAP_TEST_DB_NAME') ?: 'jap2_smoke';
    $user = getenv('JAP_TEST_DB_USER') ?: 'root';
    $pass = getenv('JAP_TEST_DB_PASS') ?: '';
    $dsn = $socket !== ''
        ? "mysql:unix_socket={$socket};dbname={$name};charset=utf8mb4"
        : "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
    // Fresh schema: drop + recreate the smoke DB via a no-db connection.
    $dsnNoDb = $socket !== ''
        ? "mysql:unix_socket={$socket};charset=utf8mb4"
        : "mysql:host={$host};port={$port};charset=utf8mb4";
    $root = new PDO($dsnNoDb, $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $root->exec("DROP DATABASE IF EXISTS `{$name}`");
    $root->exec("CREATE DATABASE `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo = new PDO($dsn, $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $runner = new MigrationRunner($pdo);
    $applied = $runner->run($panelRoot . '/tools/migration/sql');
    check('db-migrations-applied', count($applied) === 7, count($applied) . ' applied');
    $appliedAgain = $runner->run($panelRoot . '/tools/migration/sql');
    check('db-migrations-idempotent', $appliedAgain === []);
    // 55 tables from the migration files (SDD §3.5 minus the runner's
    // `migrations` tracking table) + `migrations` itself = 56.
    $tables = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '{$name}'")->fetchColumn();
    check('db-tables-56', $tables === 56, $tables . ' tables');
    $adminId = $installer->createAdmin($pdo, 'smoke_admin', 'Smoke Admin', 'Str0ng!Passw0rd');
    check('db-admin-created', $adminId > 0);
    $installer->saveOrganization($pdo, [
        'name_ar' => 'مركز تجريبي', 'name_en' => 'Demo Center', 'currency_code' => 'EGP',
        'phone' => '', 'whatsapp' => '', 'address' => '',
        'language_style' => 'feminine', 'client_word' => 'عميلة',
    ], [
        ['key' => 'demo-branch', 'name' => 'Demo Branch One', 'address' => 'Demo Street 1'],
    ]);
    $orgName = $pdo->query("SELECT value FROM meta WHERE `key` = 'org_name_ar'")->fetchColumn();
    check('db-org-saved', $orgName === 'مركز تجريبي');
    $branchCount = (int) $pdo->query('SELECT COUNT(*) FROM branches')->fetchColumn();
    check('db-branch-saved', $branchCount === 1);
    $producer = $pdo->query("SELECT value FROM meta WHERE `key` = 'org_producer_email'")->fetchColumn();
    check('db-producer-footer', $producer === 'Comintsolutions@gmail.com');
    // Installer lock + config write in a scratch dir (never the real panel).
    $scratch = sys_get_temp_dir() . '/jap2-installer-test';
    @mkdir($scratch . '/config', 0755, true);
    @mkdir($scratch . '/public/install', 0755, true);
    $scratchInstaller = new Installer($scratch);
    $cfgPath = $scratchInstaller->writeConfig(
        ['host' => 'localhost', 'port' => '3306', 'name' => $name, 'user' => $user, 'pass' => $pass],
        'test-secret', 'https://example.com/knowledge/', 'https://example.com/panel/');
    check('db-config-written', is_file($cfgPath) && (fileperms($cfgPath) & 0777) === 0600);
    $scratchInstaller->lock();
    check('db-install-locked', $scratchInstaller->isLocked());
    try {
        $scratchInstaller->guard();
        check('db-guard-refuses-locked', false, 'guard() did not throw');
    } catch (RuntimeException) {
        check('db-guard-refuses-locked', true);
    }
    echo "DB leg done against `{$name}`.\n";
}

echo $failures === 0 ? "SMOKE OK\n" : "SMOKE FAILED ({$failures} failures)\n";
exit($failures === 0 ? 0 : 1);
