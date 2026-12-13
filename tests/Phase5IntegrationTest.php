<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/Core/Autoloader.php';
\App\Core\Autoloader::register(dirname(__DIR__));

use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Database\DatabaseConnection;
use App\Database\DatabaseManager;
use App\Security\CredentialVault;
use App\Security\LocalhostGuard;
use App\Security\Session;
use App\Services\NavigationTreeService;

$assert = static function (bool $cond, string $msg): void {
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
    echo "PASS: {$msg}\n";
};

// 1. LocalhostGuard
$localReq = new Request('GET', '/', [], [], [], ['REMOTE_ADDR' => '127.0.0.1']);
$remoteReq = new Request('GET', '/', [], [], [], ['REMOTE_ADDR' => '192.168.1.50']);
$assert(LocalhostGuard::check($localReq) === true, 'LocalhostGuard allows 127.0.0.1');
$assert(LocalhostGuard::check($remoteReq) === false, 'LocalhostGuard blocks non-localhost IP');

// 2. Router dispatch
$router = new Router();
$router->get('/ping', static fn (Request $r): Response => Response::json(['ok' => true]));
$res = $router->dispatch(new Request('GET', '/ping'));
$assert($res->getStatusCode() === 200 && str_contains($res->getBody(), '"ok":true'), 'Router dispatches GET /ping');
$notFound = $router->dispatch(new Request('GET', '/missing'));
$assert($notFound->getStatusCode() === 404, 'Router returns 404 for unknown route');

// 3. NavigationTreeService
$session = new Session();
$servers = [
    'local-mariadb' => ['id' => 'local-mariadb', 'name' => 'Local MariaDB', 'driver' => 'mariadb', 'host' => '127.0.0.1', 'port' => 3306],
    'local-pgsql' => ['id' => 'local-pgsql', 'name' => 'Local PostgreSQL', 'driver' => 'pgsql', 'host' => '127.0.0.1', 'port' => 5432],
];
$manager = new DatabaseManager($servers, $session, new CredentialVault(sys_get_temp_dir()));
$nav = new NavigationTreeService($manager);
$tree = $nav->buildTree('local-mariadb');
$assert(count($tree) === 2, 'NavigationTreeService returns 2 server nodes');

// 4. Non-destructive TCP/PDO reachability check for XAMPP MariaDB default root if available
$xamppConn = new DatabaseConnection('xampp-mariadb', 'XAMPP MariaDB', 'mariadb', '127.0.0.1', 3306, 'root', '');
$xamppDriver = $manager->createDriver($xamppConn);
$testRes = $xamppDriver->testConnection();
if ($testRes['ok']) {
    $assert(true, 'Live XAMPP MariaDB connection succeeded (' . $testRes['version'] . ')');
    $dbs = $xamppDriver->listDatabases();
    $assert(count($dbs) > 0, 'Live XAMPP MariaDB listDatabases() returned ' . count($dbs) . ' databases');
} else {
    echo "INFO: Live XAMPP MariaDB requires credentials via UI (" . $testRes['error'] . ")\n";
}

echo "All Phase 5 integration tests passed.\n";
