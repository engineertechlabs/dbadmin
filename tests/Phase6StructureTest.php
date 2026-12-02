<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/Core/Autoloader.php';
\App\Core\Autoloader::register(dirname(__DIR__));

use App\Controllers\TableController;
use App\Database\DatabaseDriverInterface;
use App\Services\AuditLogService;

$assert = static function (bool $cond, string $msg): void {
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
    echo "PASS: {$msg}\n";
};

$iface = new ReflectionClass(DatabaseDriverInterface::class);
foreach (['modifyColumn', 'addForeignKey', 'dropForeignKey', 'runMaintenance', 'setTableComment'] as $method) {
    $assert($iface->hasMethod($method), "DatabaseDriverInterface defines {$method}()");
}

$ctrl = new ReflectionClass(TableController::class);
foreach (['modifyColumn', 'addForeignKey', 'dropForeignKey', 'runOperation'] as $method) {
    $assert($ctrl->hasMethod($method), "TableController defines {$method}()");
}

$tmpLogDir = sys_get_temp_dir() . '/dbadmin_audit_' . bin2hex(random_bytes(4));
$audit = new AuditLogService($tmpLogDir);
$audit->log('postgres-main', 'test_db', 'create_table', 'users');
$logContent = (string) file_get_contents($tmpLogDir . '/audit.log');
$assert(str_contains($logContent, 'action=create_table') && str_contains($logContent, 'target=users'), 'AuditLogService writes structured DDL audit entries');
@unlink($tmpLogDir . '/audit.log');
@rmdir($tmpLogDir);

echo "All Phase 6 Structure & DDL tests passed.\n";
