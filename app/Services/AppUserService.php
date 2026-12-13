<?php

declare(strict_types=1);

namespace App\Services;

use App\Security\Session;

/**
 * Manages application-level user accounts and RBAC roles (admin, operator, readonly),
 * kept strictly separate from database server accounts.
 */
final class AppUserService
{
    public const ROLE_ADMIN = 'admin';
    public const ROLE_OPERATOR = 'operator';
    public const ROLE_READONLY = 'readonly';

    private string $filePath;

    public function __construct(string $connectionsDir, private Session $session)
    {
        $this->filePath = rtrim($connectionsDir, '/') . '/app_users.json';
    }

    public function getCurrentRole(): string
    {
        $role = (string) $this->session->get('app_role', self::ROLE_ADMIN);
        return in_array($role, [self::ROLE_ADMIN, self::ROLE_OPERATOR, self::ROLE_READONLY], true)
            ? $role
            : self::ROLE_READONLY;
    }

    public function setCurrentRole(string $role): void
    {
        if (!in_array($role, [self::ROLE_ADMIN, self::ROLE_OPERATOR, self::ROLE_READONLY], true)) {
            throw new \InvalidArgumentException("Invalid application role: {$role}");
        }
        $this->session->set('app_role', $role);
    }

    public function hasRole(string ...$allowed): bool
    {
        return in_array($this->getCurrentRole(), $allowed, true);
    }

    public function listAppUsers(): array
    {
        if (!is_file($this->filePath) || !is_readable($this->filePath)) {
            return [];
        }
        $data = json_decode((string) file_get_contents($this->filePath), true);
        if (!is_array($data)) {
            return [];
        }
        // Never expose password hashes to UI
        foreach ($data as &$u) {
            unset($u['password_hash']);
        }
        unset($u);
        return $data;
    }

    public function saveAppUser(string $username, string $role, string $password = '', bool $active = true): void
    {
        $username = trim($username);
        if ($username === '' || !preg_match('/^[a-zA-Z0-9_.-]{2,40}$/', $username)) {
            throw new \InvalidArgumentException('Application username must be 2-40 alphanumeric/._- characters.');
        }
        if (!in_array($role, [self::ROLE_ADMIN, self::ROLE_OPERATOR, self::ROLE_READONLY], true)) {
            throw new \InvalidArgumentException('Invalid application role.');
        }

        $raw = $this->loadRaw();
        $existing = $raw[$username] ?? null;

        if ($existing === null && strlen($password) < 8) {
            throw new \InvalidArgumentException('New application user requires a password of at least 8 characters.');
        }

        $hash = $existing['password_hash'] ?? '';
        if ($password !== '') {
            if (strlen($password) < 8) {
                throw new \InvalidArgumentException('Password must be at least 8 characters.');
            }
            $hash = password_hash($password, PASSWORD_DEFAULT);
        }

        $raw[$username] = [
            'username' => $username,
            'role' => $role,
            'active' => $active,
            'password_hash' => $hash,
            'updated_at' => date('c'),
        ];
        $this->writeRaw($raw);
    }

    public function toggleActive(string $username): void
    {
        $raw = $this->loadRaw();
        if (!isset($raw[$username])) {
            throw new \InvalidArgumentException("Application user '{$username}' not found.");
        }
        $raw[$username]['active'] = !($raw[$username]['active'] ?? true);
        $this->writeRaw($raw);
    }

    public function deleteAppUser(string $username): void
    {
        $raw = $this->loadRaw();
        unset($raw[$username]);
        $this->writeRaw($raw);
    }

    public function verifyCredentials(string $username, string $password): ?array
    {
        $raw = $this->loadRaw();
        if (!isset($raw[$username])) {
            return null;
        }
        $user = $raw[$username];
        if (empty($user['active'])) {
            return null;
        }
        if (!password_verify($password, (string) ($user['password_hash'] ?? ''))) {
            return null;
        }
        unset($user['password_hash']);
        return $user;
    }

    private function loadRaw(): array
    {
        if (!is_file($this->filePath) || !is_readable($this->filePath)) {
            return [];
        }
        $data = json_decode((string) file_get_contents($this->filePath), true);
        return is_array($data) ? $data : [];
    }

    private function writeRaw(array $data): void
    {
        $dir = dirname($this->filePath);
        if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) {
            throw new \RuntimeException("Unable to create app users directory: {$dir}");
        }
        $encoded = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($encoded === false || @file_put_contents($this->filePath, $encoded, LOCK_EX) === false) {
            throw new \RuntimeException("Unable to write app users file: {$this->filePath}");
        }
        @chmod($this->filePath, 0660);
    }
}
