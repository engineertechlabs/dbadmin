<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/Core/Autoloader.php';
\App\Core\Autoloader::register(dirname(__DIR__));

use App\Controllers\DatabaseFeaturesController;
use App\Database\DatabaseConnection;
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

$pg = new PostgreSQLDriver(new DatabaseConnection('pg', 'PG', 'pgsql', '127.0.0.1', 5432, 'u', 'p'));
$my = new MariaDBDriver(new DatabaseConnection('my', 'MY', 'mariadb', '127.0.0.1', 3306, 'u', 'p'));

$assert($my->getCapabilities()['events'] === true, 'MariaDB reports native events capability');
$assert($pg->getCapabilities()['events'] === false, 'PostgreSQL reports no native events capability');
$assert($pg->getCapabilities()['schemas'] === true && $my->getCapabilities()['schemas'] === false, 'Schema capability differs by engine');

$threw = false;
try {
    $pg->toggleEvent('postgres', 'ev', true);
} catch (\LogicException) {
    $threw = true;
}
$assert($threw, 'PostgreSQL rejects MariaDB-only event operations');

$ctrl = new ReflectionClass(DatabaseFeaturesController::class);
foreach (['search', 'queryBuilder', 'operations', 'privileges', 'routines', 'events', 'triggers', 'tracking', 'designer', 'centralColumns'] as $m) {
    $assert($ctrl->hasMethod($m), "DatabaseFeaturesController defines {$m}()");
}

echo "All Phase 7.7 Database-Level Parity tests passed.\n";
