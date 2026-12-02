<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/Core/Autoloader.php';
\App\Core\Autoloader::register(dirname(__DIR__));

use App\Controllers\DatabaseFeaturesController;
use App\Services\DesignerLayoutService;

$assert = static function (bool $cond, string $msg): void {
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
    echo "PASS: {$msg}\n";
};

// 1. DesignerLayoutService validation & persistence
$tmpDir = sys_get_temp_dir() . '/dbadmin_design_' . bin2hex(random_bytes(4));
$svc = new DesignerLayoutService($tmpDir);
$svc->save(
    'postgres-main',
    'bb_studio',
    'public',
    [
        'users' => ['x' => 120, 'y' => 80],
        'injected_fake_table' => ['x' => 50, 'y' => 50],
    ],
    ['users', 'orders'],
    1.2,
    40,
    25
);
$loaded = $svc->load('postgres-main', 'bb_studio', 'public', ['users', 'orders']);
$assert(isset($loaded['positions']['users']) && $loaded['positions']['users']['x'] === 120, 'DesignerLayoutService persists valid table coordinates');
$assert(!isset($loaded['positions']['injected_fake_table']), 'DesignerLayoutService rejects unknown table names');
$assert(abs($loaded['zoom'] - 1.2) < 0.01 && $loaded['pan_x'] === 40, 'DesignerLayoutService persists zoom and pan');
@unlink($tmpDir . '/designer_layouts.json');
@rmdir($tmpDir);

// 2. Controller methods
$ctrl = new ReflectionClass(DatabaseFeaturesController::class);
foreach (['designer', 'saveDesignerLayout', 'designerAddFk', 'designerDropFk'] as $m) {
    $assert($ctrl->hasMethod($m), "DatabaseFeaturesController defines {$m}()");
}

echo "All Phase 7.10 Designer & Relationship tests passed.\n";
