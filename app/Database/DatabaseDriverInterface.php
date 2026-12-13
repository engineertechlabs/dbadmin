<?php

declare(strict_types=1);

namespace App\Database;

/**
 * Common contract for PostgreSQL and MariaDB/MySQL database drivers.
 */
interface DatabaseDriverInterface
{
    public function connect(): void;

    public function disconnect(): void;

    public function testConnection(): array;

    public function getDriverName(): string;

    public function getServerVersion(): string;

    public function supportsSchemas(): bool;

    public function quoteIdentifier(string $identifier): string;

    public function listDatabases(): array;

    public function getDatabaseInfo(string $database): array;

    public function listSchemas(?string $database = null): array;

    public function listTables(string $database, ?string $schema = null): array;

    public function listViews(string $database, ?string $schema = null): array;

    public function listMaterializedViews(string $database, ?string $schema = null): array;

    public function listFunctions(string $database, ?string $schema = null): array;

    public function listSequences(string $database, ?string $schema = null): array;

    public function getTableStructure(string $database, string $table, ?string $schema = null): array;

    public function getTableIndexes(string $database, string $table, ?string $schema = null): array;

    public function getTableConstraints(string $database, string $table, ?string $schema = null): array;

    public function getForeignKeys(string $database, string $table, ?string $schema = null): array;

    public function listTriggers(string $database, string $table, ?string $schema = null): array;

    public function getTableData(string $database, string $table, array $options = [], ?string $schema = null): array;

    /** @return string[] */
    public function getPrimaryKeyColumns(string $database, string $table, ?string $schema = null): array;

    public function getRecordByPrimaryKey(string $database, string $table, array $primaryKey, ?string $schema = null): ?array;

    public function insertRecord(string $database, string $table, array $data, ?string $schema = null): int|string;

    public function updateRecord(string $database, string $table, array $primaryKey, array $data, ?string $schema = null): int;

    public function deleteRecord(string $database, string $table, array $primaryKey, ?string $schema = null): int;

    public function executeQuery(string $sql, array $params = []): array;

    public function getQueryResults(): array;

    public function createDatabase(string $name, array $options = []): void;

    public function dropDatabase(string $name): void;

    public function renameDatabase(string $oldName, string $newName): void;

    public function changeDatabaseOwner(string $database, string $newOwner, bool $reassignObjects = false): void;

    public function createSchema(string $database, string $schema): void;

    public function dropSchema(string $database, string $schema, bool $cascade = false): void;

    public function renameSchema(string $database, string $oldSchema, string $newSchema): void;

    public function createTable(string $database, string $table, array $columns, array $options = [], ?string $schema = null): void;

    public function dropTable(string $database, string $table, ?string $schema = null): void;

    public function truncateTable(string $database, string $table, ?string $schema = null): void;

    public function renameTable(string $database, string $oldTable, string $newTable, ?string $schema = null): void;

    public function duplicateTable(string $database, string $sourceTable, string $targetTable, bool $withData = true, ?string $schema = null): void;

    public function addColumn(string $database, string $table, array $column, ?string $schema = null): void;

    public function modifyColumn(string $database, string $table, string $oldName, array $column, ?string $schema = null): void;

    public function dropColumn(string $database, string $table, string $column, ?string $schema = null): void;

    public function addIndex(string $database, string $table, string $indexName, array $columns, string $type = 'INDEX', ?string $schema = null): void;

    public function dropIndex(string $database, string $table, string $indexName, ?string $schema = null): void;

    public function addForeignKey(string $database, string $table, array $fk, ?string $schema = null): void;

    public function dropForeignKey(string $database, string $table, string $constraintName, ?string $schema = null): void;

    public function runMaintenance(string $database, string $table, string $operation, ?string $schema = null): array;

    public function setTableComment(string $database, string $table, string $comment, ?string $schema = null): void;

    public function getTableCreateSql(string $database, string $table, ?string $schema = null): string;

    public function listUsers(): array;

    public function createUser(array $spec): void;

    public function modifyUser(string $identifier, array $spec): void;

    public function dropUser(string $identifier): void;

    public function getUserPrivileges(string $identifier, ?string $database = null): array;

    public function grantPrivileges(string $identifier, array $privileges, string $scope = 'global', string $target = '*', ?string $table = null): void;

    public function revokePrivileges(string $identifier, array $privileges, string $scope = 'global', string $target = '*', ?string $table = null): void;

    public function manageRoleMembership(string $role, string $member, string $action = 'grant'): void;

    public function previewUserSql(string $action, array $spec): string;

    public function getServerStatus(): array;

    public function getServerVariables(string $filter = ''): array;

    public function getProcessList(): array;

    public function getCapabilities(): array;

    public function searchDatabase(string $database, string $term, array $tables = [], string $mode = 'partial', bool $caseSensitive = false, ?string $schema = null): array;

    public function listDatabaseRoutines(string $database, ?string $schema = null): array;

    public function dropRoutine(string $database, string $name, string $type = 'FUNCTION', ?string $schema = null): void;

    public function listDatabaseEvents(string $database): array;

    public function toggleEvent(string $database, string $name, bool $enable): void;

    public function dropEvent(string $database, string $name): void;

    public function listDatabaseTriggers(string $database, ?string $schema = null): array;

    public function dropTrigger(string $database, string $table, string $name, ?string $schema = null): void;

    public function getDatabaseRelationships(string $database, ?string $schema = null): array;

    public function getDatabasePrivileges(string $database): array;

    public function getMonitoringOverview(): array;

    public function getConnectionsDetail(array $options = []): array;

    public function getQueryStats(): array;

    public function getStorageAnalysis(array $options = []): array;

    public function getIndexDiagnostics(): array;

    public function getLocksAndTransactions(): array;

    public function getPdo(): \PDO;
}
