<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/Core/Autoloader.php';
\App\Core\Autoloader::register(dirname(__DIR__));

use App\Database\DatabaseDriverInterface;
use App\Database\MariaDB\MariaDBDriver;
use App\Database\PostgreSQL\PostgreSQLDriver;

$assert = static function (bool $cond, string $msg): void {
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
    echo "PASS: {$msg}\n";
};

// 1. Verify interface & driver methods for navigation & browsing
$iface = new ReflectionClass(DatabaseDriverInterface::class);
foreach (['listDatabases', 'listSchemas', 'listTables', 'listViews', 'listMaterializedViews', 'listFunctions', 'listSequences', 'getTableStructure', 'getTableData'] as $method) {
    $assert($iface->hasMethod($method), "DatabaseDriverInterface defines {$method}()");
}
$assert((new ReflectionClass(PostgreSQLDriver::class))->implementsInterface(DatabaseDriverInterface::class), 'PostgreSQLDriver implements DatabaseDriverInterface');
$assert((new ReflectionClass(MariaDBDriver::class))->implementsInterface(DatabaseDriverInterface::class), 'MariaDBDriver implements DatabaseDriverInterface');

// 2. Verify all 4 configured server TCP sockets are reachable
$servers = require __DIR__ . '/../config/connections.php';
foreach ($servers as $id => $srv) {
    $fp = @fsockopen($srv['host'], (int) $srv['port'], $errno, $errstr, 2.0);
    $assert($fp !== false, "TCP reachable: {$srv['name']} ({$srv['host']}:{$srv['port']})");
    if ($fp !== false) {
        fclose($fp);
    }
}

echo "All Navigation & Browse tests passed.\n";
