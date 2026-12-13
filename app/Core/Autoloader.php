<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Lightweight PSR-4 autoloader for the App\ namespace.
 */
final class Autoloader
{
    public static function register(string $baseDir): void
    {
        require_once __DIR__ . '/Polyfills.php';

        spl_autoload_register(static function (string $class) use ($baseDir): void {
            $prefix = 'App\\';
            if (!str_starts_with($class, $prefix)) {
                return;
            }
            $relative = substr($class, strlen($prefix));
            $file = $baseDir . '/app/' . str_replace('\\', '/', $relative) . '.php';
            if (is_file($file)) {
                require_once $file;
            }
        });
    }
}
