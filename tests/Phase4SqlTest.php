<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/Core/Autoloader.php';
\App\Core\Autoloader::register(dirname(__DIR__));

use App\Security\Session;
use App\Services\SqlExecutionService;
use App\Services\SqlHistoryService;
use App\Services\SqlResultFormatter;

$assert = static function (bool $cond, string $msg): void {
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
    echo "PASS: {$msg}\n";
};

$execService = new SqlExecutionService();

// 1. Statement splitting: quotes, comments, and PostgreSQL dollar-quoting
$stmts = $execService->splitStatements(
    "SELECT 'a;b' AS x; -- comment ; ignored\n/* block ; comment */\nSELECT 1;",
    'mariadb'
);
$assert(count($stmts) === 2, 'MariaDB splitter respects quotes and comments');

$pgSql = "CREATE FUNCTION f() RETURNS void AS \$fn\$ BEGIN PERFORM 'x;y'; END; \$fn\$ LANGUAGE plpgsql; SELECT 42;";
$pgStmts = $execService->splitStatements($pgSql, 'pgsql');
$assert(count($pgStmts) === 2, 'PostgreSQL splitter respects dollar-quoted strings');
$assert(str_contains($pgStmts[0], "\$fn\$"), 'PostgreSQL dollar-quoted body preserved');

// 2. EXPLAIN generation (never auto-runs EXPLAIN ANALYZE)
$expMy = $execService->buildExplainSql('SELECT * FROM users;', 'mariadb', 'default');
$expMyJson = $execService->buildExplainSql('SELECT * FROM users;', 'mariadb', 'json');
$expPg = $execService->buildExplainSql('SELECT * FROM users;', 'pgsql', 'default');
$assert($expMy === 'EXPLAIN SELECT * FROM users', 'MariaDB EXPLAIN built');
$assert($expMyJson === 'EXPLAIN FORMAT=JSON SELECT * FROM users', 'MariaDB EXPLAIN FORMAT=JSON built');
$assert($expPg === 'EXPLAIN SELECT * FROM users', 'PostgreSQL EXPLAIN built without ANALYZE');

// 3. History service
$session = new Session();
$history = new SqlHistoryService($session);
$history->clear();
$history->record('postgres-main', 'postgres', 'public', 'SELECT 1;', 'success', 1.25, 1);
$history->record('xampp-mariadb', 'test', '', 'BAD SQL;', 'error', 0.0, 0);
$all = $history->all();
$assert(count($all) === 2 && $all[0]['status'] === 'error', 'SqlHistoryService records and orders newest first');
$history->clear();
$assert(count($history->all()) === 0, 'SqlHistoryService clears history');

// 4. Result formatter: NULL, binary, Unicode, JSON, CSV
$nullCell = SqlResultFormatter::formatCell(null);
$binCell = SqlResultFormatter::formatCell("\x00\xFF\xFE");
$uniCell = SqlResultFormatter::formatCell('こんにちは');
$assert($nullCell['is_null'] === true && $nullCell['display'] === 'NULL', 'Formatter handles NULL');
$assert($binCell['is_binary'] === true && $binCell['display'] === '[BLOB - 3 B]', 'Formatter handles binary');
$assert($uniCell['display'] === 'こんにちは', 'Formatter preserves UTF-8');

$json = SqlResultFormatter::toJson(['id', 'bin'], [['id' => 1, 'bin' => "\x00\x01"]]);
$assert(str_contains($json, 'base64:'), 'JSON export encodes binary safely');

ob_start();
SqlResultFormatter::streamCsv(['id', 'note'], [['id' => 1, 'note' => null], ['id' => 2, 'note' => "a,b\nc"]]);
$csv = (string) ob_get_clean();
$assert(str_contains($csv, '1,NULL') && str_contains($csv, '"a,b'), 'CSV export handles NULL, commas, and newlines');

echo "All Phase 4 SQL tests passed.\n";
