<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/Core/Autoloader.php';
\App\Core\Autoloader::register(dirname(__DIR__));

use App\Core\Request;
use App\Database\DatabaseDriverInterface;
use App\Security\Csrf;
use App\Security\Session;
use App\Services\ExportService;
use App\Services\ImportService;
use App\Services\SqlExecutionService;

$assert = static function (bool $cond, string $msg): void {
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
    echo "PASS: {$msg}\n";
};

// 1. CSRF verification
$session = new Session();
$csrf = new Csrf($session);
$tok = $csrf->token();
$assert($csrf->verify(new Request('POST', '/sql', [], ['_csrf' => $tok])) === true, 'CSRF accepts valid POST token');
$assert($csrf->verify(new Request('POST', '/sql', [], ['_csrf' => 'invalid'])) === false, 'CSRF rejects invalid POST token');
$assert($csrf->verify(new Request('POST', '/sql', [], [])) === false, 'CSRF rejects missing POST token');

// 2. End-to-end SQL + Export + Import round-trip using an in-memory PDO SQLite driver
$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$pdo->exec('CREATE TABLE items (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, note TEXT, payload BLOB)');

$driver = new class($pdo) implements DatabaseDriverInterface {
    private array $last = [];
    public function __construct(private PDO $pdo) {}
    public function connect(): void {}
    public function disconnect(): void {}
    public function testConnection(): array { return ['ok' => true, 'version' => 'sqlite', 'latency_ms' => 0.1]; }
    public function getDriverName(): string { return 'mariadb'; }
    public function getServerVersion(): string { return '3.x'; }
    public function supportsSchemas(): bool { return false; }
    public function quoteIdentifier(string $i): string { return '"' . str_replace('"', '""', $i) . '"'; }
    public function listDatabases(): array { return [['name' => 'mem']]; }
    public function getDatabaseInfo(string $d): array { return ['name' => 'mem']; }
    public function listSchemas(?string $d = null): array { return []; }
    public function listTables(string $d, ?string $s = null): array { return [['name' => 'items']]; }
    public function listViews(string $d, ?string $s = null): array { return []; }
    public function listMaterializedViews(string $d, ?string $s = null): array { return []; }
    public function listFunctions(string $d, ?string $s = null): array { return []; }
    public function listSequences(string $d, ?string $s = null): array { return []; }
    public function getTableStructure(string $d, string $t, ?string $s = null): array {
        return [
            ['name' => 'id', 'is_primary' => true, 'generated_mode' => ''],
            ['name' => 'name', 'is_primary' => false, 'generated_mode' => ''],
            ['name' => 'note', 'is_primary' => false, 'generated_mode' => ''],
            ['name' => 'payload', 'is_primary' => false, 'generated_mode' => ''],
        ];
    }
    public function getTableIndexes(string $d, string $t, ?string $s = null): array { return []; }
    public function getTableConstraints(string $d, string $t, ?string $s = null): array { return []; }
    public function getForeignKeys(string $d, string $t, ?string $s = null): array { return []; }
    public function listTriggers(string $d, string $t, ?string $s = null): array { return []; }
    public function getTableData(string $d, string $t, array $o = [], ?string $s = null): array { return ['rows' => [], 'total' => 0, 'limit' => 25, 'offset' => 0]; }
    public function getPrimaryKeyColumns(string $d, string $t, ?string $s = null): array { return ['id']; }
    public function getRecordByPrimaryKey(string $d, string $t, array $pk, ?string $s = null): ?array { return null; }
    public function insertRecord(string $d, string $t, array $data, ?string $s = null): int|string {
        $cols = implode(', ', array_keys($data));
        $ph = implode(', ', array_fill(0, count($data), '?'));
        $stmt = $this->pdo->prepare("INSERT INTO {$t} ({$cols}) VALUES ({$ph})");
        $stmt->execute(array_values($data));
        return $this->pdo->lastInsertId();
    }
    public function updateRecord(string $d, string $t, array $pk, array $data, ?string $s = null): int { return 0; }
    public function deleteRecord(string $d, string $t, array $pk, ?string $s = null): int { return 0; }
    public function executeQuery(string $sql, array $params = []): array {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $cols = [];
        $rows = [];
        if ($stmt->columnCount() > 0) {
            for ($i = 0; $i < $stmt->columnCount(); $i++) {
                $m = $stmt->getColumnMeta($i);
                $cols[] = $m['name'];
            }
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
        return $this->last = ['columns' => $cols, 'rows' => $rows, 'row_count' => count($rows), 'has_result_set' => $stmt->columnCount() > 0, 'duration_ms' => 0.1];
    }
    public function getQueryResults(): array { return $this->last; }
    public function createDatabase(string $n, array $o = []): void {}
    public function dropDatabase(string $n): void {}
    public function renameDatabase(string $o, string $n): void {}
    public function createSchema(string $d, string $s): void {}
    public function dropSchema(string $d, string $s, bool $c = false): void {}
    public function renameSchema(string $d, string $o, string $n): void {}
    public function createTable(string $d, string $t, array $c, array $o = [], ?string $s = null): void {}
    public function dropTable(string $d, string $t, ?string $s = null): void {}
    public function truncateTable(string $d, string $t, ?string $s = null): void {}
    public function renameTable(string $d, string $o, string $n, ?string $s = null): void {}
    public function duplicateTable(string $d, string $s, string $t, bool $w = true, ?string $sc = null): void {}
    public function addColumn(string $d, string $t, array $c, ?string $s = null): void {}
    public function modifyColumn(string $d, string $t, string $o, array $c, ?string $s = null): void {}
    public function dropColumn(string $d, string $t, string $c, ?string $s = null): void {}
    public function addIndex(string $d, string $t, string $i, array $c, string $ty = 'INDEX', ?string $s = null): void {}
    public function dropIndex(string $d, string $t, string $i, ?string $s = null): void {}
    public function addForeignKey(string $d, string $t, array $f, ?string $s = null): void {}
    public function dropForeignKey(string $d, string $t, string $c, ?string $s = null): void {}
    public function runMaintenance(string $d, string $t, string $o, ?string $s = null): array { return []; }
    public function setTableComment(string $d, string $t, string $c, ?string $s = null): void {}
    public function getTableCreateSql(string $d, string $t, ?string $s = null): string { return ''; }
    public function listUsers(): array { return []; }
    public function createUser(array $s): void {}
    public function modifyUser(string $i, array $s): void {}
    public function dropUser(string $i): void {}
    public function getUserPrivileges(string $i, ?string $d = null): array { return []; }
    public function grantPrivileges(string $i, array $p, string $sc = 'global', string $t = '*', ?string $tb = null): void {}
    public function revokePrivileges(string $i, array $p, string $sc = 'global', string $t = '*', ?string $tb = null): void {}
    public function manageRoleMembership(string $r, string $m, string $a = 'grant'): void {}
    public function previewUserSql(string $a, array $s): string { return ''; }
    public function getServerStatus(): array { return []; }
    public function getServerVariables(string $f = ''): array { return []; }
    public function getProcessList(): array { return []; }
    public function getCapabilities(): array { return ['events' => false]; }
    public function searchDatabase(string $d, string $t, array $tb = [], string $m = 'partial', bool $c = false, ?string $s = null): array { return []; }
    public function listDatabaseRoutines(string $d, ?string $s = null): array { return []; }
    public function dropRoutine(string $d, string $n, string $t = 'FUNCTION', ?string $s = null): void {}
    public function listDatabaseEvents(string $d): array { return []; }
    public function toggleEvent(string $d, string $n, bool $e): void {}
    public function dropEvent(string $d, string $n): void {}
    public function listDatabaseTriggers(string $d, ?string $s = null): array { return []; }
    public function dropTrigger(string $d, string $tb, string $n, ?string $s = null): void {}
    public function getDatabaseRelationships(string $d, ?string $s = null): array { return ['tables' => [], 'relations' => []]; }
    public function getDatabasePrivileges(string $d): array { return []; }
    public function getMonitoringOverview(): array { return []; }
    public function getConnectionsDetail(array $o = []): array { return ['rows' => [], 'total' => 0, 'limit' => 50, 'offset' => 0]; }
    public function getQueryStats(): array { return ['available' => false, 'rows' => []]; }
    public function getStorageAnalysis(array $o = []): array { return ['databases' => [], 'tables' => [], 'total_tables' => 0]; }
    public function getIndexDiagnostics(): array { return ['rows' => []]; }
    public function getLocksAndTransactions(): array { return ['transactions' => [], 'locks' => []]; }
    public function getPdo(): PDO { return $this->pdo; }
};

$exec = new SqlExecutionService();
$res = $exec->execute($driver, "INSERT INTO items (name, note) VALUES ('alpha', NULL); INSERT INTO items (name, note) VALUES ('beta', 'hello'); SELECT * FROM items;");
$assert(count($res['statements']) === 3, 'SqlExecutionService executes 3 statements in order');
$assert($res['statements'][2]['result']['row_count'] === 2, 'SELECT returns 2 inserted rows');

$export = new ExportService();
$import = new ImportService();

// JSON export + import round-trip
ob_start();
$export->streamJsonExport($driver, 'main', ['items']);
$jsonOut = (string) ob_get_clean();
$tmpJson = tempnam(sys_get_temp_dir(), 'uda_json_');
file_put_contents($tmpJson, $jsonOut);
$pdo->exec('DELETE FROM items');
$impRes = $import->importJsonFile($driver, $tmpJson, 'main', 'items');
@unlink($tmpJson);
$assert($impRes['rows_inserted'] === 2, 'JSON export -> import round-trip restored 2 rows');

// XML export + import round-trip
ob_start();
$export->streamXmlExport($driver, 'main', ['items']);
$xmlOut = (string) ob_get_clean();
$tmpXml = tempnam(sys_get_temp_dir(), 'uda_xml_');
file_put_contents($tmpXml, $xmlOut);
$pdo->exec('DELETE FROM items');
$xmlImp = $import->importXmlFile($driver, $tmpXml, 'main', 'items');
@unlink($tmpXml);
$assert($xmlImp['rows_inserted'] === 2, 'XML export -> import round-trip restored 2 rows');

echo "All Phase 7.5 Stabilization tests passed.\n";
