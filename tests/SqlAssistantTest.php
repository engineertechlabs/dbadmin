<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/Core/Autoloader.php';
\App\Core\Autoloader::register(dirname(__DIR__));

use App\Services\SqlAssistantService;

$assert = static function (bool $cond, string $msg): void {
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
    echo "PASS: {$msg}\n";
};

$svc = new SqlAssistantService();
$meta = [
    'tables' => [
        'users' => ['id', 'username', 'email', 'created_at', 'status'],
        'orders' => ['id', 'user_id', 'total_amount', 'created_at'],
    ],
];

// 1. Keyword typo + fuzzy schema correction + trailing semicolon
$res1 = $svc->autoCorrect('SELEC id, emial FORM usrs WHRE statuz == \'active\'', 'mariadb', $meta);
$assert($res1['changed'] === true, 'AutoCorrect detects typos and schema mismatches');
$assert(str_contains($res1['sql'], 'SELECT id, email FROM users WHERE status = \'active\';'), 'AutoCorrect fixes keywords, table/column typos, ==, and semicolon: ' . $res1['sql']);

// 2. MariaDB -> PostgreSQL dialect translation
$res2 = $svc->autoCorrect('SELECT `id`, IFNULL(`email`, \'none\') FROM `users` LIMIT 10, 25;', 'pgsql', $meta);
$assert(str_contains($res2['sql'], '"id"') && str_contains($res2['sql'], 'COALESCE("email", \'none\')'), 'AutoCorrect translates backticks and IFNULL to PostgreSQL');
$assert(str_contains($res2['sql'], 'LIMIT 25 OFFSET 10'), 'AutoCorrect converts LIMIT offset, count to PostgreSQL LIMIT count OFFSET offset');

// 3. SHOW TABLES -> PostgreSQL query
$res3 = $svc->autoCorrect('SHOW TABLES;', 'pgsql', $meta);
$assert(str_contains($res3['sql'], 'pg_tables'), 'AutoCorrect translates SHOW TABLES for PostgreSQL');

// 4. PostgreSQL -> MariaDB dialect translation
$res4 = $svc->autoCorrect('SELECT "u"."id", "u"."email"::text FROM "users" u WHERE "u"."email" ILIKE \'%@test.com\'', 'mariadb', $meta);
$assert(str_contains($res4['sql'], '`u`.`id`') && str_contains($res4['sql'], 'CAST(`u`.`email` AS CHAR)'), 'AutoCorrect converts double-quoted identifiers and ::text cast for MariaDB');
$assert(str_contains($res4['sql'], 'LIKE'), 'AutoCorrect converts ILIKE to LIKE for MariaDB');

// 5. String literals & comments preserved
$res5 = $svc->autoCorrect("SELECT 'SELEC FORM WHRE' AS txt FROM users -- WHRE comment", 'mariadb', $meta);
$assert(str_contains($res5['sql'], "'SELEC FORM WHRE'") && str_contains($res5['sql'], '-- WHRE comment'), 'AutoCorrect preserves string literals and comments');

// 6. Error-driven fix: PostgreSQL double-quoted string literal ("active" treated as column)
$fix1 = $svc->fixQueryFromError(
    'SELECT id FROM users WHERE status = "active";',
    'SQLSTATE[42703]: Undefined column: 7 ERROR: column "active" does not exist',
    'pgsql',
    $meta
);
$assert($fix1['fixed'] === true && str_contains($fix1['sql'], "'active'"), 'FixQuery converts double-quoted string literal to single quotes in PostgreSQL');

// 7. Error-driven fix: MariaDB unknown column
$fix2 = $svc->fixQueryFromError(
    'SELECT id, usrname FROM users;',
    "SQLSTATE[42S22]: Column not found: 1054 Unknown column 'usrname' in 'field list'",
    'mariadb',
    $meta
);
$assert($fix2['fixed'] === true && str_contains($fix2['sql'], 'username'), 'FixQuery repairs misspelled column from MariaDB error');

// 8. Error-driven fix: PostgreSQL GROUP BY missing column
$fix3 = $svc->fixQueryFromError(
    'SELECT status, COUNT(*) FROM users ORDER BY status;',
    'ERROR: column "status" must appear in the GROUP BY clause or be used in an aggregate function',
    'pgsql',
    $meta
);
$assert($fix3['fixed'] === true && str_contains($fix3['sql'], 'GROUP BY "status" ORDER BY status'), 'FixQuery inserts missing GROUP BY column before ORDER BY');

// 9. Error-driven fix: stray comma before FROM + LIMIT before ORDER BY
$fix4 = $svc->fixQueryFromError(
    'SELECT id, email, FROM users LIMIT 10 ORDER BY id DESC;',
    "You have an error in your SQL syntax; check the manual near 'FROM users'",
    'mariadb',
    $meta
);
$assert($fix4['fixed'] === true && str_contains($fix4['sql'], 'SELECT id, email FROM users ORDER BY id DESC LIMIT 10;'), 'FixQuery removes stray comma and reorders ORDER BY before LIMIT');

// 10. Unbalanced parentheses warning
$res6 = $svc->autoCorrect('SELECT COUNT(* FROM users;', 'mariadb', $meta);
$assert(!empty($res6['warnings']), 'AutoCorrect warns on unbalanced parentheses');

// 11. Stray '$' or '&34' in SELECT list
$res7 = $svc->autoCorrect('SELEC $ FROM `assessments` LIMIT 25;', 'mariadb', $meta);
$assert($res7['sql'] === 'SELECT * FROM `assessments` LIMIT 25;', 'AutoCorrect fixes SELEC $ FROM to SELECT * FROM');
$res8 = $svc->autoCorrect('SELECT &34 FROM `assessments` LIMIT 25;', 'mariadb', $meta);
$assert($res8['sql'] === 'SELECT * FROM `assessments` LIMIT 25;', 'AutoCorrect fixes SELECT &34 FROM to SELECT * FROM');

// 12. Real-world clause typos like FOM, FRM, WHR, ST
$res9 = $svc->autoCorrect('SELECT `id`, `username` FOM `users` WHERE 1;', 'mariadb', $meta);
$assert($res9['sql'] === 'SELECT `id`, `username` FROM `users` WHERE 1;', 'AutoCorrect fixes FOM to FROM: ' . $res9['sql']);

$res10 = $svc->autoCorrect('SLCT `id` FOMM `users` WHERR `id` = 1;', 'mariadb', $meta);
$assert($res10['sql'] === 'SELECT `id` FROM `users` WHERE `id` = 1;', 'AutoCorrect fuzzy-fixes SLCT/FOMM/WHERR: ' . $res10['sql']);

echo "All SQL Assistant tests passed.\n";
