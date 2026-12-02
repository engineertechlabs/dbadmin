<?php

declare(strict_types=1);

namespace App\Security;

/**
 * Secure PHP session wrapper with idle timeout and cookie hardening.
 */
final class Session
{
    private bool $started = false;
    private int $idleTimeout;

    public function __construct(array $config = [])
    {
        $this->idleTimeout = (int) ($config['idle_timeout'] ?? 3600);
        if (PHP_SAPI === 'cli') {
            $this->started = true;
            if (!isset($_SESSION)) {
                $_SESSION = [];
            }
            return;
        }

        if (session_status() === PHP_SESSION_NONE) {
            session_name($config['name'] ?? 'UNIFIED_DBADMIN_SESSID');
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'httponly' => (bool) ($config['cookie_httponly'] ?? true),
                'samesite' => (string) ($config['cookie_samesite'] ?? 'Strict'),
                'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            ]);
            session_start();
        }
        $this->started = true;
        $this->enforceIdleTimeout();
    }

    private function enforceIdleTimeout(): void
    {
        $now = time();
        $last = $_SESSION['_last_activity'] ?? null;
        if ($last !== null && ($now - (int) $last) > $this->idleTimeout) {
            $this->clear();
        }
        $_SESSION['_last_activity'] = $now;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public function remove(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public function regenerate(): void
    {
        if (PHP_SAPI !== 'cli' && $this->started) {
            session_regenerate_id(true);
        }
    }

    public function clear(): void
    {
        $_SESSION = [];
        if (PHP_SAPI !== 'cli' && $this->started) {
            session_regenerate_id(true);
        }
    }
}
