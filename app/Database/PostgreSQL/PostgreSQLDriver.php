<?php

declare(strict_types=1);

namespace App\Database\PostgreSQL;

use App\Database\DatabaseConnection;
use App\Database\DatabaseDriverInterface;

/**
 * PostgreSQL driver implemented over PDO_PGSQL.
 */
final class PostgreSQLDriver implements DatabaseDriverInterface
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
        $db = $this->connection->database !== '' ? $this->connection->database : 'postgres';
        $dsn = sprintf(
            'pgsql:host=%s;port=%d;dbname=%s',
            $this->connection->host,
            $this->connection->port,
            $db
        );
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
        return 'pgsql';
    }

    public function getServerVersion(): string
    {
        $this->connect();
        return (string) $this->pdo->query('SHOW server_version')->fetchColumn();
    }

    public function supportsSchemas(): bool
    {
        return true;
    }

    public function quoteIdentifier(string $identifier): string
    {
        return '"' . str_replace('"', '""', $identifier) . '"';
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
        $this->connect();
        return $this->metadata->listSchemas();
    }

    public function listTables(string $database, ?string $schema = null): array
    {
        $this->connect();
        return $this->metadata->listTables($schema ?: 'public');
    }

    public function listViews(string $database, ?string $schema = null): array
    {
        $this->connect();
        return $this->metadata->listViews($schema ?: 'public');
    }

    public function listMaterializedViews(string $database, ?string $schema = null): array
    {
        $this->connect();
        return $this->metadata->listMaterializedViews($schema ?: 'public');
    }

    public function listFunctions(string $database, ?string $schema = null): array
    {
        $this->connect();
        return $this->metadata->listFunctions($schema ?: 'public');
    }

    public function listSequences(string $database, ?string $schema = null): array
    {
        $this->connect();
        return $this->metadata->listSequences($schema ?: 'public');
    }

    public function getTableStructure(string $database, string $table, ?string $schema = null): array
    {
        $this->connect();
        return $this->metadata->getTableStructure($table, $schema ?: 'public');
    }

    public function getTableIndexes(string $database, string $table, ?string $schema = null): array
    {
        $this->connect();
        return $this->metadata->getTableIndexes($table, $schema ?: 'public');
    }

    public function getTableConstraints(string $database, string $table, ?string $schema = null): array
    {
        $this->connect();
        return $this->metadata->getTableConstraints($table, $schema ?: 'public');
    }

    public function getForeignKeys(string $database, string $table, ?string $schema = null): array
    {
        $this->connect();
        return $this->metadata->getForeignKeys($table, $schema ?: 'public');
    }

    public function listTriggers(string $database, string $table, ?string $schema = null): array
    {
        $this->connect();
        return $this->metadata->listTriggers($table, $schema ?: 'public');
    }

    public function getTableData(string $database, string $table, array $options = [], ?string $schema = null): array
    {
        $this->connect();
        $start = microtime(true);
        $schema = $schema ?: 'public';
        $qualified = $this->schemaManager->qualifyTable($schema, $table);

        $limit = max(1, min(500, (int) ($options['limit'] ?? 25)));
        $offset = max(0, (int) ($options['offset'] ?? 0));
        $validCols = array_column($this->getTableStructure($database, $table, $schema), 'name');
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
                } elseif (in_array($op, ['=', '!=', '<', '<=', '>', '>=', 'LIKE', 'ILIKE'], true)) {
                    if ($op === 'LIKE' || $op === 'ILIKE') {
                        $clauses[] = "CAST({$qCol} AS TEXT) {$op} {$paramKey}";
                    } else {
                        $clauses[] = "{$qCol} {$op} {$paramKey}";
                    }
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
        $structure = $this->getTableStructure($database, $table, $schema ?: 'public');
        return array_values(array_map(
            static fn (array $c): string => (string) $c['name'],
            array_filter($structure, static fn (array $c): bool => !empty($c['is_primary']))
        ));
    }

    public function getRecordByPrimaryKey(string $database, string $table, array $primaryKey, ?string $schema = null): ?array
    {
        $this->connect();
        $pkCols = $this->getPrimaryKeyColumns($database, $table, $schema);
        if (empty($pkCols) || count($primaryKey) !== count($pkCols)) {
            return null;
        }
        $qualified = $this->schemaManager->qualifyTable($schema ?: 'public', $table);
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
        $schemaName = $schema ?: 'public';
        $qualified = $this->schemaManager->qualifyTable($schemaName, $table);
        $structure = $this->getTableStructure($database, $table, $schemaName);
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
            $this->pdo->exec("INSERT INTO {$qualified} DEFAULT VALUES");
            return 0;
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
        return $stmt->rowCount();
    }

    public function updateRecord(string $database, string $table, array $primaryKey, array $data, ?string $schema = null): int
    {
        $this->connect();
        $schemaName = $schema ?: 'public';
        $pkCols = $this->getPrimaryKeyColumns($database, $table, $schemaName);
        if (empty($pkCols) || count($primaryKey) !== count($pkCols)) {
            throw new \InvalidArgumentException('Valid primary key is required for update.');
        }
        foreach ($pkCols as $col) {
            if (!array_key_exists($col, $primaryKey)) {
                throw new \InvalidArgumentException("Missing primary key column: {$col}");
            }
        }

        $structure = $this->getTableStructure($database, $table, $schemaName);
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

        $qualified = $this->schemaManager->qualifyTable($schemaName, $table);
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
        $sql = sprintf('UPDATE %s SET %s WHERE %s', $qualified, implode(', ', $sets), implode(' AND ', $wheres));
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    public function deleteRecord(string $database, string $table, array $primaryKey, ?string $schema = null): int
    {
        $this->connect();
        $schemaName = $schema ?: 'public';
        $pkCols = $this->getPrimaryKeyColumns($database, $table, $schemaName);
        if (empty($pkCols) || count($primaryKey) !== count($pkCols)) {
            throw new \InvalidArgumentException('Valid primary key is required for safe deletion.');
        }
        foreach ($pkCols as $col) {
            if (!array_key_exists($col, $primaryKey)) {
                throw new \InvalidArgumentException("Missing primary key column: {$col}");
            }
        }

        $qualified = $this->schemaManager->qualifyTable($schemaName, $table);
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
        $sql = sprintf('DELETE FROM %s WHERE %s', $qualified, implode(' AND ', $wheres));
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
        $this->connect();
        $this->schemaManager->renameDatabase($oldName, $newName);
    }

    public function changeDatabaseOwner(string $database, string $newOwner, bool $reassignObjects = false): void
    {
        $this->connect();
        $this->schemaManager->changeDatabaseOwner($database, $newOwner, $reassignObjects);
    }

    public function createSchema(string $database, string $schema): void
    {
        $this->connect();
        $this->schemaManager->createSchema($schema);
    }

    public function dropSchema(string $database, string $schema, bool $cascade = false): void
    {
        $this->connect();
        $this->schemaManager->dropSchema($schema, $cascade);
    }

    public function renameSchema(string $database, string $oldSchema, string $newSchema): void
    {
        $this->connect();
        $this->schemaManager->renameSchema($oldSchema, $newSchema);
    }

    public function createTable(string $database, string $table, array $columns, array $options = [], ?string $schema = null): void
    {
        $this->connect();
        $this->schemaManager->createTable($schema ?: 'public', $table, $columns);
    }

    public function dropTable(string $database, string $table, ?string $schema = null): void
    {
        $this->connect();
        $this->schemaManager->dropTable($schema ?: 'public', $table);
    }

    public function truncateTable(string $database, string $table, ?string $schema = null): void
    {
        $this->connect();
        $this->schemaManager->truncateTable($schema ?: 'public', $table);
    }

    public function renameTable(string $database, string $oldTable, string $newTable, ?string $schema = null): void
    {
        $this->connect();
        $this->schemaManager->renameTable($schema ?: 'public', $oldTable, $newTable);
    }

    public function duplicateTable(string $database, string $sourceTable, string $targetTable, bool $withData = true, ?string $schema = null): void
    {
        $this->connect();
        $this->schemaManager->duplicateTable($schema ?: 'public', $sourceTable, $targetTable, $withData);
    }

    public function addColumn(string $database, string $table, array $column, ?string $schema = null): void
    {
        $this->connect();
        $this->schemaManager->addColumn($schema ?: 'public', $table, $column);
    }

    public function modifyColumn(string $database, string $table, string $oldName, array $column, ?string $schema = null): void
    {
        $this->connect();
        $this->schemaManager->modifyColumn($schema ?: 'public', $table, $oldName, $column);
    }

    public function dropColumn(string $database, string $table, string $column, ?string $schema = null): void
    {
        $this->connect();
        $this->schemaManager->dropColumn($schema ?: 'public', $table, $column);
    }

    public function addIndex(string $database, string $table, string $indexName, array $columns, string $type = 'INDEX', ?string $schema = null): void
    {
        $this->connect();
        $this->schemaManager->addIndex($schema ?: 'public', $table, $indexName, $columns, $type);
    }

    public function dropIndex(string $database, string $table, string $indexName, ?string $schema = null): void
    {
        $this->connect();
        $this->schemaManager->dropIndex($schema ?: 'public', $indexName);
    }

    public function addForeignKey(string $database, string $table, array $fk, ?string $schema = null): void
    {
        $this->connect();
        $this->schemaManager->addForeignKey($schema ?: 'public', $table, $fk);
    }

    public function dropForeignKey(string $database, string $table, string $constraintName, ?string $schema = null): void
    {
        $this->connect();
        $this->schemaManager->dropForeignKey($schema ?: 'public', $table, $constraintName);
    }

    public function runMaintenance(string $database, string $table, string $operation, ?string $schema = null): array
    {
        $this->connect();
        return $this->schemaManager->runMaintenance($schema ?: 'public', $table, $operation);
    }

    public function setTableComment(string $database, string $table, string $comment, ?string $schema = null): void
    {
        $this->connect();
        $this->schemaManager->setTableComment($schema ?: 'public', $table, $comment);
    }

    public function getTableCreateSql(string $database, string $table, ?string $schema = null): string
    {
        $schema = $schema ?: 'public';
        $cols = $this->getTableStructure($database, $table, $schema);
        $constraints = $this->getTableConstraints($database, $table, $schema);
        $lines = [];
        foreach ($cols as $col) {
            $line = '    ' . $this->quoteIdentifier($col['name']) . ' ' . $col['full_type'];
            if (!$col['is_nullable']) {
                $line .= ' NOT NULL';
            }
            if ($col['column_default'] !== null && $col['column_default'] !== '') {
                $line .= ' DEFAULT ' . $col['column_default'];
            }
            $lines[] = $line;
        }
        foreach ($constraints as $con) {
            $lines[] = '    CONSTRAINT ' . $this->quoteIdentifier($con['name']) . ' ' . $con['definition'];
        }
        return 'CREATE TABLE ' . $this->schemaManager->qualifyTable($schema, $table) . " (\n" . implode(",\n", $lines) . "\n);";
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
        return (new UserAdmin($this->pdo))->getUserPrivileges($identifier, $database);
    }

    public function grantPrivileges(string $identifier, array $privileges, string $scope = 'global', string $target = '*', ?string $table = null): void
    {
        $this->connect();
        (new UserAdmin($this->pdo))->grantPrivileges($identifier, $privileges, $scope === 'global' ? 'database' : $scope, $target === '*' ? 'postgres' : $target, $table);
    }

    public function revokePrivileges(string $identifier, array $privileges, string $scope = 'global', string $target = '*', ?string $table = null): void
    {
        $this->connect();
        (new UserAdmin($this->pdo))->revokePrivileges($identifier, $privileges, $scope === 'global' ? 'database' : $scope, $target === '*' ? 'postgres' : $target, $table);
    }

    public function manageRoleMembership(string $role, string $member, string $action = 'grant'): void
    {
        $this->connect();
        (new UserAdmin($this->pdo))->manageRoleMembership($role, $member, $action);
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
            'schemas' => true,
            'events' => false,
            'rename_database' => true,
            'change_database_owner' => true,
            'routines' => true,
            'triggers' => true,
            'designer' => true,
        ];
    }

    public function searchDatabase(string $database, string $term, array $tables = [], string $mode = 'partial', bool $caseSensitive = false, ?string $schema = null): array
    {
        $this->connect();
        $schemaName = $schema ?: 'public';
        $allTables = array_column($this->listTables($database, $schemaName), 'name');
        $targetTables = empty($tables) ? $allTables : array_values(array_intersect($allTables, $tables));
        $pattern = $mode === 'exact' ? $term : '%' . $term . '%';
        $results = [];

        foreach ($targetTables as $tbl) {
            $cols = array_column($this->getTableStructure($database, $tbl, $schemaName), 'name');
            if (empty($cols)) {
                continue;
            }
            $conds = [];
            $params = [];
            foreach ($cols as $i => $col) {
                $key = ':q' . $i;
                $qCol = 'CAST(' . $this->quoteIdentifier($col) . ' AS TEXT)';
                if ($mode === 'exact') {
                    $conds[] = $caseSensitive ? "{$qCol} = {$key}" : "LOWER({$qCol}) = LOWER({$key})";
                } else {
                    $conds[] = $caseSensitive ? "{$qCol} LIKE {$key}" : "{$qCol} ILIKE {$key}";
                }
                $params[$key] = $pattern;
            }
            $qTable = $this->schemaManager->qualifyTable($schemaName, $tbl);
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM {$qTable} WHERE " . implode(' OR ', $conds));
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
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT
                p.proname AS name,
                CASE p.prokind WHEN 'p' THEN 'PROCEDURE' ELSE 'FUNCTION' END AS type,
                pg_catalog.format_type(p.prorettype, null) AS return_type,
                pg_catalog.pg_get_function_identity_arguments(p.oid) AS arguments,
                pg_catalog.pg_get_functiondef(p.oid) AS definition,
                pg_catalog.pg_get_userbyid(p.proowner) AS definer
            FROM pg_catalog.pg_proc p
            JOIN pg_catalog.pg_namespace n ON n.oid = p.pronamespace
            WHERE n.nspname = :schema
              AND p.prokind IN ('f', 'p')
            ORDER BY p.proname
        SQL);
        $stmt->execute([':schema' => $schema ?: 'public']);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function dropRoutine(string $database, string $name, string $type = 'FUNCTION', ?string $schema = null): void
    {
        $this->connect();
        $kw = strtoupper($type) === 'PROCEDURE' ? 'PROCEDURE' : 'FUNCTION';
        $this->pdo->exec("DROP {$kw} " . $this->schemaManager->qualifyTable($schema ?: 'public', $name));
    }

    public function listDatabaseEvents(string $database): array
    {
        return [];
    }

    public function toggleEvent(string $database, string $name, bool $enable): void
    {
        throw new \LogicException('PostgreSQL does not have a native MariaDB-style Event Scheduler.');
    }

    public function dropEvent(string $database, string $name): void
    {
        throw new \LogicException('PostgreSQL does not have a native MariaDB-style Event Scheduler.');
    }

    public function listDatabaseTriggers(string $database, ?string $schema = null): array
    {
        $this->connect();
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT
                trigger_name AS name,
                event_object_table AS table_name,
                action_timing AS timing,
                event_manipulation AS event,
                action_statement AS statement
            FROM information_schema.triggers
            WHERE event_object_schema = :schema
            ORDER BY event_object_table, trigger_name
        SQL);
        $stmt->execute([':schema' => $schema ?: 'public']);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function dropTrigger(string $database, string $table, string $name, ?string $schema = null): void
    {
        $this->connect();
        $this->pdo->exec(
            'DROP TRIGGER ' . $this->quoteIdentifier($name) . ' ON ' . $this->schemaManager->qualifyTable($schema ?: 'public', $table)
        );
    }

    public function getDatabaseRelationships(string $database, ?string $schema = null): array
    {
        $this->connect();
        $schemaName = $schema ?: 'public';
        $tables = $this->listTables($database, $schemaName);
        $nodes = [];
        $edges = [];
        foreach ($tables as $t) {
            $tName = (string) $t['name'];
            $cols = $this->getTableStructure($database, $tName, $schemaName);
            $fks = $this->getForeignKeys($database, $tName, $schemaName);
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
                    'to_schema' => $fk['referenced_schema'] ?? $schemaName,
                    'to_table' => $fk['referenced_table'],
                    'to_column' => $fk['referenced_column'],
                    'on_update' => $fk['on_update'] ?? 'NO ACTION',
                    'on_delete' => $fk['on_delete'] ?? 'NO ACTION',
                    'cardinality' => $isOneToOne ? '1:1' : 'N:1',
                ];
            }
        }
        return ['tables' => $nodes, 'relations' => $edges];
    }

    public function getDatabasePrivileges(string $database): array
    {
        $this->connect();
        try {
            $stmt = $this->pdo->prepare(<<<'SQL'
                SELECT
                    r.rolname AS grantee,
                    r.rolsuper AS is_superuser,
                    (d.datdba = r.oid) AS is_owner,
                    pg_catalog.has_database_privilege(r.rolname, :db, 'CONNECT') AS can_connect,
                    pg_catalog.has_database_privilege(r.rolname, :db, 'CREATE') AS can_create,
                    pg_catalog.has_database_privilege(r.rolname, :db, 'TEMP') AS can_temp,
                    EXISTS (
                        SELECT 1 FROM pg_catalog.aclexplode(d.datacl) a
                        WHERE a.grantee = r.oid
                    ) AS has_direct_acl,
                    EXISTS (
                        SELECT 1 FROM pg_catalog.aclexplode(d.datacl) a
                        WHERE a.grantee = r.oid AND a.is_grantable
                    ) AS has_grant_option,
                    COALESCE((
                        SELECT string_agg(p.rolname, ',' ORDER BY p.rolname)
                        FROM pg_catalog.pg_auth_members m
                        JOIN pg_catalog.pg_roles p ON p.oid = m.roleid
                        WHERE m.member = r.oid
                    ), '') AS member_of
                FROM pg_catalog.pg_roles r
                JOIN pg_catalog.pg_database d ON d.datname = :db
                WHERE r.rolname NOT LIKE 'pg_%'
                ORDER BY r.rolname
            SQL);
            $stmt->execute([':db' => $database]);
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

            $schemaAclRoles = [];
            foreach ($this->pdo->query(<<<'SQL'
                SELECT DISTINCT r.rolname
                FROM pg_catalog.pg_namespace n
                CROSS JOIN LATERAL pg_catalog.aclexplode(n.nspacl) a
                JOIN pg_catalog.pg_roles r ON r.oid = a.grantee
                WHERE n.nspname NOT LIKE 'pg_%' AND n.nspname <> 'information_schema'
            SQL)->fetchAll(\PDO::FETCH_COLUMN) as $rol) {
                $schemaAclRoles[(string) $rol] = true;
            }

            $tableAclRoles = [];
            foreach ($this->pdo->query(<<<'SQL'
                SELECT DISTINCT r.rolname
                FROM pg_catalog.pg_class c
                JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace
                CROSS JOIN LATERAL pg_catalog.aclexplode(c.relacl) a
                JOIN pg_catalog.pg_roles r ON r.oid = a.grantee
                WHERE n.nspname NOT LIKE 'pg_%' AND n.nspname <> 'information_schema'
            SQL)->fetchAll(\PDO::FETCH_COLUMN) as $rol) {
                $tableAclRoles[(string) $rol] = true;
            }
        } catch (\Throwable $e) {
            throw new \RuntimeException('Insufficient privileges to inspect PostgreSQL database privileges: ' . $e->getMessage(), 0, $e);
        }

        $out = [];
        foreach ($rows as $row) {
            $name = (string) ($row['grantee'] ?? '');
            $isSuper = (bool) ($row['is_superuser'] ?? false);
            $isOwner = (bool) ($row['is_owner'] ?? false);
            $canConnect = (bool) ($row['can_connect'] ?? false);
            $canCreate = (bool) ($row['can_create'] ?? false);
            $canTemp = (bool) ($row['can_temp'] ?? false);
            $hasDirect = (bool) ($row['has_direct_acl'] ?? false);
            $hasGrant = $isSuper || $isOwner || (bool) ($row['has_grant_option'] ?? false);
            $hasSchemaAcl = isset($schemaAclRoles[$name]);
            $hasTableAcl = isset($tableAclRoles[$name]);
            $memberOf = array_values(array_filter(explode(',', (string) ($row['member_of'] ?? ''))));

            if (!$isSuper && !$isOwner && !$canConnect && !$canCreate && !$canTemp && !$hasDirect && !$hasSchemaAcl && !$hasTableAcl) {
                continue;
            }

            $row['is_superuser'] = $isSuper;
            $row['is_owner'] = $isOwner;
            $row['can_connect'] = $canConnect;
            $row['can_create'] = $canCreate;
            $row['can_temp'] = $canTemp;
            $row['has_direct_acl'] = $hasDirect;
            $row['has_grant_option'] = $hasGrant;
            $row['has_schema_acl'] = $hasSchemaAcl;
            $row['has_table_acl'] = $hasTableAcl;
            $row['member_of'] = $memberOf;
            $out[] = $row;
        }
        return $out;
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
