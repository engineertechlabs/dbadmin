<?php

declare(strict_types=1);

namespace App\Database\MariaDB;

/**
 * Provides MariaDB/MySQL metadata using information_schema and engine-specific queries.
 */
final class MetadataProvider
{
    public function __construct(private \PDO $pdo)
    {
    }

    public function listDatabases(): array
    {
        $sql = <<<'SQL'
            SELECT
                s.SCHEMA_NAME AS name,
                s.DEFAULT_CHARACTER_SET_NAME AS encoding,
                s.DEFAULT_COLLATION_NAME AS collation,
                COALESCE(SUM(t.DATA_LENGTH + t.INDEX_LENGTH), 0) AS size_bytes
            FROM information_schema.SCHEMATA s
            LEFT JOIN information_schema.TABLES t ON t.TABLE_SCHEMA = s.SCHEMA_NAME
            GROUP BY s.SCHEMA_NAME, s.DEFAULT_CHARACTER_SET_NAME, s.DEFAULT_COLLATION_NAME
            ORDER BY s.SCHEMA_NAME
        SQL;
        return $this->pdo->query($sql)->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function getDatabaseInfo(string $database): array
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT
                s.SCHEMA_NAME AS name,
                s.DEFAULT_CHARACTER_SET_NAME AS encoding,
                s.DEFAULT_COLLATION_NAME AS collation,
                COALESCE(SUM(t.DATA_LENGTH + t.INDEX_LENGTH), 0) AS size_bytes
            FROM information_schema.SCHEMATA s
            LEFT JOIN information_schema.TABLES t ON t.TABLE_SCHEMA = s.SCHEMA_NAME
            WHERE s.SCHEMA_NAME = :db
            GROUP BY s.SCHEMA_NAME, s.DEFAULT_CHARACTER_SET_NAME, s.DEFAULT_COLLATION_NAME
        SQL);
        $stmt->execute([':db' => $database]);
        return $stmt->fetch(\PDO::FETCH_ASSOC) ?: [];
    }

    public function listTables(string $database): array
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT
                TABLE_NAME AS name,
                TABLE_SCHEMA AS `schema`,
                ENGINE AS engine,
                TABLE_ROWS AS row_count,
                COALESCE(DATA_LENGTH, 0) + COALESCE(INDEX_LENGTH, 0) AS size_bytes,
                TABLE_COLLATION AS collation,
                TABLE_COMMENT AS comment
            FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = :db
              AND TABLE_TYPE = 'BASE TABLE'
            ORDER BY TABLE_NAME
        SQL);
        $stmt->execute([':db' => $database]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function listViews(string $database): array
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT
                TABLE_NAME AS name,
                TABLE_SCHEMA AS `schema`,
                VIEW_DEFINITION AS definition
            FROM information_schema.VIEWS
            WHERE TABLE_SCHEMA = :db
            ORDER BY TABLE_NAME
        SQL);
        $stmt->execute([':db' => $database]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function listFunctions(string $database): array
    {
        try {
            $stmt = $this->pdo->prepare(<<<'SQL'
                SELECT
                    ROUTINE_NAME AS name,
                    ROUTINE_TYPE AS routine_type,
                    DTD_IDENTIFIER AS return_type
                FROM information_schema.ROUTINES
                WHERE ROUTINE_SCHEMA = :db
                ORDER BY ROUTINE_TYPE, ROUTINE_NAME
            SQL);
            $stmt->execute([':db' => $database]);
            return $stmt->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\PDOException $e) {
            // Fallback for XAMPP/upgraded MariaDB where mysql.proc has not run mysql_upgrade yet (error 1558)
            try {
                $fallback = $this->pdo->prepare(
                    'SELECT name, type AS routine_type, returns AS return_type FROM mysql.proc WHERE db = :db ORDER BY type, name'
                );
                $fallback->execute([':db' => $database]);
                return $fallback->fetchAll(\PDO::FETCH_ASSOC);
            } catch (\Throwable) {
                return [];
            }
        }
    }

    public function getTableStructure(string $database, string $table): array
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT
                ORDINAL_POSITION AS ordinal_position,
                COLUMN_NAME AS name,
                COLUMN_TYPE AS full_type,
                DATA_TYPE AS data_type,
                IS_NULLABLE AS is_nullable_raw,
                COLUMN_DEFAULT AS column_default,
                COLUMN_KEY AS column_key,
                EXTRA AS extra,
                COLLATION_NAME AS collation,
                COLUMN_COMMENT AS comment
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = :db
              AND TABLE_NAME = :table
            ORDER BY ORDINAL_POSITION
        SQL);
        $stmt->execute([':db' => $database, ':table' => $table]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        foreach ($rows as &$row) {
            $row['is_nullable'] = strtoupper((string) $row['is_nullable_raw']) === 'YES';
            $row['is_primary'] = strtoupper((string) $row['column_key']) === 'PRI';
            $row['is_auto_increment'] = str_contains(strtolower((string) $row['extra']), 'auto_increment');
            $row['generated_mode'] = str_contains(strtolower((string) $row['extra']), 'generated') ? $row['extra'] : '';
        }
        unset($row);

        return $rows;
    }

    public function getTableIndexes(string $database, string $table): array
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT
                INDEX_NAME AS name,
                INDEX_TYPE AS method,
                CASE WHEN INDEX_NAME = 'PRIMARY' THEN 1 ELSE 0 END AS is_primary,
                CASE WHEN NON_UNIQUE = 0 THEN 1 ELSE 0 END AS is_unique,
                GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ', ') AS columns
            FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = :db
              AND TABLE_NAME = :table
            GROUP BY INDEX_NAME, INDEX_TYPE, NON_UNIQUE
            ORDER BY is_primary DESC, INDEX_NAME
        SQL);
        $stmt->execute([':db' => $database, ':table' => $table]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            $row['is_primary'] = (bool) $row['is_primary'];
            $row['is_unique'] = (bool) $row['is_unique'];
            $row['definition'] = '';
        }
        unset($row);
        return $rows;
    }

    public function getTableConstraints(string $database, string $table): array
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT
                CONSTRAINT_NAME AS name,
                CONSTRAINT_TYPE AS type,
                '' AS definition
            FROM information_schema.TABLE_CONSTRAINTS
            WHERE TABLE_SCHEMA = :db
              AND TABLE_NAME = :table
            ORDER BY CONSTRAINT_TYPE, CONSTRAINT_NAME
        SQL);
        $stmt->execute([':db' => $database, ':table' => $table]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function getForeignKeys(string $database, string $table): array
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT
                kcu.CONSTRAINT_NAME AS name,
                kcu.COLUMN_NAME AS column_name,
                kcu.REFERENCED_TABLE_SCHEMA AS referenced_schema,
                kcu.REFERENCED_TABLE_NAME AS referenced_table,
                kcu.REFERENCED_COLUMN_NAME AS referenced_column,
                rc.UPDATE_RULE AS on_update,
                rc.DELETE_RULE AS on_delete
            FROM information_schema.KEY_COLUMN_USAGE kcu
            JOIN information_schema.REFERENTIAL_CONSTRAINTS rc
                ON rc.CONSTRAINT_SCHEMA = kcu.CONSTRAINT_SCHEMA
               AND rc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
               AND rc.TABLE_NAME = kcu.TABLE_NAME
            WHERE kcu.TABLE_SCHEMA = :db
              AND kcu.TABLE_NAME = :table
              AND kcu.REFERENCED_TABLE_NAME IS NOT NULL
            ORDER BY kcu.CONSTRAINT_NAME, kcu.ORDINAL_POSITION
        SQL);
        $stmt->execute([':db' => $database, ':table' => $table]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function listTriggers(string $database, string $table): array
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT
                TRIGGER_NAME AS name,
                EVENT_MANIPULATION AS event,
                ACTION_TIMING AS timing,
                ACTION_STATEMENT AS statement,
                ACTION_ORIENTATION AS orientation
            FROM information_schema.TRIGGERS
            WHERE EVENT_OBJECT_SCHEMA = :db
              AND EVENT_OBJECT_TABLE = :table
            ORDER BY TRIGGER_NAME
        SQL);
        $stmt->execute([':db' => $database, ':table' => $table]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }
}
