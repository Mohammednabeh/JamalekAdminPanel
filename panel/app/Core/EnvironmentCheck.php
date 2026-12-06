<?php
/**
 * EnvironmentCheck — step 1 of the installer wizard.
 *
 * Verifies the shared host can run the panel before anything is written:
 * PHP version, required extensions, writable directories, upload/memory
 * limits and HTTPS (SDD §7.2 / REQ-INST-01 — the full list, not a subset).
 *
 * Pure function of the current runtime: no DB, and NO writes — run()
 * never creates directories (an earlier version @mkdir'ed inside the
 * check; a read-only check must not write to disk as a side effect).
 * A missing directory is checked through its nearest existing parent:
 * writable parent => the installer will be able to create it.
 *
 * Each check is ['label', 'ok', 'detail', 'severity'] where severity is
 * 'block' (a failure stops the install) or 'warn' (shown, never blocks).
 * Per §7.2: memory_limit below 128M and plain HTTP are warnings;
 * everything else in the table blocks.
 */
declare(strict_types=1);

namespace Jamalek\Admin\Core;

final class EnvironmentCheck
{
    public const REQUIRED_PHP = '8.1.0';

    /** @var list<string> */
    public const REQUIRED_EXTENSIONS = ['pdo', 'pdo_mysql', 'mbstring', 'json', 'openssl', 'fileinfo', 'curl'];

    /** @var list<string> */
    public const OPTIONAL_EXTENSIONS = ['intl'];

    /** At least one of these must be present (images are P0 — §7.2: blocks). */
    public const IMAGE_EXTENSIONS = ['gd', 'imagick'];

    public const MIN_UPLOAD_BYTES = 2 * 1024 * 1024;
    public const MIN_POST_BYTES = 10 * 1024 * 1024;
    public const MIN_MEMORY_BYTES = 128 * 1024 * 1024;

    /**
     * @param string $panelRoot absolute path of panel/ (parent of public/).
     * @return list<array{label: string, ok: bool, detail: string, severity: string}>
     */
    public static function run(string $panelRoot): array
    {
        $checks = [];
        $checks[] = [
            'label' => 'PHP version >= ' . self::REQUIRED_PHP,
            'ok' => version_compare(PHP_VERSION, self::REQUIRED_PHP, '>='),
            'detail' => 'running ' . PHP_VERSION,
            'severity' => 'block',
        ];
        foreach (self::REQUIRED_EXTENSIONS as $ext) {
            $checks[] = [
                'label' => "PHP extension: {$ext}",
                'ok' => extension_loaded($ext),
                'detail' => extension_loaded($ext) ? 'loaded' : 'MISSING — required',
                'severity' => 'block',
            ];
        }
        foreach (self::OPTIONAL_EXTENSIONS as $ext) {
            $checks[] = [
                'label' => "PHP extension (optional): {$ext}",
                'ok' => true, // optional: never blocks install
                'detail' => extension_loaded($ext) ? 'loaded' : 'not loaded (optional)',
                'severity' => 'warn',
            ];
        }
        $imageLoaded = [];
        foreach (self::IMAGE_EXTENSIONS as $ext) {
            if (extension_loaded($ext)) {
                $imageLoaded[] = $ext;
            }
        }
        $checks[] = [
            'label' => 'PHP extension: gd or imagick (at least one, for images)',
            'ok' => $imageLoaded !== [],
            'detail' => $imageLoaded !== []
                ? 'loaded: ' . implode(', ', $imageLoaded)
                : 'MISSING — neither gd nor imagick is loaded; image upload will not work',
            'severity' => 'block',
        ];
        // Writable directories (§7.2): panel/config, panel/storage,
        // panel/public/uploads, kb/images, kb/data/backups. The KB tree
        // lives next to panel/ (dirname($panelRoot)/kb). No mkdir here.
        $kbRoot = dirname(rtrim($panelRoot, '/')) . '/kb';
        foreach ([
            'config' => rtrim($panelRoot, '/') . '/config',
            'storage' => rtrim($panelRoot, '/') . '/storage',
            'public/uploads' => rtrim($panelRoot, '/') . '/public/uploads',
            'kb/images' => $kbRoot . '/images',
            'kb/data/backups' => $kbRoot . '/data/backups',
        ] as $label => $path) {
            $writable = self::isWritablePath($path);
            $checks[] = [
                'label' => "Writable directory: {$label}/",
                'ok' => $writable,
                'detail' => $writable
                    ? (is_dir($path) ? 'writable' : 'parent writable (directory will be created at install time)')
                    : 'NOT writable — fix permissions',
                'severity' => 'block',
            ];
        }
        $upload = self::iniBytes('upload_max_filesize');
        $checks[] = [
            'label' => 'upload_max_filesize >= 2MB',
            'ok' => $upload >= self::MIN_UPLOAD_BYTES,
            'detail' => 'current ' . ini_get('upload_max_filesize') . ' — required 2MB at least',
            'severity' => 'block',
        ];
        $post = self::iniBytes('post_max_size');
        $checks[] = [
            'label' => 'post_max_size >= 10MB',
            'ok' => $post >= self::MIN_POST_BYTES,
            'detail' => 'current ' . ini_get('post_max_size') . ' — required 10MB at least',
            'severity' => 'block',
        ];
        $memory = self::iniBytes('memory_limit');
        $checks[] = [
            'label' => 'memory_limit >= 128M',
            'ok' => $memory < 0 || $memory >= self::MIN_MEMORY_BYTES,
            'detail' => 'current ' . ini_get('memory_limit')
                . ($memory >= 0 && $memory < self::MIN_MEMORY_BYTES ? ' — below 128M (warning only)' : ''),
            'severity' => 'warn',
        ];
        $https = self::isHttps();
        $checks[] = [
            'label' => 'HTTPS enabled',
            'ok' => $https,
            'detail' => $https
                ? 'served over HTTPS'
                : 'plain HTTP — installing over HTTP is unsafe; enable HTTPS first (warning only in local development)',
            'severity' => 'warn',
        ];
        $checks[] = [
            'label' => 'config.php not yet written',
            'ok' => !is_file(rtrim($panelRoot, '/') . '/config/config.php'),
            'detail' => is_file(rtrim($panelRoot, '/') . '/config/config.php')
                ? 'a config already exists — the installer refuses to overwrite it'
                : 'fresh install',
            'severity' => 'block',
        ];
        return $checks;
    }

    /** True when every BLOCKING check passed (warnings never block). */
    public static function allOk(array $checks): bool
    {
        foreach ($checks as $check) {
            if (!$check['ok'] && ($check['severity'] ?? 'block') === 'block') {
                return false;
            }
        }
        return true;
    }

    /**
     * Writable without creating anything: an existing directory must be
     * writable; a missing one is writable when its nearest existing
     * parent directory is.
     */
    public static function isWritablePath(string $path): bool
    {
        if (is_dir($path)) {
            return is_writable($path);
        }
        $parent = $path;
        while (!is_dir($parent)) {
            $next = dirname($parent);
            if ($next === $parent) {
                return false;
            }
            $parent = $next;
        }
        return is_writable($parent);
    }

    /** True when the current request is served over HTTPS. */
    public static function isHttps(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        if (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
            return true;
        }
        return ((int) ($_SERVER['SERVER_PORT'] ?? 0)) === 443;
    }

    /** Parse a php.ini shorthand size (128M, 1G, 256K, -1) into bytes. */
    public static function iniBytes(string $key): int
    {
        $raw = trim((string) ini_get($key));
        if ($raw === '' || $raw === '-1') {
            return -1; // unlimited
        }
        $unit = strtolower(substr($raw, -1));
        $value = (int) $raw;
        return match ($unit) {
            'g' => $value * 1024 * 1024 * 1024,
            'm' => $value * 1024 * 1024,
            'k' => $value * 1024,
            default => $value,
        };
    }
}
