<?php

declare(strict_types=1);

namespace App\Database;

use App\Database\MariaDB\MariaDBDriver;
use App\Database\PostgreSQL\PostgreSQLDriver;
use App\Security\CredentialVault;
use App\Security\Session;

/**
 * Manages configured servers, active session connections, and driver instantiation.
 */
final class DatabaseManager
{
    /** @var array<string, DatabaseDriverInterface> */
    private array $drivers = [];

    public function __construct(
        private array $configuredServers,
        private Session $session,
        private CredentialVault $vault
    ) {
    }

    /**
     * Returns all available servers (preconfigured + custom saved), without exposing passwords.
     */
    public function getAllServers(): array
    {
        $servers = $this->configuredServers;
        $saved = $this->vault->loadSavedProfiles();

        foreach ($saved as $id => $profile) {
            if (isset($servers[$id])) {
                $servers[$id]['saved_username'] = $profile['username'] ?? '';
                $servers[$id]['has_saved_password'] = !empty($profile['encrypted_password']);
            } else {
                $servers[$id] = [
                    'id' => $id,
                    'name' => $profile['name'] ?? $id,
                    'driver' => $profile['driver'] ?? 'mariadb',
                    'host' => $profile['host'] ?? '127.0.0.1',
                    'port' => (int) ($profile['port'] ?? 3306),
                    'default_database' => $profile['default_database'] ?? '',
                    'charset' => $profile['charset'] ?? '',
                    'custom' => true,
                    'saved_username' => $profile['username'] ?? '',
                    'has_saved_password' => !empty($profile['encrypted_password']),
                ];
            }
        }

        $activeCreds = $this->session->get('server_credentials', []);
        foreach ($servers as $id => &$server) {
            $server['connected'] = isset($activeCreds[$id]);
            if (isset($activeCreds[$id])) {
                $server['active_username'] = $activeCreds[$id]['username'];
            }
        }
        unset($server);

        return $servers;
    }

    public function getServerConfig(string $serverId): ?array
    {
        $all = $this->getAllServers();
        return $all[$serverId] ?? null;
    }

    public function authenticateServer(
        string $serverId,
        string $username,
        string $password,
        ?string $database = null,
        bool $saveCredentials = false,
        bool $setActive = true
    ): DatabaseDriverInterface {
        $config = $this->getServerConfig($serverId);
        if ($config === null) {
            throw new \InvalidArgumentException("Unknown server: {$serverId}");
        }

        $targetDb = $database !== null && $database !== ''
            ? $database
            : (string) ($config['default_database'] ?? '');

        $conn = new DatabaseConnection(
            $serverId,
            (string) $config['name'],
            (string) $config['driver'],
            (string) $config['host'],
            (int) $config['port'],
            $username,
            $password,
            $targetDb,
            (string) ($config['charset'] ?? '')
        );

        $driver = $this->createDriver($conn);
        $driver->connect();

        // Store credentials in session only
        $creds = $this->session->get('server_credentials', []);
        $creds[$serverId] = [
            'username' => $username,
            'password' => $password,
            'database' => $targetDb,
        ];
        $this->session->set('server_credentials', $creds);
        if ($setActive) {
            $this->session->set('active_server', $serverId);
        }

        $disconnected = $this->session->get('disconnected_servers', []);
        unset($disconnected[$serverId]);
        $this->session->set('disconnected_servers', $disconnected);

        if ($saveCredentials) {
            $this->vault->saveProfile(array_merge($config, ['username' => $username]), $password);
        }

        $this->drivers[$serverId . ':' . $targetDb] = $driver;
        return $driver;
    }

    public function tryAutoLoginFromVault(string $serverId, ?string $database = null, bool $setActive = true): ?DatabaseDriverInterface
    {
        $disconnected = $this->session->get('disconnected_servers', []);
        if (!empty($disconnected[$serverId])) {
            return null;
        }
        $saved = $this->vault->loadSavedProfiles();
        if (!isset($saved[$serverId])) {
            return null;
        }
        $profile = $saved[$serverId];
        $password = $this->vault->decryptPassword($profile);
        if ($password === null || empty($profile['username'])) {
            return null;
        }
        return $this->authenticateServer($serverId, (string) $profile['username'], $password, $database, false, $setActive);
    }

    /**
     * Attempts to auto-connect all saved-vault servers that are not yet connected
     * and were not explicitly disconnected in the current session.
     */
    public function autoConnectSavedServers(): void
    {
        $creds = $this->session->get('server_credentials', []);
        $disconnected = $this->session->get('disconnected_servers', []);
        $saved = $this->vault->loadSavedProfiles();

        foreach ($saved as $id => $profile) {
            if (isset($creds[$id]) || !empty($disconnected[$id])) {
                continue;
            }
            if (empty($profile['username']) || empty($profile['encrypted_password'])) {
                continue;
            }
            try {
                $this->tryAutoLoginFromVault((string) $id, null, false);
            } catch (\Throwable) {
                // Leave offline or invalid-credential servers disconnected
            }
        }
    }

    public function getDriver(string $serverId, ?string $database = null): DatabaseDriverInterface
    {
        $creds = $this->session->get('server_credentials', []);
        if (!isset($creds[$serverId])) {
            $auto = $this->tryAutoLoginFromVault($serverId, $database);
            if ($auto !== null) {
                return $auto;
            }
            throw new \RuntimeException('AUTH_REQUIRED:' . $serverId);
        }

        $config = $this->getServerConfig($serverId);
        if ($config === null) {
            throw new \InvalidArgumentException("Unknown server: {$serverId}");
        }

        $targetDb = $database !== null && $database !== ''
            ? $database
            : (string) ($creds[$serverId]['database'] ?: $config['default_database'] ?? '');

        $cacheKey = $serverId . ':' . $targetDb;
        if (isset($this->drivers[$cacheKey])) {
            return $this->drivers[$cacheKey];
        }

        $conn = new DatabaseConnection(
            $serverId,
            (string) $config['name'],
            (string) $config['driver'],
            (string) $config['host'],
            (int) $config['port'],
            (string) $creds[$serverId]['username'],
            (string) $creds[$serverId]['password'],
            $targetDb,
            (string) ($config['charset'] ?? '')
        );

        $driver = $this->createDriver($conn);
        $driver->connect();
        $this->drivers[$cacheKey] = $driver;
        return $driver;
    }

    public function createDriver(DatabaseConnection $conn): DatabaseDriverInterface
    {
        return match ($conn->driver) {
            'pgsql' => new PostgreSQLDriver($conn),
            'mariadb', 'mysql' => new MariaDBDriver($conn),
            default => throw new \InvalidArgumentException("Unsupported driver: {$conn->driver}"),
        };
    }

    public function disconnectServer(string $serverId): void
    {
        $creds = $this->session->get('server_credentials', []);
        unset($creds[$serverId]);
        $this->session->set('server_credentials', $creds);

        $disconnected = $this->session->get('disconnected_servers', []);
        $disconnected[$serverId] = true;
        $this->session->set('disconnected_servers', $disconnected);

        foreach ($this->drivers as $key => $driver) {
            if (str_starts_with($key, $serverId . ':')) {
                $driver->disconnect();
                unset($this->drivers[$key]);
            }
        }
    }

    public function disconnectAll(): void
    {
        foreach ($this->drivers as $driver) {
            $driver->disconnect();
        }
        $this->drivers = [];
        $this->session->clear();
    }

    public function getActiveServerId(): string
    {
        $active = (string) $this->session->get('active_server', '');
        $servers = $this->getAllServers();
        if ($active !== '' && isset($servers[$active])) {
            return $active;
        }
        $first = array_key_first($servers);
        return $first !== null ? (string) $first : '';
    }

    public function setActiveServer(string $serverId): void
    {
        $this->session->set('active_server', $serverId);
    }

    public function saveCustomConnection(array $data, ?string $password = null): string
    {
        $id = (string) ($data['id'] ?? '');
        if ($id === '') {
            $slug = preg_replace('/[^a-z0-9-]+/', '-', strtolower((string) ($data['name'] ?? 'custom')));
            $id = trim((string) $slug, '-') . '-' . substr(bin2hex(random_bytes(3)), 0, 6);
        }
        $data['id'] = $id;
        $data['custom'] = !isset($this->configuredServers[$id]);
        $this->vault->saveProfile($data, $password);
        return $id;
    }

    public function removeConnection(string $serverId): void
    {
        $this->disconnectServer($serverId);
        $this->vault->removeProfile($serverId);
    }
}
