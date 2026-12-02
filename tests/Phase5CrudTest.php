<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/Core/Autoloader.php';
\App\Core\Autoloader::register(dirname(__DIR__));

use App\Controllers\TableController;
use App\Database\DatabaseDriverInterface;

$assert = static function (bool $cond, string $msg): void {
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
    echo "PASS: {$msg}\n";
};

$iface = new ReflectionClass(DatabaseDriverInterface::class);
foreach (['getPrimaryKeyColumns', 'getRecordByPrimaryKey', 'insertRecord', 'updateRecord', 'deleteRecord'] as $method) {
    $assert($iface->hasMethod($method), "DatabaseDriverInterface defines {$method}()");
}

$ctrl = new ReflectionClass(TableController::class);
foreach (['browse', 'insertForm', 'insertSubmit', 'editForm', 'updateSubmit', 'deleteRow', 'bulkAction'] as $method) {
    $assert($ctrl->hasMethod($method), "TableController defines {$method}()");
}

echo "All Phase 5 CRUD contract tests passed.\n";
