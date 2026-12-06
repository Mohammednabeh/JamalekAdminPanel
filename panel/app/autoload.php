<?php
/**
 * Autoloader (PSR-4 style, no Composer dependency).
 *
 * Maps Jamalek\Admin\... classes to panel/app/... so the panel runs on a
 * plain shared host with nothing to install: upload the files, run the
 * installer, done. A human developer may replace this with Composer later
 * without touching any other class (the namespaces stay the same).
 */
declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    $prefix = 'Jamalek\\Admin\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $path = __DIR__ . '/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($path)) {
        require $path;
    }
});
