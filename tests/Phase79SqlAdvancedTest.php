<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/Core/Autoloader.php';
\App\Core\Autoloader::register(dirname(__DIR__));

use App\Security\Session;
use App\Services\SavedQueryService;
use App\Services\SqlExecutionService;
use App\Services\SqlHistoryService;

$assert = static function (bool $cond, string $msg): void {
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
    echo "PASS: {$msg}\n";
};

// 1. SavedQueryService
$tmpDir = sys_get_temp_dir() . '/dbadmin_sq_' . bin2hex(random_bytes(4));
$sq = new SavedQueryService($tmpDir);
$id1 = $sq->save('', 'Active Users', 'Reports', 'SELECT * FROM users WHERE active = 1;', 'postgres-main', 'postgres');
$id2 = $sq->save('', 'Orders Count', 'Sales', 'SELECT COUNT(*) FROM orders;', 'xampp-mariadb', 'shop');
$assert(count($sq->listAll()) === 2, 'SavedQueryService stores 2 queries');
$assert(count($sq->listAll('users')) === 1, 'SavedQueryService search filters by keyword');
$assert(count($sq->listAll('', 'Sales')) === 1, 'SavedQueryService filters by group');
$sq->delete($id1);
$assert(count($sq->listAll()) === 1, 'SavedQueryService deletes query');
@unlink($tmpDir . '/saved_queries.json');
@rmdir($tmpDir);

// 2. SqlHistoryService filtering & single delete
$hist = new SqlHistoryService(new Session());
$hist->clear();
$hist->record('postgres-main', 'postgres', 'public', 'SELECT 1;', 'success', 1.1, 1);
$hist->record('xampp-mariadb', 'db1', '', 'SELECT * FROM bad;', 'error', 0.0, 0, 'Table missing');
$pgOnly = $hist->all('postgres-main');
$assert(count($pgOnly) === 1, 'SqlHistoryService filters by server');
$errEntry = $hist->all('xampp-mariadb')[0];
$assert($errEntry['error'] === 'Table missing', 'SqlHistoryService stores error summary');
$hist->deleteEntry($errEntry['id']);
$assert(count($hist->all()) === 1, 'SqlHistoryService deletes single entry');

// 3. EXPLAIN ANALYZE
$exec = new SqlExecutionService();
$assert($exec->buildExplainSql('SELECT 1;', 'pgsql', 'analyze') === 'EXPLAIN (ANALYZE, BUFFERS) SELECT 1', 'PostgreSQL EXPLAIN ANALYZE includes BUFFERS');
$assert($exec->buildExplainSql('SELECT 1;', 'mariadb', 'analyze') === 'EXPLAIN ANALYZE SELECT 1', 'MariaDB EXPLAIN ANALYZE generated');

echo "All Phase 7.9 Advanced SQL tests passed.\n";
