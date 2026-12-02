<?php

declare(strict_types=1);

/**
 * Router for PHP's built-in development/standalone server (`php -S`).
 * Enables Unified DB Admin to run without XAMPP, Apache, or Nginx.
 */
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$publicFile = __DIR__ . $uri;

if ($uri !== '/' && is_file($publicFile)) {
    return false;
}

require __DIR__ . '/index.php';
