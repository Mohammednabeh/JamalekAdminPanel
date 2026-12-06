<?php
/**
 * Config — central configuration for the panel.
 *
 * One file, one source of truth (the study found settings scattered as
 * literal strings across the old KB code; v2 never does that).
 *
 * Shape (SDD §7.3 — nested, written by Installer::writeConfig):
 *   db       => [host, port, name, user, password, prefix, charset]
 *   paths    => [panel_root, storage, kb_root, kb_json, kb_images, kb_endpoint]
 *   kb_secret, kb_url, app_url (top level; the two URLs are installer
 *   extras the panel shell reads — §7.3 has no slot for them)
 *   session  => [name, idle_timeout, cookie_secure, cookie_httponly, cookie_samesite]
 *   limits   => [image_max_bytes, json_max_bytes, multipart_max_bytes, image_max_px, kb_backups_keep]
 *   app_key
 * The generated file carries an APP_RUNNING guard: it exits 403 when
 * required directly. This class defines APP_RUNNING before requiring it.
 *
 * Loading order:
 *   1. panel/config/config.php  — written by the installer wizard; the only
 *      place that holds real credentials. Never committed (see .gitignore).
 *   2. panel/config/config.example.php — the shape, with placeholders.
 *   3. Environment variables (JAP_DB_HOST, JAP_DB_NAME, JAP_DB_USER,
 *      JAP_DB_PASS, JAP_DB_PREFIX, JAP_KB_SECRET, ...) override file values
 *      when set.
 *
 * Backwards compatibility: get() also accepts the old flat keys
 * (db_host, db_user, ...) and dotted keys (db.host), so code written
 * against the S0 flat format keeps working.
 *
 * No Jamalek-specific value is hardcoded anywhere in app code: org name,
 * currency, branches, language style and the producer footer all come from
 * the database (meta/settings) or this config.
 */
declare(strict_types=1);

namespace Jamalek\Admin\Core;

final class Config
{
    private static ?self $instance = null;

    /** @var array<string, mixed> */
    private array $values = [];

    private function __construct()
    {
        if (!defined('APP_RUNNING')) {
            define('APP_RUNNING', true);
        }
        $file = dirname(__DIR__, 2) . '/config/config.php';
        if (is_file($file)) {
            $loaded = require $file;
            if (is_array($loaded)) {
                $this->values = $loaded;
            }
        }
        $envMap = [
            'DB_HOST' => 'db.host',
            'DB_PORT' => 'db.port',
            'DB_NAME' => 'db.name',
            'DB_USER' => 'db.user',
            'DB_PASS' => 'db.password',
            'DB_PREFIX' => 'db.prefix',
            'KB_SECRET' => 'kb_secret',
            'KB_URL' => 'kb_url',
            'APP_URL' => 'app_url',
        ];
        foreach ($envMap as $envKey => $path) {
            $env = getenv('JAP_' . $envKey);
            if ($env !== false && $env !== '') {
                $this->setDotted($path, $env);
            }
        }
    }

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /** For tests: reset the singleton so a fresh config file is re-read. */
    public static function reset(): void
    {
        self::$instance = null;
    }

    /**
     * Read a value by dotted path ('db.host'), by top-level key
     * ('kb_secret') or by legacy flat key ('db_host').
     */
    public function get(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->values)) {
            return $this->values[$key];
        }
        if (str_contains($key, '.')) {
            $found = $this->getDotted($key);
            if ($found !== null) {
                return $found;
            }
        }
        $dotted = self::flatToDotted($key);
        if ($dotted !== null) {
            $found = $this->getDotted($dotted);
            if ($found !== null) {
                return $found;
            }
        }
        return $default;
    }

    public function dbDsn(): string
    {
        $host = (string) ($this->get('db.host') ?? 'localhost');
        $port = (string) ($this->get('db.port') ?? '3306');
        $name = (string) ($this->get('db.name') ?? '');
        $charset = (string) ($this->get('db.charset') ?? 'utf8mb4');
        return "mysql:host={$host};port={$port};dbname={$name};charset={$charset}";
    }

    public function dbUser(): string
    {
        return (string) ($this->get('db.user') ?? '');
    }

    public function dbPassword(): string
    {
        return (string) ($this->get('db.password') ?? '');
    }

    /** Table prefix ('' = none). Validated by the installer on write. */
    public function dbPrefix(): string
    {
        return (string) ($this->get('db.prefix') ?? '');
    }

    public function kbSecret(): string
    {
        return (string) ($this->get('kb_secret') ?? '');
    }

    public function kbUrl(): string
    {
        return (string) ($this->get('kb_url') ?? '');
    }

    public function appUrl(): string
    {
        return (string) ($this->get('app_url') ?? '');
    }

    public function sessionName(): string
    {
        return (string) ($this->get('session.name') ?? 'jamalek_panel');
    }

    /** @return array<string, mixed> */
    public function paths(): array
    {
        $paths = $this->get('paths');
        return is_array($paths) ? $paths : [];
    }

    /** @return array<string, mixed> */
    public function limits(): array
    {
        $limits = $this->get('limits');
        return is_array($limits) ? $limits : [];
    }

    private function getDotted(string $path): mixed
    {
        $node = $this->values;
        foreach (explode('.', $path) as $part) {
            if (!is_array($node) || !array_key_exists($part, $node)) {
                return null;
            }
            $node = $node[$part];
        }
        return $node;
    }

    private function setDotted(string $path, mixed $value): void
    {
        $parts = explode('.', $path);
        $node = &$this->values;
        foreach ($parts as $i => $part) {
            if ($i === count($parts) - 1) {
                $node[$part] = $value;
                return;
            }
            if (!isset($node[$part]) || !is_array($node[$part])) {
                $node[$part] = [];
            }
            $node = &$node[$part];
        }
    }

    /**
     * Map a legacy flat key (db_host, db_pass, ...) to its dotted path.
     * 'db_pass' and 'db_password' both map to db.password.
     */
    private static function flatToDotted(string $key): ?string
    {
        $map = [
            'db_host' => 'db.host',
            'db_port' => 'db.port',
            'db_name' => 'db.name',
            'db_user' => 'db.user',
            'db_pass' => 'db.password',
            'db_password' => 'db.password',
            'db_prefix' => 'db.prefix',
            'db_charset' => 'db.charset',
        ];
        return $map[$key] ?? null;
    }
}
