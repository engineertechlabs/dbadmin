<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/Core/Autoloader.php';
\App\Core\Autoloader::register(dirname(__DIR__));

use App\Database\DatabaseConnection;
use App\Database\DatabaseManager;
use App\Database\MariaDB\MariaDBDriver;
use App\Database\PostgreSQL\PostgreSQLDriver;
use App\Security\CredentialVault;
use App\Security\Csrf;
use App\Security\Session;

$assert = static function (bool $cond, string $msg): void {
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
    echo "PASS: {$msg}\n";
};

// 1. Test Session & CSRF
$session = new Session();
$csrf = new Csrf($session);
$token = $csrf->token();
$assert(strlen($token) === 64, 'CSRF token is 64 hex chars');

// 2. Test CredentialVault AES-256-GCM round-trip
$tmpVaultDir = sys_get_temp_dir() . '/dbadmin_vault_test_' . bin2hex(random_bytes(4));
$vault = new CredentialVault($tmpVaultDir);
$vault->saveProfile([
    'id' => 'test-srv',
    'name' => 'Test Server',
    'driver' => 'pgsql',
    'host' => '127.0.0.1',
    'port' => 5432,
    'username' => 'tester',
], 's3cr3t!');
$loaded = $vault->loadSavedProfiles();
$assert(isset($loaded['test-srv']), 'Vault saved profile');
$assert($vault->decryptPassword($loaded['test-srv']) === 's3cr3t!', 'Vault decrypted password matches');
$assert(!str_contains(json_encode($loaded), 's3cr3t!'), 'Plaintext password not stored in JSON');

$vault->saveProfile([
    'id' => 'test-empty',
    'name' => 'Empty Pass Server',
    'driver' => 'mariadb',
    'host' => '127.0.0.1',
    'port' => 3306,
    'username' => 'root',
], '');
$loadedEmpty = $vault->loadSavedProfiles();
$assert($vault->decryptPassword($loadedEmpty['test-empty']) === '', 'Vault decrypted empty password matches');

$cfg = require __DIR__ . '/../config/app.php';
$assert(!empty($cfg['paths']['connections']) && is_dir($cfg['paths']['connections']) && is_writable($cfg['paths']['connections']), 'Resolved connections storage directory is writable');
foreach (glob($tmpVaultDir . '/*') ?: [] as $f) {
    @unlink($f);
}
@unlink($tmpVaultDir . '/.vault.key');
@rmdir($tmpVaultDir);

// 3. Test DatabaseManager empty template + custom server registration
$servers = require __DIR__ . '/../config/connections.php';
$assert(is_array($servers), 'Connections template returns an array');
$tmpMgrDir = sys_get_temp_dir() . '/dbadmin_mgr_test_' . bin2hex(random_bytes(4));
$manager = new DatabaseManager($servers, $session, new CredentialVault($tmpMgrDir));
$savedId = $manager->saveCustomConnection([
    'name' => 'Test Local PG',
    'driver' => 'pgsql',
    'host' => '127.0.0.1',
    'port' => 5432,
    'default_database' => 'postgres',
]);
$all = $manager->getAllServers();
$assert(isset($all[$savedId]), 'Custom server registered in DatabaseManager');
$assert($all[$savedId]['port'] === 5432 && $all[$savedId]['default_database'] === 'postgres', 'Custom server config verified');
foreach (glob($tmpMgrDir . '/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($tmpMgrDir);

// 4. Test Driver capabilities & quoting
$pgDriver = new PostgreSQLDriver(new DatabaseConnection('pg', 'PG', 'pgsql', '127.0.0.1', 5432, 'u', 'p', 'postgres'));
$myDriver = new MariaDBDriver(new DatabaseConnection('my', 'MY', 'mariadb', '127.0.0.1', 3306, 'u', 'p', ''));
$assert($pgDriver->supportsSchemas() === true, 'PostgreSQL driver supports schemas');
$assert($myDriver->supportsSchemas() === false, 'MariaDB driver does not support separate schemas');
$assert($pgDriver->quoteIdentifier('a"b') === '"a""b"', 'PostgreSQL identifier quoting escapes double quotes');
$assert($myDriver->quoteIdentifier('a`b') === '`a``b`', 'MariaDB identifier quoting escapes backticks');

$threw = false;
try {
    $myDriver->createSchema('db', 's');
} catch (\LogicException) {
    $threw = true;
}
$assert($threw, 'MariaDB rejects PostgreSQL-only schema operations');

echo "All Phase 2 tests passed.\n";
