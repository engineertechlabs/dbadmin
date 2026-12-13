<?php

declare(strict_types=1);

namespace App\Security;

/**
 * Encrypts and stores user-saved connection profiles & credentials using AES-256-GCM.
 * Credentials are only persisted when the user explicitly opts in.
 */
final class CredentialVault
{
    private string $storageDir;
    private string $keyFile;
    private string $profilesFile;

    public function __construct(string $storageDir)
    {
        $this->storageDir = rtrim($storageDir, '/');
        $this->keyFile = $this->storageDir . '/.vault.key';
        $this->profilesFile = $this->storageDir . '/saved_connections.json';
    }

    public function loadSavedProfiles(): array
    {
        if (!is_file($this->profilesFile) || !is_readable($this->profilesFile)) {
            return [];
        }
        $raw = file_get_contents($this->profilesFile);
        if ($raw === false) {
            return [];
        }
        $data = json_decode($raw, true);
        return is_array($data) ? $data : [];
    }

    public function saveProfile(array $profile, ?string $password = null): void
    {
        $profiles = $this->loadSavedProfiles();
        $id = (string) $profile['id'];

        $record = [
            'id' => $id,
            'name' => (string) ($profile['name'] ?? $id),
            'driver' => (string) ($profile['driver'] ?? 'mariadb'),
            'host' => (string) ($profile['host'] ?? '127.0.0.1'),
            'port' => (int) ($profile['port'] ?? 3306),
            'default_database' => (string) ($profile['default_database'] ?? ''),
            'charset' => (string) ($profile['charset'] ?? ''),
            'username' => (string) ($profile['username'] ?? ''),
            'custom' => (bool) ($profile['custom'] ?? false),
        ];

        if ($password !== null) {
            $record['encrypted_password'] = $this->encrypt($password);
        } elseif (isset($profiles[$id]['encrypted_password'])) {
            $record['encrypted_password'] = $profiles[$id]['encrypted_password'];
        }

        $profiles[$id] = $record;
        $this->writeProfiles($profiles);
    }

    public function removeProfile(string $id): void
    {
        $profiles = $this->loadSavedProfiles();
        unset($profiles[$id]);
        $this->writeProfiles($profiles);
    }

    public function decryptPassword(array $profile): ?string
    {
        $enc = $profile['encrypted_password'] ?? null;
        if (!is_string($enc) || $enc === '') {
            return null;
        }
        return $this->decrypt($enc);
    }

    private function writeProfiles(array $profiles): void
    {
        if (!is_dir($this->storageDir) && !@mkdir($this->storageDir, 0770, true) && !is_dir($this->storageDir)) {
            throw new \RuntimeException("Unable to create connections directory: {$this->storageDir}");
        }
        $encoded = json_encode($profiles, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($encoded === false || @file_put_contents($this->profilesFile, $encoded, LOCK_EX) === false) {
            throw new \RuntimeException("Unable to write saved connections file: {$this->profilesFile}");
        }
        @chmod($this->profilesFile, 0660);
    }

    private function getOrCreateKey(): string
    {
        if (is_file($this->keyFile)) {
            $hex = trim((string) file_get_contents($this->keyFile));
            $bin = hex2bin($hex);
            if ($bin !== false && strlen($bin) === 32) {
                return $bin;
            }
        }
        if (!is_dir($this->storageDir) && !@mkdir($this->storageDir, 0770, true) && !is_dir($this->storageDir)) {
            throw new \RuntimeException("Unable to create vault key directory: {$this->storageDir}");
        }
        $key = random_bytes(32);
        if (@file_put_contents($this->keyFile, bin2hex($key), LOCK_EX) === false) {
            throw new \RuntimeException("Unable to write vault key file: {$this->keyFile}");
        }
        @chmod($this->keyFile, 0600);
        return $key;
    }

    private function encrypt(string $plaintext): string
    {
        $key = $this->getOrCreateKey();
        $iv = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt($plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($ciphertext === false) {
            throw new \RuntimeException('Failed to encrypt credential.');
        }
        return base64_encode($iv . $tag . $ciphertext);
    }

    private function decrypt(string $encoded): ?string
    {
        $raw = base64_decode($encoded, true);
        if ($raw === false || strlen($raw) < 28) {
            return null;
        }
        $iv = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $ciphertext = substr($raw, 28);
        $key = $this->getOrCreateKey();
        $plain = openssl_decrypt($ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        return $plain === false ? null : $plain;
    }
}
