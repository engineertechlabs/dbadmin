<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/Core/Autoloader.php';
\App\Core\Autoloader::register(dirname(__DIR__));

use App\Controllers\ServerAdminController;
use App\Database\DatabaseDriverInterface;

$assert = static function (bool $cond, string $msg): void {
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
    echo "PASS: {$msg}\n";
};

$iface = new ReflectionClass(DatabaseDriverInterface::class);
foreach (['getMonitoringOverview', 'getConnectionsDetail', 'getQueryStats', 'getStorageAnalysis', 'getIndexDiagnostics', 'getLocksAndTransactions'] as $m) {
    $assert($iface->hasMethod($m), "DatabaseDriverInterface defines {$m}()");
}

$ctrl = new ReflectionClass(ServerAdminController::class);
foreach (['status', 'processes', 'monitorQueries', 'monitorStorage', 'monitorIndexes', 'monitorLocks'] as $m) {
    $assert($ctrl->hasMethod($m), "ServerAdminController defines {$m}()");
}

echo "All Phase 9 Performance Monitoring tests passed.\n";
