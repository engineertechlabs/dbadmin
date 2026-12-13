<?php

declare(strict_types=1);

namespace App\Database\PostgreSQL;

/**
 * Handles PostgreSQL DDL operations (databases, schemas, tables, columns, indexes).
 */
final class SchemaManager
{
    public function __construct(private \PDO $pdo)
    {
    }

    public function quoteIdentifier(string $identifier): string
    {
        return '"' . str_replace('"', '""', $identifier) . '"';
    }

    public function qualifyTable(string $schema, string $table): string
    {
        return $this->quoteIdentifier($schema) . '.' . $this->quoteIdentifier($table);
    }

    public function createDatabase(string $name, array $options = []): void
    {
        $sql = 'CREATE DATABASE ' . $this->quoteIdentifier($name);
        if (!empty($options['encoding'])) {
            $sql .= ' ENCODING ' . $this->pdo->quote((string) $options['encoding']);
        }
        $this->pdo->exec($sql);
    }

    public function dropDatabase(string $name): void
    {
        $this->pdo->exec('DROP DATABASE ' . $this->quoteIdentifier($name));
    }

    public function renameDatabase(string $oldName, string $newName): void
    {
        $this->pdo->exec('ALTER DATABASE ' . $this->quoteIdentifier($oldName) . ' RENAME TO ' . $this->quoteIdentifier($newName));
    }

    public function changeDatabaseOwner(string $database, string $newOwner, bool $reassignObjects = false): void
    {
        if (trim($database) === '' || trim($newOwner) === '') {
            throw new \InvalidArgumentException('Database name and new owner role are required.');
        }

        $oldOwnerStmt = $this->pdo->prepare(
            'SELECT pg_catalog.pg_get_userbyid(datdba) FROM pg_catalog.pg_database WHERE datname = :db'
        );
        $oldOwnerStmt->execute([':db' => $database]);
        $oldOwner = (string) ($oldOwnerStmt->fetchColumn() ?: '');

        $qNewOwner = $this->quoteIdentifier($newOwner);
        $this->pdo->exec('ALTER DATABASE ' . $this->quoteIdentifier($database) . ' OWNER TO ' . $qNewOwner);

        if ($reassignObjects) {
            // Reassign non-system schemas
            $schRows = $this->pdo->query(
                "SELECT nspname, pg_catalog.pg_get_userbyid(nspowner) AS owner FROM pg_catalog.pg_namespace WHERE nspname NOT LIKE 'pg_%' AND nspname <> 'information_schema'"
            )->fetchAll(\PDO::FETCH_ASSOC);
            foreach ($schRows as $sch) {
                if ($oldOwner === '' || $sch['owner'] === $oldOwner) {
                    $this->pdo->exec('ALTER SCHEMA ' . $this->quoteIdentifier((string) $sch['nspname']) . ' OWNER TO ' . $qNewOwner);
                }
            }

            // Reassign tables, partitioned tables, views, materialized views, sequences
            $objSql = <<<'SQL'
                SELECT n.nspname AS schema_name, c.relname AS obj_name, c.relkind, pg_catalog.pg_get_userbyid(c.relowner) AS owner
                FROM pg_catalog.pg_class c
                JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace
                WHERE n.nspname NOT LIKE 'pg_%'
                  AND n.nspname <> 'information_schema'
                  AND c.relkind IN ('r', 'p', 'v', 'm', 'S')
                ORDER BY CASE c.relkind WHEN 'r' THEN 1 WHEN 'p' THEN 1 WHEN 'S' THEN 2 WHEN 'v' THEN 3 ELSE 4 END
            SQL;
            foreach ($this->pdo->query($objSql)->fetchAll(\PDO::FETCH_ASSOC) as $obj) {
                if ($oldOwner !== '' && $obj['owner'] !== $oldOwner) {
                    continue;
                }
                $qObj = $this->qualifyTable((string) $obj['schema_name'], (string) $obj['obj_name']);
                $stmtPrefix = match ($obj['relkind']) {
                    'v' => 'ALTER VIEW ',
                    'm' => 'ALTER MATERIALIZED VIEW ',
                    'S' => 'ALTER SEQUENCE ',
                    default => 'ALTER TABLE ',
                };
                $this->pdo->exec($stmtPrefix . $qObj . ' OWNER TO ' . $qNewOwner);
            }
        }
    }

    public function createSchema(string $schema): void
    {
        $this->pdo->exec('CREATE SCHEMA ' . $this->quoteIdentifier($schema));
    }

    public function dropSchema(string $schema, bool $cascade = false): void
    {
        $sql = 'DROP SCHEMA ' . $this->quoteIdentifier($schema) . ($cascade ? ' CASCADE' : ' RESTRICT');
        $this->pdo->exec($sql);
    }

    public function renameSchema(string $oldSchema, string $newSchema): void
    {
        $this->pdo->exec('ALTER SCHEMA ' . $this->quoteIdentifier($oldSchema) . ' RENAME TO ' . $this->quoteIdentifier($newSchema));
    }

    public function createTable(string $schema, string $table, array $columns): void
    {
        if (empty($columns)) {
            throw new \InvalidArgumentException('At least one column is required.');
        }

        $defs = [];
        $pkCols = [];
        foreach ($columns as $col) {
            $name = trim((string) ($col['name'] ?? ''));
            $type = trim((string) ($col['type'] ?? ''));
            if ($name === '' || $type === '') {
                throw new \InvalidArgumentException('Column name and data type are required.');
            }
            $def = $this->quoteIdentifier($name) . ' ' . $type;
            if (!empty($col['identity'])) {
                $def .= ' GENERATED BY DEFAULT AS IDENTITY';
            }
            if (empty($col['nullable'])) {
                $def .= ' NOT NULL';
            }
            if (isset($col['default']) && $col['default'] !== '' && empty($col['identity'])) {
                $def .= ' DEFAULT ' . $col['default'];
            }
            $defs[] = $def;
            if (!empty($col['primary'])) {
                $pkCols[] = $this->quoteIdentifier($name);
            }
        }
        if (!empty($pkCols)) {
            $defs[] = 'PRIMARY KEY (' . implode(', ', $pkCols) . ')';
        }

        $sql = 'CREATE TABLE ' . $this->qualifyTable($schema, $table) . " (\n    " . implode(",\n    ", $defs) . "\n)";
        $this->pdo->exec($sql);
    }

    public function dropTable(string $schema, string $table): void
    {
        $this->pdo->exec('DROP TABLE ' . $this->qualifyTable($schema, $table));
    }

    public function truncateTable(string $schema, string $table): void
    {
        $this->pdo->exec('TRUNCATE TABLE ' . $this->qualifyTable($schema, $table));
    }

    public function renameTable(string $schema, string $oldTable, string $newTable): void
    {
        $this->pdo->exec(
            'ALTER TABLE ' . $this->qualifyTable($schema, $oldTable) . ' RENAME TO ' . $this->quoteIdentifier($newTable)
        );
    }

    public function duplicateTable(string $schema, string $sourceTable, string $targetTable, bool $withData = true): void
    {
        $clause = $withData ? '' : ' WITH NO DATA';
        $this->pdo->exec(
            'CREATE TABLE ' . $this->qualifyTable($schema, $targetTable) .
            ' AS TABLE ' . $this->qualifyTable($schema, $sourceTable) . $clause
        );
    }

    public function addColumn(string $schema, string $table, array $column): void
    {
        $name = trim((string) ($column['name'] ?? ''));
        $type = trim((string) ($column['type'] ?? ''));
        if ($name === '' || $type === '') {
            throw new \InvalidArgumentException('Column name and data type are required.');
        }
        $def = $this->quoteIdentifier($name) . ' ' . $type;
        if (empty($column['nullable'])) {
            $def .= ' NOT NULL';
        }
        if (isset($column['default']) && $column['default'] !== '') {
            $def .= ' DEFAULT ' . $column['default'];
        }
        $this->pdo->exec('ALTER TABLE ' . $this->qualifyTable($schema, $table) . ' ADD COLUMN ' . $def);
    }

    public function dropColumn(string $schema, string $table, string $column): void
    {
        $this->pdo->exec(
            'ALTER TABLE ' . $this->qualifyTable($schema, $table) . ' DROP COLUMN ' . $this->quoteIdentifier($column)
        );
    }

    public function addIndex(string $schema, string $table, string $indexName, array $columns, string $type = 'INDEX'): void
    {
        if (empty($columns)) {
            throw new \InvalidArgumentException('At least one column is required for an index.');
        }
        $cols = implode(', ', array_map(fn (string $c): string => $this->quoteIdentifier($c), $columns));
        $upper = strtoupper($type);
        $unique = $upper === 'UNIQUE' ? 'UNIQUE ' : '';
        $using = in_array($upper, ['BTREE', 'HASH', 'GIN', 'GIST', 'BRIN'], true) ? ' USING ' . strtolower($upper) : '';
        $sql = 'CREATE ' . $unique . 'INDEX ' . $this->quoteIdentifier($indexName)
            . ' ON ' . $this->qualifyTable($schema, $table) . $using . ' (' . $cols . ')';
        $this->pdo->exec($sql);
    }

    public function dropIndex(string $schema, string $indexName): void
    {
        $this->pdo->exec('DROP INDEX ' . $this->qualifyTable($schema, $indexName));
    }

    public function modifyColumn(string $schema, string $table, string $oldName, array $column): void
    {
        $qualified = $this->qualifyTable($schema, $table);
        $newName = trim((string) ($column['name'] ?? $oldName));
        $type = trim((string) ($column['type'] ?? ''));

        if ($newName !== '' && $newName !== $oldName) {
            $this->pdo->exec(
                'ALTER TABLE ' . $qualified . ' RENAME COLUMN ' . $this->quoteIdentifier($oldName) . ' TO ' . $this->quoteIdentifier($newName)
            );
            $oldName = $newName;
        }
        $qCol = $this->quoteIdentifier($oldName);
        if ($type !== '') {
            $this->pdo->exec("ALTER TABLE {$qualified} ALTER COLUMN {$qCol} TYPE {$type}");
        }
        if (array_key_exists('nullable', $column)) {
            $nullCmd = !empty($column['nullable']) ? 'DROP NOT NULL' : 'SET NOT NULL';
            $this->pdo->exec("ALTER TABLE {$qualified} ALTER COLUMN {$qCol} {$nullCmd}");
        }
        if (array_key_exists('default', $column)) {
            $def = trim((string) $column['default']);
            if ($def === '') {
                $this->pdo->exec("ALTER TABLE {$qualified} ALTER COLUMN {$qCol} DROP DEFAULT");
            } else {
                $this->pdo->exec("ALTER TABLE {$qualified} ALTER COLUMN {$qCol} SET DEFAULT {$def}");
            }
        }
    }

    public function addForeignKey(string $schema, string $table, array $fk): void
    {
        $name = trim((string) ($fk['name'] ?? ''));
        $col = trim((string) ($fk['column'] ?? ''));
        $refSchema = trim((string) ($fk['ref_schema'] ?? $schema)) ?: $schema;
        $refTable = trim((string) ($fk['ref_table'] ?? ''));
        $refCol = trim((string) ($fk['ref_column'] ?? ''));
        $allowedActions = ['CASCADE', 'RESTRICT', 'SET NULL', 'SET DEFAULT', 'NO ACTION'];
        $onUpdate = in_array(strtoupper((string) ($fk['on_update'] ?? 'NO ACTION')), $allowedActions, true)
            ? strtoupper((string) $fk['on_update']) : 'NO ACTION';
        $onDelete = in_array(strtoupper((string) ($fk['on_delete'] ?? 'NO ACTION')), $allowedActions, true)
            ? strtoupper((string) $fk['on_delete']) : 'NO ACTION';

        if ($col === '' || $refTable === '' || $refCol === '') {
            throw new \InvalidArgumentException('Source column, referenced table, and referenced column are required.');
        }

        $constraintSql = $name !== '' ? 'CONSTRAINT ' . $this->quoteIdentifier($name) . ' ' : '';
        $sql = sprintf(
            'ALTER TABLE %s ADD %sFOREIGN KEY (%s) REFERENCES %s (%s) ON UPDATE %s ON DELETE %s',
            $this->qualifyTable($schema, $table),
            $constraintSql,
            $this->quoteIdentifier($col),
            $this->qualifyTable($refSchema, $refTable),
            $this->quoteIdentifier($refCol),
            $onUpdate,
            $onDelete
        );
        $this->pdo->exec($sql);
    }

    public function dropForeignKey(string $schema, string $table, string $constraintName): void
    {
        $this->pdo->exec(
            'ALTER TABLE ' . $this->qualifyTable($schema, $table) . ' DROP CONSTRAINT ' . $this->quoteIdentifier($constraintName)
        );
    }

    public function setTableComment(string $schema, string $table, string $comment): void
    {
        $this->pdo->exec(
            'COMMENT ON TABLE ' . $this->qualifyTable($schema, $table) . ' IS ' . $this->pdo->quote($comment)
        );
    }

    public function runMaintenance(string $schema, string $table, string $operation): array
    {
        $qualified = $this->qualifyTable($schema, $table);
        $op = strtoupper(trim($operation));
        return match ($op) {
            'ANALYZE' => $this->execMaintenance("ANALYZE {$qualified}", 'ANALYZE completed'),
            'VACUUM' => $this->execMaintenance("VACUUM {$qualified}", 'VACUUM completed'),
            'REINDEX' => $this->execMaintenance("REINDEX TABLE {$qualified}", 'REINDEX completed'),
            default => throw new \InvalidArgumentException("Unsupported PostgreSQL maintenance operation: {$operation}"),
        };
    }

    private function execMaintenance(string $sql, string $msg): array
    {
        $this->pdo->exec($sql);
        return [['Operation' => $sql, 'Status' => $msg]];
    }
}
