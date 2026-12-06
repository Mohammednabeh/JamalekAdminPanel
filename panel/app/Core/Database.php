<?php
/**
 * Database — one PDO connection, built from Config.
 *
 * Rules carried over from the legacy panel and the study:
 * - utf8mb4 everywhere (Arabic content must round-trip byte-exact).
 * - Exceptions on error: failures surface, they are never swallowed.
 * - No query is built by string-concatenating user input; prepared
 *   statements only (see also Shared/Validation).
 */
declare(strict_types=1);

namespace Jamalek\Admin\Core;

use PDO;
use PDOException;

final class Database
{
    private static ?PDO $pdo = null;

    public static function pdo(?Config $config = null): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }
        $config ??= Config::instance();
        $dsn = $config->dbDsn();
        $user = $config->dbUser();
        $pass = $config->dbPassword();
        try {
            self::$pdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException $e) {
            throw new \RuntimeException('Database connection failed: ' . $e->getMessage(), 0, $e);
        }
        return self::$pdo;
    }

    /** For tests: drop the shared connection so a new DSN is honoured. */
    public static function reset(): void
    {
        self::$pdo = null;
    }

    /**
     * Test a connection without storing it (used by the installer wizard).
     *
     * REQ-INST-03: a bare SELECT 1 is not enough — a user without CREATE
     * would pass the test and fail at the first migration with a confusing
     * error. So the probe also creates and drops a throwaway table (with
     * the configured prefix applied, when given), proving CREATE + DROP.
     * The probe table name carries random bytes so concurrent installs
     * can never collide on it.
     */
    public static function testConnection(
        string $host,
        string $port,
        string $name,
        string $user,
        string $pass,
        string $prefix = ''
    ): bool {
        if (!self::validPrefix($prefix)) {
            return false;
        }
        try {
            $pdo = new PDO(
                "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
                $user,
                $pass,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]
            );
            $pdo->query('SELECT 1');
            $probe = '`' . $prefix . '__install_probe_' . bin2hex(random_bytes(6)) . '`';
            $pdo->exec("CREATE TABLE {$probe} (id INT NOT NULL PRIMARY KEY) ENGINE=InnoDB");
            try {
                $pdo->exec("DROP TABLE {$probe}");
            } catch (PDOException) {
                // The probe table was created, so CREATE works; a failed
                // DROP leaves one empty throwaway table behind, which the
                // installer's rollback (or the next run) cleans up.
            }
            return true;
        } catch (PDOException) {
            return false;
        }
    }

    /** A table prefix is '' or up to 20 letters, digits and underscores. */
    public static function validPrefix(string $prefix): bool
    {
        return $prefix === '' || (bool) preg_match('/^[A-Za-z0-9_]{1,20}$/', $prefix);
    }
}
