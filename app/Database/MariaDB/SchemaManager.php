<?php

declare(strict_types=1);

namespace App\Database\MariaDB;

/**
 * Handles MariaDB/MySQL DDL operations (databases, tables, columns, indexes).
 */
final class SchemaManager
{
    public function __construct(private \PDO $pdo)
    {
    }

    public function quoteIdentifier(string $identifier): string
    {
        return '`' . str_replace('`', '``', $identifier) . '`';
    }

    public function qualifyTable(string $database, string $table): string
    {
        return $this->quoteIdentifier($database) . '.' . $this->quoteIdentifier($table);
    }

    public function createDatabase(string $name, array $options = []): void
    {
        $sql = 'CREATE DATABASE ' . $this->quoteIdentifier($name);
        if (!empty($options['encoding'])) {
            $charset = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $options['encoding']);
            if ($charset !== '') {
                $sql .= ' CHARACTER SET ' . $charset;
            }
        }
        if (!empty($options['collation'])) {
            $collation = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $options['collation']);
            if ($collation !== '') {
                $sql .= ' COLLATE ' . $collation;
            }
        }
        $this->pdo->exec($sql);
    }

    public function dropDatabase(string $name): void
    {
        $this->pdo->exec('DROP DATABASE ' . $this->quoteIdentifier($name));
    }

    public function createTable(string $database, string $table, array $columns, array $options = []): void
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
            $def .= empty($col['nullable']) ? ' NOT NULL' : ' NULL';
            if (!empty($col['identity'])) {
                $def .= ' AUTO_INCREMENT';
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

        $engine = preg_replace('/[^a-zA-Z0-9_]/', '', (string) ($options['engine'] ?? 'InnoDB')) ?: 'InnoDB';
        $sql = 'CREATE TABLE ' . $this->qualifyTable($database, $table)
            . " (\n    " . implode(",\n    ", $defs) . "\n) ENGINE={$engine} DEFAULT CHARSET=utf8mb4";
        $this->pdo->exec($sql);
    }

    public function dropTable(string $database, string $table): void
    {
        $this->pdo->exec('DROP TABLE ' . $this->qualifyTable($database, $table));
    }

    public function truncateTable(string $database, string $table): void
    {
        $this->pdo->exec('TRUNCATE TABLE ' . $this->qualifyTable($database, $table));
    }

    public function renameTable(string $database, string $oldTable, string $newTable): void
    {
        $this->pdo->exec(
            'RENAME TABLE ' . $this->qualifyTable($database, $oldTable) . ' TO ' . $this->qualifyTable($database, $newTable)
        );
    }

    public function duplicateTable(string $database, string $sourceTable, string $targetTable, bool $withData = true): void
    {
        $src = $this->qualifyTable($database, $sourceTable);
        $dst = $this->qualifyTable($database, $targetTable);
        $this->pdo->exec("CREATE TABLE {$dst} LIKE {$src}");
        if ($withData) {
            $this->pdo->exec("INSERT INTO {$dst} SELECT * FROM {$src}");
        }
    }

    public function addColumn(string $database, string $table, array $column): void
    {
        $name = trim((string) ($column['name'] ?? ''));
        $type = trim((string) ($column['type'] ?? ''));
        if ($name === '' || $type === '') {
            throw new \InvalidArgumentException('Column name and data type are required.');
        }
        $def = $this->quoteIdentifier($name) . ' ' . $type;
        $def .= empty($column['nullable']) ? ' NOT NULL' : ' NULL';
        if (isset($column['default']) && $column['default'] !== '') {
            $def .= ' DEFAULT ' . $column['default'];
        }
        $this->pdo->exec('ALTER TABLE ' . $this->qualifyTable($database, $table) . ' ADD COLUMN ' . $def);
    }

    public function dropColumn(string $database, string $table, string $column): void
    {
        $this->pdo->exec(
            'ALTER TABLE ' . $this->qualifyTable($database, $table) . ' DROP COLUMN ' . $this->quoteIdentifier($column)
        );
    }

    public function addIndex(string $database, string $table, string $indexName, array $columns, string $type = 'INDEX'): void
    {
        if (empty($columns)) {
            throw new \InvalidArgumentException('At least one column is required for an index.');
        }
        $cols = implode(', ', array_map(fn (string $c): string => $this->quoteIdentifier($c), $columns));
        $kw = match (strtoupper($type)) {
            'UNIQUE' => 'UNIQUE INDEX',
            'FULLTEXT' => 'FULLTEXT INDEX',
            'SPATIAL' => 'SPATIAL INDEX',
            default => 'INDEX',
        };
        $sql = 'ALTER TABLE ' . $this->qualifyTable($database, $table)
            . ' ADD ' . $kw . ' ' . $this->quoteIdentifier($indexName) . ' (' . $cols . ')';
        $this->pdo->exec($sql);
    }

    public function dropIndex(string $database, string $table, string $indexName): void
    {
        if (strtoupper($indexName) === 'PRIMARY') {
            $this->pdo->exec('ALTER TABLE ' . $this->qualifyTable($database, $table) . ' DROP PRIMARY KEY');
            return;
        }
        $this->pdo->exec(
            'ALTER TABLE ' . $this->qualifyTable($database, $table) . ' DROP INDEX ' . $this->quoteIdentifier($indexName)
        );
    }

    public function modifyColumn(string $database, string $table, string $oldName, array $column): void
    {
        $newName = trim((string) ($column['name'] ?? $oldName)) ?: $oldName;
        $type = trim((string) ($column['type'] ?? ''));
        if ($type === '') {
            throw new \InvalidArgumentException('Data type is required when modifying a column.');
        }
        $def = $this->quoteIdentifier($newName) . ' ' . $type;
        $def .= empty($column['nullable']) ? ' NOT NULL' : ' NULL';
        if (isset($column['default']) && trim((string) $column['default']) !== '') {
            $def .= ' DEFAULT ' . $column['default'];
        }
        if (!empty($column['comment'])) {
            $def .= ' COMMENT ' . $this->pdo->quote((string) $column['comment']);
        }
        $sql = sprintf(
            'ALTER TABLE %s CHANGE COLUMN %s %s',
            $this->qualifyTable($database, $table),
            $this->quoteIdentifier($oldName),
            $def
        );
        $this->pdo->exec($sql);
    }

    public function addForeignKey(string $database, string $table, array $fk): void
    {
        $name = trim((string) ($fk['name'] ?? ''));
        $col = trim((string) ($fk['column'] ?? ''));
        $refDb = trim((string) ($fk['ref_schema'] ?? $database)) ?: $database;
        $refTable = trim((string) ($fk['ref_table'] ?? ''));
        $refCol = trim((string) ($fk['ref_column'] ?? ''));
        $allowedActions = ['CASCADE', 'RESTRICT', 'SET NULL', 'NO ACTION'];
        $onUpdate = in_array(strtoupper((string) ($fk['on_update'] ?? 'RESTRICT')), $allowedActions, true)
            ? strtoupper((string) $fk['on_update']) : 'RESTRICT';
        $onDelete = in_array(strtoupper((string) ($fk['on_delete'] ?? 'RESTRICT')), $allowedActions, true)
            ? strtoupper((string) $fk['on_delete']) : 'RESTRICT';

        if ($col === '' || $refTable === '' || $refCol === '') {
            throw new \InvalidArgumentException('Source column, referenced table, and referenced column are required.');
        }

        $constraintSql = $name !== '' ? 'CONSTRAINT ' . $this->quoteIdentifier($name) . ' ' : '';
        $sql = sprintf(
            'ALTER TABLE %s ADD %sFOREIGN KEY (%s) REFERENCES %s (%s) ON UPDATE %s ON DELETE %s',
            $this->qualifyTable($database, $table),
            $constraintSql,
            $this->quoteIdentifier($col),
            $this->qualifyTable($refDb, $refTable),
            $this->quoteIdentifier($refCol),
            $onUpdate,
            $onDelete
        );
        $this->pdo->exec($sql);
    }

    public function dropForeignKey(string $database, string $table, string $constraintName): void
    {
        $this->pdo->exec(
            'ALTER TABLE ' . $this->qualifyTable($database, $table) . ' DROP FOREIGN KEY ' . $this->quoteIdentifier($constraintName)
        );
    }

    public function setTableComment(string $database, string $table, string $comment): void
    {
        $this->pdo->exec(
            'ALTER TABLE ' . $this->qualifyTable($database, $table) . ' COMMENT = ' . $this->pdo->quote($comment)
        );
    }

    public function runMaintenance(string $database, string $table, string $operation): array
    {
        $qualified = $this->qualifyTable($database, $table);
        $op = strtoupper(trim($operation));
        $sql = match ($op) {
            'ANALYZE' => "ANALYZE TABLE {$qualified}",
            'OPTIMIZE' => "OPTIMIZE TABLE {$qualified}",
            'CHECK' => "CHECK TABLE {$qualified}",
            'REPAIR' => "REPAIR TABLE {$qualified}",
            default => throw new \InvalidArgumentException("Unsupported MariaDB maintenance operation: {$operation}"),
        };
        return $this->pdo->query($sql)->fetchAll(\PDO::FETCH_ASSOC);
    }
}
