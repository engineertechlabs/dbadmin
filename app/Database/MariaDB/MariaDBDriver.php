<?php

declare(strict_types=1);

namespace App\Database\MariaDB;

use App\Database\DatabaseConnection;
use App\Database\DatabaseDriverInterface;

/**
 * MariaDB/MySQL driver implemented over PDO_MYSQL.
 */
final class MariaDBDriver implements DatabaseDriverInterface
{
    private ?\PDO $pdo = null;
    private ?MetadataProvider $metadata = null;
    private ?SchemaManager $schemaManager = null;
    private array $lastQueryResults = [];

    public function __construct(private DatabaseConnection $connection)
    {
    }

    public function connect(): void
    {
        if ($this->pdo !== null) {
            return;
        }
        $charset = $this->connection->charset !== '' ? $this->connection->charset : 'utf8mb4';
        $dsn = sprintf(
            'mysql:host=%s;port=%d;charset=%s',
            $this->connection->host,
            $this->connection->port,
            $charset
        );
        if ($this->connection->database !== '') {
            $dsn .= ';dbname=' . $this->connection->database;
        }
        $this->pdo = new \PDO($dsn, $this->connection->username, $this->connection->getPassword(), [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        ]);
        $this->metadata = new MetadataProvider($this->pdo);
        $this->schemaManager = new SchemaManager($this->pdo);
    }

    public function disconnect(): void
    {
        $this->pdo = null;
        $this->metadata = null;
        $this->schemaManager = null;
    }

    public function testConnection(): array
    {
        $start = microtime(true);
        try {
            $this->connect();
            $version = $this->getServerVersion();
            return [
                'ok' => true,
                'version' => $version,
                'latency_ms' => round((microtime(true) - $start) * 1000, 2),
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'error' => $e->getMessage(),
                'latency_ms' => round((microtime(true) - $start) * 1000, 2),
            ];
        }
    }

    public function getDriverName(): string
    {
        return 'mariadb';
    }

    public function getServerVersion(): string
    {
        $this->connect();
        return (string) $this->pdo->query('SELECT VERSION()')->fetchColumn();
    }

    public function supportsSchemas(): bool
    {
        return false;
    }

    public function quoteIdentifier(string $identifier): string
    {
        return '`' . str_replace('`', '``', $identifier) . '`';
    }

    public function getPdo(): \PDO
    {
        $this->connect();
        return $this->pdo;
    }

    public function listDatabases(): array
    {
        $this->connect();
        return $this->metadata->listDatabases();
    }

    public function getDatabaseInfo(string $database): array
    {
        $this->connect();
        return $this->metadata->getDatabaseInfo($database);
    }

    public function listSchemas(?string $database = null): array
    {
        return [];
    }

    public function listTables(string $database, ?string $schema = null): array
    {
        $this->connect();
        return $this->metadata->listTables($database);
    }

    public function listViews(string $database, ?string $schema = null): array
    {
        $this->connect();
        return $this->metadata->listViews($database);
    }

    public function listMaterializedViews(string $database, ?string $schema = null): array
    {
        return [];
    }

    public function listFunctions(string $database, ?string $schema = null): array
    {
        $this->connect();
        return $this->metadata->listFunctions($database);
    }

    public function listSequences(string $database, ?string $schema = null): array
    {
        return [];
    }

    public function getTableStructure(string $database, string $table, ?string $schema = null): array
    {
        $this->connect();
        return $this->metadata->getTableStructure($database, $table);
    }

    public function getTableIndexes(string $database, string $table, ?string $schema = null): array
    {
        $this->connect();
        return $this->metadata->getTableIndexes($database, $table);
    }

    public function getTableConstraints(string $database, string $table, ?string $schema = null): array
    {
        $this->connect();
        return $this->metadata->getTableConstraints($database, $table);
    }

    public function getForeignKeys(string $database, string $table, ?string $schema = null): array
    {
        $this->connect();
        return $this->metadata->getForeignKeys($database, $table);
    }

    public function listTriggers(string $database, string $table, ?string $schema = null): array
    {
        $this->connect();
        return $this->metadata->listTriggers($database, $table);
    }

    public function getTableData(string $database, string $table, array $options = [], ?string $schema = null): array
    {
        $this->connect();
        $start = microtime(true);
        $qualified = $this->schemaManager->qualifyTable($database, $table);

        $limit = max(1, min(500, (int) ($options['limit'] ?? 25)));
        $offset = max(0, (int) ($options['offset'] ?? 0));
        $validCols = array_column($this->getTableStructure($database, $table), 'name');
        $requestedSort = isset($options['sort']) && $options['sort'] !== '' ? (string) $options['sort'] : null;
        $sortCol = ($requestedSort !== null && in_array($requestedSort, $validCols, true)) ? $requestedSort : null;
        $sortDir = strtoupper((string) ($options['dir'] ?? 'ASC')) === 'DESC' ? 'DESC' : 'ASC';

        $whereSql = '';
        $params = [];
        if (!empty($options['filters']) && is_array($options['filters'])) {
            $clauses = [];
            $i = 0;
            foreach ($options['filters'] as $filter) {
                $col = (string) ($filter['column'] ?? '');
                $op = strtoupper((string) ($filter['operator'] ?? '='));
                $val = $filter['value'] ?? '';
                if ($col === '' || !in_array($col, $validCols, true)) {
                    continue;
                }
                $qCol = $this->quoteIdentifier($col);
                $paramKey = ':f' . $i++;
                if ($op === 'IS NULL' || $op === 'IS NOT NULL') {
                    $clauses[] = "{$qCol} {$op}";
                } elseif (in_array($op, ['=', '!=', '<', '<=', '>', '>=', 'LIKE'], true)) {
                    $clauses[] = "{$qCol} {$op} {$paramKey}";
                    $params[$paramKey] = $val;
                }
            }
            if (!empty($clauses)) {
                $glue = strtoupper((string) ($options['filter_glue'] ?? 'AND')) === 'OR' ? ' OR ' : ' AND ';
                $whereSql = ' WHERE ' . implode($glue, $clauses);
            }
        }

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM {$qualified}{$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $orderSql = $sortCol !== null ? ' ORDER BY ' . $this->quoteIdentifier($sortCol) . ' ' . $sortDir : '';
        $dataSql = "SELECT * FROM {$qualified}{$whereSql}{$orderSql} LIMIT {$limit} OFFSET {$offset}";
        $stmt = $this->pdo->prepare($dataSql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        return [
            'rows' => $rows,
            'total' => $total,
            'limit' => $limit,
            'offset' => $offset,
            'duration_ms' => round((microtime(true) - $start) * 1000, 2),
        ];
    }

    public function getPrimaryKeyColumns(string $database, string $table, ?string $schema = null): array
    {
        $structure = $this->getTableStructure($database, $table);
        return array_values(array_map(
            static fn (array $c): string => (string) $c['name'],
            array_filter($structure, static fn (array $c): bool => !empty($c['is_primary']))
        ));
    }

    public function getRecordByPrimaryKey(string $database, string $table, array $primaryKey, ?string $schema = null): ?array
    {
        $this->connect();
        $pkCols = $this->getPrimaryKeyColumns($database, $table);
        if (empty($pkCols) || count($primaryKey) !== count($pkCols)) {
            return null;
        }
        $qualified = $this->schemaManager->qualifyTable($database, $table);
        $wheres = [];
        $params = [];
        $i = 0;
        foreach ($pkCols as $col) {
            if (!array_key_exists($col, $primaryKey)) {
                return null;
            }
            $val = $primaryKey[$col];
            $key = ':pk' . $i++;
            $wheres[] = $this->quoteIdentifier($col) . ' = ' . $key;
            $params[$key] = $val;
        }
        $stmt = $this->pdo->prepare('SELECT * FROM ' . $qualified . ' WHERE ' . implode(' AND ', $wheres) . ' LIMIT 1');
        $stmt->execute($params);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function insertRecord(string $database, string $table, array $data, ?string $schema = null): int|string
    {
        $this->connect();
        $qualified = $this->schemaManager->qualifyTable($database, $table);
        $structure = $this->getTableStructure($database, $table);
        $writableCols = [];
        foreach ($structure as $col) {
            if (empty($col['generated_mode'])) {
                $writableCols[] = (string) $col['name'];
            }
        }

        $filtered = [];
        foreach ($data as $col => $val) {
            if (in_array((string) $col, $writableCols, true)) {
                $filtered[(string) $col] = $val;
            }
        }

        if (empty($filtered)) {
            $this->pdo->exec("INSERT INTO {$qualified} () VALUES ()");
            return $this->pdo->lastInsertId();
        }

        $cols = [];
        $placeholders = [];
        $params = [];
        $i = 0;
        foreach ($filtered as $col => $val) {
            $cols[] = $this->quoteIdentifier($col);
            $key = ':p' . $i++;
            $placeholders[] = $key;
            $params[$key] = $val;
        }
        $sql = sprintf('INSERT INTO %s (%s) VALUES (%s)', $qualified, implode(', ', $cols), implode(', ', $placeholders));
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $id = $this->pdo->lastInsertId();
        return $id !== '' && $id !== '0' ? $id : $stmt->rowCount();
    }

    public function updateRecord(string $database, string $table, array $primaryKey, array $data, ?string $schema = null): int
    {
        $this->connect();
        $pkCols = $this->getPrimaryKeyColumns($database, $table);
        if (empty($pkCols) || count($primaryKey) !== count($pkCols)) {
            throw new \InvalidArgumentException('Valid primary key is required for update.');
        }
        foreach ($pkCols as $col) {
            if (!array_key_exists($col, $primaryKey)) {
                throw new \InvalidArgumentException("Missing primary key column: {$col}");
            }
        }

        $structure = $this->getTableStructure($database, $table);
        $writableCols = [];
        foreach ($structure as $col) {
            if (empty($col['generated_mode'])) {
                $writableCols[] = (string) $col['name'];
            }
        }

        $filteredData = [];
        foreach ($data as $col => $val) {
            if (in_array((string) $col, $writableCols, true)) {
                $filteredData[(string) $col] = $val;
            }
        }
        if (empty($filteredData)) {
            throw new \InvalidArgumentException('No writable columns provided for update.');
        }

        $qualified = $this->schemaManager->qualifyTable($database, $table);
        $sets = [];
        $params = [];
        $i = 0;
        foreach ($filteredData as $col => $val) {
            $key = ':u' . $i++;
            $sets[] = $this->quoteIdentifier($col) . ' = ' . $key;
            $params[$key] = $val;
        }
        $wheres = [];
        foreach ($pkCols as $col) {
            $val = $primaryKey[$col];
            if ($val === null) {
                $wheres[] = $this->quoteIdentifier($col) . ' IS NULL';
            } else {
                $key = ':w' . $i++;
                $wheres[] = $this->quoteIdentifier($col) . ' = ' . $key;
                $params[$key] = $val;
            }
        }
        $sql = sprintf('UPDATE %s SET %s WHERE %s LIMIT 1', $qualified, implode(', ', $sets), implode(' AND ', $wheres));
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    public function deleteRecord(string $database, string $table, array $primaryKey, ?string $schema = null): int
    {
        $this->connect();
        $pkCols = $this->getPrimaryKeyColumns($database, $table);
        if (empty($pkCols) || count($primaryKey) !== count($pkCols)) {
            throw new \InvalidArgumentException('Valid primary key is required for safe deletion.');
        }
        foreach ($pkCols as $col) {
            if (!array_key_exists($col, $primaryKey)) {
                throw new \InvalidArgumentException("Missing primary key column: {$col}");
            }
        }

        $qualified = $this->schemaManager->qualifyTable($database, $table);
        $wheres = [];
        $params = [];
        $i = 0;
        foreach ($pkCols as $col) {
            $val = $primaryKey[$col];
            if ($val === null) {
                $wheres[] = $this->quoteIdentifier($col) . ' IS NULL';
            } else {
                $key = ':w' . $i++;
                $wheres[] = $this->quoteIdentifier($col) . ' = ' . $key;
                $params[$key] = $val;
            }
        }
        $sql = sprintf('DELETE FROM %s WHERE %s LIMIT 1', $qualified, implode(' AND ', $wheres));
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    public function executeQuery(string $sql, array $params = []): array
    {
        $this->connect();
        $start = microtime(true);
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $columns = [];
        $rows = [];
        if ($stmt->columnCount() > 0) {
            for ($i = 0; $i < $stmt->columnCount(); $i++) {
                $meta = $stmt->getColumnMeta($i);
                $columns[] = $meta['name'] ?? ('col_' . $i);
            }
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        }

        $result = [
            'columns' => $columns,
            'rows' => $rows,
            'row_count' => $stmt->columnCount() > 0 ? count($rows) : $stmt->rowCount(),
            'has_result_set' => $stmt->columnCount() > 0,
            'duration_ms' => round((microtime(true) - $start) * 1000, 2),
        ];
        $this->lastQueryResults = $result;
        return $result;
    }

    public function getQueryResults(): array
    {
        return $this->lastQueryResults;
    }

    public function createDatabase(string $name, array $options = []): void
    {
        $this->connect();
        $this->schemaManager->createDatabase($name, $options);
    }

    public function dropDatabase(string $name): void
    {
        $this->connect();
        $this->schemaManager->dropDatabase($name);
    }

    public function renameDatabase(string $oldName, string $newName): void
    {
        throw new \LogicException('MariaDB/MySQL does not support direct RENAME DATABASE. Use dump & restore or rename tables into a new database.');
    }

    public function changeDatabaseOwner(string $database, string $newOwner, bool $reassignObjects = false): void
    {
        throw new \LogicException('MariaDB/MySQL does not have database owners; manage user privileges instead.');
    }

    public function createSchema(string $database, string $schema): void
    {
        throw new \LogicException('MariaDB/MySQL uses databases as the primary namespace; separate schemas are not supported.');
    }

    public function dropSchema(string $database, string $schema, bool $cascade = false): void
    {
        throw new \LogicException('MariaDB/MySQL uses databases as the primary namespace; separate schemas are not supported.');
    }

    public function renameSchema(string $database, string $oldSchema, string $newSchema): void
    {
        throw new \LogicException('MariaDB/MySQL uses databases as the primary namespace; separate schemas are not supported.');
    }

    public function createTable(string $database, string $table, array $columns, array $options = [], ?string $schema = null): void
    {
        $this->connect();
        $this->schemaManager->createTable($database, $table, $columns, $options);
    }

    public function dropTable(string $database, string $table, ?string $schema = null): void
    {
        $this->connect();
        $this->schemaManager->dropTable($database, $table);
    }

    public function truncateTable(string $database, string $table, ?string $schema = null): void
    {
        $this->connect();
        $this->schemaManager->truncateTable($database, $table);
    }

    public function renameTable(string $database, string $oldTable, string $newTable, ?string $schema = null): void
    {
        $this->connect();
        $this->schemaManager->renameTable($database, $oldTable, $newTable);
    }

    public function duplicateTable(string $database, string $sourceTable, string $targetTable, bool $withData = true, ?string $schema = null): void
    {
        $this->connect();
        $this->schemaManager->duplicateTable($database, $sourceTable, $targetTable, $withData);
    }

    public function addColumn(string $database, string $table, array $column, ?string $schema = null): void
    {
        $this->connect();
        $this->schemaManager->addColumn($database, $table, $column);
    }

    public function modifyColumn(string $database, string $table, string $oldName, array $column, ?string $schema = null): void
    {
        $this->connect();
        $this->schemaManager->modifyColumn($database, $table, $oldName, $column);
    }

    public function dropColumn(string $database, string $table, string $column, ?string $schema = null): void
    {
        $this->connect();
        $this->schemaManager->dropColumn($database, $table, $column);
    }

    public function addIndex(string $database, string $table, string $indexName, array $columns, string $type = 'INDEX', ?string $schema = null): void
    {
        $this->connect();
        $this->schemaManager->addIndex($database, $table, $indexName, $columns, $type);
    }

    public function dropIndex(string $database, string $table, string $indexName, ?string $schema = null): void
    {
        $this->connect();
        $this->schemaManager->dropIndex($database, $table, $indexName);
    }

    public function addForeignKey(string $database, string $table, array $fk, ?string $schema = null): void
    {
        $this->connect();
        $this->schemaManager->addForeignKey($database, $table, $fk);
    }

    public function dropForeignKey(string $database, string $table, string $constraintName, ?string $schema = null): void
    {
        $this->connect();
        $this->schemaManager->dropForeignKey($database, $table, $constraintName);
    }

    public function runMaintenance(string $database, string $table, string $operation, ?string $schema = null): array
    {
        $this->connect();
        return $this->schemaManager->runMaintenance($database, $table, $operation);
    }

    public function setTableComment(string $database, string $table, string $comment, ?string $schema = null): void
    {
        $this->connect();
        $this->schemaManager->setTableComment($database, $table, $comment);
    }

    public function getTableCreateSql(string $database, string $table, ?string $schema = null): string
    {
        $this->connect();
        $qualified = $this->schemaManager->qualifyTable($database, $table);
        $row = $this->pdo->query("SHOW CREATE TABLE {$qualified}")->fetch(\PDO::FETCH_ASSOC);
        return (string) ($row['Create Table'] ?? $row['Create View'] ?? '');
    }

    public function listUsers(): array
    {
        $this->connect();
        return (new UserAdmin($this->pdo))->listUsers();
    }

    public function createUser(array $spec): void
    {
        $this->connect();
        (new UserAdmin($this->pdo))->createUser($spec);
    }

    public function modifyUser(string $identifier, array $spec): void
    {
        $this->connect();
        (new UserAdmin($this->pdo))->modifyUser($identifier, $spec);
    }

    public function dropUser(string $identifier): void
    {
        $this->connect();
        (new UserAdmin($this->pdo))->dropUser($identifier);
    }

    public function getUserPrivileges(string $identifier, ?string $database = null): array
    {
        $this->connect();
        return (new UserAdmin($this->pdo))->getUserPrivileges($identifier);
    }

    public function grantPrivileges(string $identifier, array $privileges, string $scope = 'global', string $target = '*', ?string $table = null): void
    {
        $this->connect();
        (new UserAdmin($this->pdo))->grantPrivileges($identifier, $privileges, $scope, $target, $table);
    }

    public function revokePrivileges(string $identifier, array $privileges, string $scope = 'global', string $target = '*', ?string $table = null): void
    {
        $this->connect();
        (new UserAdmin($this->pdo))->revokePrivileges($identifier, $privileges, $scope, $target, $table);
    }

    public function manageRoleMembership(string $role, string $member, string $action = 'grant'): void
    {
        throw new \LogicException('PostgreSQL-style role membership is not supported in MariaDB.');
    }

    public function previewUserSql(string $action, array $spec): string
    {
        $this->connect();
        return (new UserAdmin($this->pdo))->previewUserSql($action, $spec);
    }

    public function getServerStatus(): array
    {
        $this->connect();
        return (new UserAdmin($this->pdo))->getServerStatus();
    }

    public function getServerVariables(string $filter = ''): array
    {
        $this->connect();
        return (new UserAdmin($this->pdo))->getServerVariables($filter);
    }

    public function getProcessList(): array
    {
        $this->connect();
        return (new UserAdmin($this->pdo))->getProcessList();
    }

    public function getCapabilities(): array
    {
        return [
            'schemas' => false,
            'events' => true,
            'rename_database' => false,
            'change_database_owner' => false,
            'routines' => true,
            'triggers' => true,
            'designer' => true,
        ];
    }

    public function searchDatabase(string $database, string $term, array $tables = [], string $mode = 'partial', bool $caseSensitive = false, ?string $schema = null): array
    {
        $this->connect();
        $allTables = array_column($this->listTables($database), 'name');
        $targetTables = empty($tables) ? $allTables : array_values(array_intersect($allTables, $tables));
        $pattern = $mode === 'exact' ? $term : '%' . $term . '%';
        $results = [];

        foreach ($targetTables as $tbl) {
            $cols = array_column($this->getTableStructure($database, $tbl), 'name');
            if (empty($cols)) {
                continue;
            }
            $conds = [];
            $params = [];
            foreach ($cols as $i => $col) {
                $key = ':q' . $i;
                $qCol = 'CAST(' . $this->quoteIdentifier($col) . ' AS CHAR)';
                $conds[] = $caseSensitive
                    ? ($mode === 'exact' ? "BINARY {$qCol} = {$key}" : "BINARY {$qCol} LIKE {$key}")
                    : ($mode === 'exact' ? "{$qCol} = {$key}" : "{$qCol} LIKE {$key}");
                $params[$key] = $pattern;
            }
            $qTable = $this->schemaManager->qualifyTable($database, $tbl);
            $sqlCount = "SELECT COUNT(*) FROM {$qTable} WHERE " . implode(' OR ', $conds);
            $stmt = $this->pdo->prepare($sqlCount);
            $stmt->execute($params);
            $count = (int) $stmt->fetchColumn();
            if ($count > 0) {
                $sampleStmt = $this->pdo->prepare("SELECT * FROM {$qTable} WHERE " . implode(' OR ', $conds) . ' LIMIT 5');
                $sampleStmt->execute($params);
                $results[] = [
                    'table' => $tbl,
                    'matches' => $count,
                    'sample' => $sampleStmt->fetchAll(\PDO::FETCH_ASSOC),
                ];
            }
        }
        return $results;
    }

    public function listDatabaseRoutines(string $database, ?string $schema = null): array
    {
        $this->connect();
        try {
            $stmt = $this->pdo->prepare(<<<'SQL'
                SELECT
                    ROUTINE_NAME AS name,
                    ROUTINE_TYPE AS type,
                    DTD_IDENTIFIER AS return_type,
                    ROUTINE_DEFINITION AS definition,
                    DEFINER AS definer
                FROM information_schema.ROUTINES
                WHERE ROUTINE_SCHEMA = :db
                ORDER BY ROUTINE_TYPE, ROUTINE_NAME
            SQL);
            $stmt->execute([':db' => $database]);
            return $stmt->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\PDOException) {
            // Fallback for XAMPP/upgraded MariaDB where mysql.proc needs mysql_upgrade (error 1558)
            try {
                $fallback = $this->pdo->prepare(
                    'SELECT name, type, returns AS return_type, body_utf8 AS definition, definer FROM mysql.proc WHERE db = :db ORDER BY type, name'
                );
                $fallback->execute([':db' => $database]);
                return $fallback->fetchAll(\PDO::FETCH_ASSOC);
            } catch (\Throwable) {
                return [];
            }
        }
    }

    public function dropRoutine(string $database, string $name, string $type = 'FUNCTION', ?string $schema = null): void
    {
        $this->connect();
        $kw = strtoupper($type) === 'PROCEDURE' ? 'PROCEDURE' : 'FUNCTION';
        $this->pdo->exec("DROP {$kw} " . $this->schemaManager->qualifyTable($database, $name));
    }

    public function listDatabaseEvents(string $database): array
    {
        $this->connect();
        try {
            $stmt = $this->pdo->prepare(<<<'SQL'
                SELECT
                    EVENT_NAME AS name,
                    EVENT_TYPE AS event_type,
                    EXECUTE_AT AS execute_at,
                    INTERVAL_VALUE AS interval_value,
                    INTERVAL_FIELD AS interval_field,
                    STATUS AS status,
                    EVENT_DEFINITION AS definition
                FROM information_schema.EVENTS
                WHERE EVENT_SCHEMA = :db
                ORDER BY EVENT_NAME
            SQL);
            $stmt->execute([':db' => $database]);
            return $stmt->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\PDOException) {
            return [];
        }
    }

    public function toggleEvent(string $database, string $name, bool $enable): void
    {
        $this->connect();
        $state = $enable ? 'ENABLE' : 'DISABLE';
        $this->pdo->exec('ALTER EVENT ' . $this->schemaManager->qualifyTable($database, $name) . ' ' . $state);
    }

    public function dropEvent(string $database, string $name): void
    {
        $this->connect();
        $this->pdo->exec('DROP EVENT ' . $this->schemaManager->qualifyTable($database, $name));
    }

    public function listDatabaseTriggers(string $database, ?string $schema = null): array
    {
        $this->connect();
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT
                TRIGGER_NAME AS name,
                EVENT_OBJECT_TABLE AS table_name,
                ACTION_TIMING AS timing,
                EVENT_MANIPULATION AS event,
                ACTION_STATEMENT AS statement
            FROM information_schema.TRIGGERS
            WHERE EVENT_OBJECT_SCHEMA = :db
            ORDER BY EVENT_OBJECT_TABLE, TRIGGER_NAME
        SQL);
        $stmt->execute([':db' => $database]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function dropTrigger(string $database, string $table, string $name, ?string $schema = null): void
    {
        $this->connect();
        $this->pdo->exec('DROP TRIGGER ' . $this->schemaManager->qualifyTable($database, $name));
    }

    public function getDatabaseRelationships(string $database, ?string $schema = null): array
    {
        $this->connect();
        $tables = $this->listTables($database);
        $nodes = [];
        $edges = [];
        foreach ($tables as $t) {
            $tName = (string) $t['name'];
            $cols = $this->getTableStructure($database, $tName);
            $fks = $this->getForeignKeys($database, $tName);
            $fkColSet = array_column($fks, 'column_name');
            $pkColSet = [];
            foreach ($cols as &$col) {
                $col['is_fk'] = in_array($col['name'], $fkColSet, true);
                if (!empty($col['is_primary'])) {
                    $pkColSet[] = $col['name'];
                }
            }
            unset($col);
            $nodes[] = ['name' => $tName, 'columns' => $cols];
            foreach ($fks as $fk) {
                $isOneToOne = in_array($fk['column_name'], $pkColSet, true) && count($pkColSet) === 1;
                $edges[] = [
                    'name' => $fk['name'],
                    'from_table' => $tName,
                    'from_column' => $fk['column_name'],
                    'to_schema' => $fk['referenced_schema'] ?? $database,
                    'to_table' => $fk['referenced_table'],
                    'to_column' => $fk['referenced_column'],
                    'on_update' => $fk['on_update'] ?? 'RESTRICT',
                    'on_delete' => $fk['on_delete'] ?? 'RESTRICT',
                    'cardinality' => $isOneToOne ? '1:1' : 'N:1',
                ];
            }
        }
        return ['tables' => $nodes, 'relations' => $edges];
    }

    public function getDatabasePrivileges(string $database): array
    {
        $this->connect();
        return (new UserAdmin($this->pdo))->getDatabasePrivileges($database);
    }

    public function getMonitoringOverview(): array
    {
        $this->connect();
        return (new MonitoringProvider($this->pdo))->getOverviewMetrics();
    }

    public function getConnectionsDetail(array $options = []): array
    {
        $this->connect();
        return (new MonitoringProvider($this->pdo))->getConnectionsDetail($options);
    }

    public function getQueryStats(): array
    {
        $this->connect();
        return (new MonitoringProvider($this->pdo))->getQueryStats();
    }

    public function getStorageAnalysis(array $options = []): array
    {
        $this->connect();
        return (new MonitoringProvider($this->pdo))->getStorageAnalysis($options);
    }

    public function getIndexDiagnostics(): array
    {
        $this->connect();
        return (new MonitoringProvider($this->pdo))->getIndexDiagnostics();
    }

    public function getLocksAndTransactions(): array
    {
        $this->connect();
        return (new MonitoringProvider($this->pdo))->getLocksAndTransactions();
    }
}
