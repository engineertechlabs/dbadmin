<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/Core/Autoloader.php';
\App\Core\Autoloader::register(dirname(__DIR__));

use App\Database\DatabaseConnection;
use App\Database\MariaDB\MariaDBDriver;
use App\Services\BackupService;
use App\Services\ImportService;
use App\Services\TemporaryFileManager;

$assert = static function (bool $cond, string $msg): void {
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
    echo "PASS: {$msg}\n";
};

// 1. TemporaryFileManager
$tmpDir = sys_get_temp_dir() . '/dbadmin_tmp_test_' . bin2hex(random_bytes(4));
$tmpMgr = new TemporaryFileManager($tmpDir);
$f = $tmpMgr->createTempFile('test_', 'sql');
$assert(is_file($f), 'TemporaryFileManager creates temp file');
$tmpMgr->remove($f);
$assert(!is_file($f), 'TemporaryFileManager removes temp file');
@rmdir($tmpDir);

// 2. BackupService binary discovery
$backup = new BackupService(new TemporaryFileManager(__DIR__ . '/../storage/tmp'));
$utils = $backup->getAvailableUtilities();
foreach (['mysqldump', 'mariadb-dump', 'mysql', 'mariadb', 'pg_dump', 'pg_restore', 'psql'] as $bin) {
    $assert(!empty($utils[$bin]), "BackupService located {$bin} ({$utils[$bin]})");
}

// 3. XXE rejection in XML import
$xxeFile = tempnam(sys_get_temp_dir(), 'xxe_');
file_put_contents($xxeFile, '<?xml version="1.0"?><!DOCTYPE foo [<!ENTITY xxe SYSTEM "file:///etc/passwd">]><database><table name="t"><row><column name="c">&xxe;</column></row></table></database>');
$dummyDriver = new MariaDBDriver(new DatabaseConnection('x', 'x', 'mariadb', '127.0.0.1', 3306, 'u', 'p'));
$import = new ImportService();
$threw = false;
try {
    $import->importXmlFile($dummyDriver, $xxeFile, 'db', 't');
} catch (\InvalidArgumentException $e) {
    $threw = str_contains($e->getMessage(), 'XXE');
}
@unlink($xxeFile);
$assert($threw, 'ImportService rejects XML DOCTYPE/ENTITY (XXE protection)');

echo "All Phase 7 Import & Export tests passed.\n";
