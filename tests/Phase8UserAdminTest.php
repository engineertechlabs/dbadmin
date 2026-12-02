<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/Core/Autoloader.php';
\App\Core\Autoloader::register(dirname(__DIR__));

use App\Database\DatabaseDriverInterface;
use App\Database\MariaDB\UserAdmin as MariaUserAdmin;
use App\Database\PostgreSQL\UserAdmin as PgUserAdmin;
use App\Security\Session;
use App\Services\AppUserService;

$assert = static function (bool $cond, string $msg): void {
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
    echo "PASS: {$msg}\n";
};

// 1. AppUserService RBAC & password hashing
$tmpDir = sys_get_temp_dir() . '/dbadmin_appuser_' . bin2hex(random_bytes(4));
$session = new Session();
$appUsers = new AppUserService($tmpDir, $session);
$appUsers->saveAppUser('alice_ro', AppUserService::ROLE_READONLY, 'Str0ngPass!');
$listed = $appUsers->listAppUsers();
$assert(isset($listed['alice_ro']) && !isset($listed['alice_ro']['password_hash']), 'AppUserService hides password_hash in listAppUsers()');
$assert($appUsers->verifyCredentials('alice_ro', 'Str0ngPass!') !== null, 'AppUserService verifies valid password');
$assert($appUsers->verifyCredentials('alice_ro', 'wrong') === null, 'AppUserService rejects invalid password');
$appUsers->toggleActive('alice_ro');
$assert($appUsers->verifyCredentials('alice_ro', 'Str0ngPass!') === null, 'Deactivated app user cannot authenticate');
$appUsers->setCurrentRole(AppUserService::ROLE_READONLY);
$assert($appUsers->hasRole(AppUserService::ROLE_ADMIN) === false, 'Readonly role cannot pass admin check');
@unlink($tmpDir . '/app_users.json');
@rmdir($tmpDir);

// 2. Driver interface contracts for Phase 8
$iface = new ReflectionClass(DatabaseDriverInterface::class);
foreach ([
    'listUsers', 'createUser', 'modifyUser', 'dropUser',
    'getUserPrivileges', 'grantPrivileges', 'revokePrivileges',
    'manageRoleMembership', 'previewUserSql',
    'getServerStatus', 'getServerVariables', 'getProcessList',
] as $method) {
    $assert($iface->hasMethod($method), "DatabaseDriverInterface defines {$method}()");
}

// 3. SQL preview masks passwords
$dummyPdo = new PDO('sqlite::memory:');
$myPreview = (new MariaUserAdmin($dummyPdo))->previewUserSql('create', ['username' => 'app', 'host' => '127.0.0.1', 'password' => 'Secret123!']);
$pgPreview = (new PgUserAdmin($dummyPdo))->previewUserSql('create', ['username' => 'app_role', 'login' => true, 'password' => 'Secret123!']);
$assert(!str_contains($myPreview, 'Secret123!') && str_contains($myPreview, "'127.0.0.1'"), 'MariaDB preview masks password and preserves host');
$assert(!str_contains($pgPreview, 'Secret123!') && str_contains($pgPreview, 'LOGIN'), 'PostgreSQL preview masks password');

echo "All Phase 8 User & Server Admin tests passed.\n";
