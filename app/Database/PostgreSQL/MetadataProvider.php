<?php

declare(strict_types=1);

namespace App\Database\PostgreSQL;

/**
 * Provides PostgreSQL metadata using pg_catalog and information_schema.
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
                d.datname AS name,
                pg_catalog.pg_get_userbyid(d.datdba) AS owner,
                pg_catalog.pg_encoding_to_char(d.encoding) AS encoding,
                d.datcollate AS collation,
                d.datctype AS ctype,
                pg_catalog.pg_database_size(d.datname) AS size_bytes
            FROM pg_catalog.pg_database d
            WHERE d.datistemplate = false
            ORDER BY d.datname
        SQL;
        return $this->pdo->query($sql)->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function getDatabaseInfo(string $database): array
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT
                d.datname AS name,
                pg_catalog.pg_get_userbyid(d.datdba) AS owner,
                pg_catalog.pg_encoding_to_char(d.encoding) AS encoding,
                d.datcollate AS collation,
                d.datctype AS ctype,
                pg_catalog.pg_database_size(d.datname) AS size_bytes
            FROM pg_catalog.pg_database d
            WHERE d.datname = :db
        SQL);
        $stmt->execute([':db' => $database]);
        return $stmt->fetch(\PDO::FETCH_ASSOC) ?: [];
    }

    public function listSchemas(): array
    {
        $sql = <<<'SQL'
            SELECT
                schema_name AS name,
                schema_owner AS owner
            FROM information_schema.schemata
            WHERE schema_name NOT LIKE 'pg_%'
              AND schema_name <> 'information_schema'
            ORDER BY CASE WHEN schema_name = 'public' THEN 0 ELSE 1 END, schema_name
        SQL;
        return $this->pdo->query($sql)->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function listTables(string $schema = 'public'): array
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT
                c.relname AS name,
                n.nspname AS schema,
                pg_catalog.pg_get_userbyid(c.relowner) AS owner,
                COALESCE(s.n_live_tup, 0) AS row_count,
                pg_catalog.pg_total_relation_size(c.oid) AS size_bytes,
                pg_catalog.obj_description(c.oid, 'pg_class') AS comment
            FROM pg_catalog.pg_class c
            JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace
            LEFT JOIN pg_catalog.pg_stat_user_tables s ON s.relid = c.oid
            WHERE c.relkind IN ('r', 'p')
              AND n.nspname = :schema
            ORDER BY c.relname
        SQL);
        $stmt->execute([':schema' => $schema]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function listViews(string $schema = 'public'): array
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT
                table_name AS name,
                table_schema AS schema,
                view_definition AS definition
            FROM information_schema.views
            WHERE table_schema = :schema
            ORDER BY table_name
        SQL);
        $stmt->execute([':schema' => $schema]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function listMaterializedViews(string $schema = 'public'): array
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT
                c.relname AS name,
                n.nspname AS schema,
                pg_catalog.pg_get_userbyid(c.relowner) AS owner,
                pg_catalog.pg_total_relation_size(c.oid) AS size_bytes
            FROM pg_catalog.pg_class c
            JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace
            WHERE c.relkind = 'm'
              AND n.nspname = :schema
            ORDER BY c.relname
        SQL);
        $stmt->execute([':schema' => $schema]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function listFunctions(string $schema = 'public'): array
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT
                p.proname AS name,
                n.nspname AS schema,
                pg_catalog.pg_get_function_identity_arguments(p.oid) AS arguments,
                pg_catalog.format_type(p.prorettype, null) AS return_type
            FROM pg_catalog.pg_proc p
            JOIN pg_catalog.pg_namespace n ON n.oid = p.pronamespace
            WHERE n.nspname = :schema
              AND p.prokind IN ('f', 'p')
            ORDER BY p.proname
        SQL);
        $stmt->execute([':schema' => $schema]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function listSequences(string $schema = 'public'): array
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT
                sequence_name AS name,
                sequence_schema AS schema,
                data_type,
                start_value,
                increment
            FROM information_schema.sequences
            WHERE sequence_schema = :schema
            ORDER BY sequence_name
        SQL);
        $stmt->execute([':schema' => $schema]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function getTableStructure(string $table, string $schema = 'public'): array
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT
                a.attnum AS ordinal_position,
                a.attname AS name,
                pg_catalog.format_type(a.atttypid, a.atttypmod) AS full_type,
                t.typname AS data_type,
                NOT a.attnotnull AS is_nullable,
                pg_catalog.pg_get_expr(ad.adbin, ad.adrelid) AS column_default,
                a.attidentity AS identity_mode,
                a.attgenerated AS generated_mode,
                COALESCE(pk.is_primary, false) AS is_primary,
                pg_catalog.col_description(c.oid, a.attnum) AS comment
            FROM pg_catalog.pg_attribute a
            JOIN pg_catalog.pg_class c ON c.oid = a.attrelid
            JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace
            JOIN pg_catalog.pg_type t ON t.oid = a.atttypid
            LEFT JOIN pg_catalog.pg_attrdef ad ON ad.adrelid = c.oid AND ad.adnum = a.attnum
            LEFT JOIN (
                SELECT i.indrelid, unnest(i.indkey) AS attnum, true AS is_primary
                FROM pg_catalog.pg_index i
                WHERE i.indisprimary
            ) pk ON pk.indrelid = c.oid AND pk.attnum = a.attnum
            WHERE c.relname = :table
              AND n.nspname = :schema
              AND a.attnum > 0
              AND NOT a.attisdropped
            ORDER BY a.attnum
        SQL);
        $stmt->execute([':table' => $table, ':schema' => $schema]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        foreach ($rows as &$row) {
            $row['is_nullable'] = (bool) $row['is_nullable'];
            $row['is_primary'] = (bool) $row['is_primary'];
            $row['is_auto_increment'] = ($row['identity_mode'] !== '' && $row['identity_mode'] !== null)
                || str_contains((string) ($row['column_default'] ?? ''), 'nextval(');
        }
        unset($row);

        return $rows;
    }

    public function getTableIndexes(string $table, string $schema = 'public'): array
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT
                ic.relname AS name,
                am.amname AS method,
                i.indisprimary AS is_primary,
                i.indisunique AS is_unique,
                pg_catalog.pg_get_indexdef(i.indexrelid) AS definition,
                ARRAY(
                    SELECT a.attname
                    FROM unnest(i.indkey) WITH ORDINALITY AS k(attnum, ord)
                    JOIN pg_catalog.pg_attribute a ON a.attrelid = i.indrelid AND a.attnum = k.attnum
                    ORDER BY k.ord
                ) AS columns_raw,
                string_agg(a2.attname, ', ' ORDER BY k2.ord) AS columns
            FROM pg_catalog.pg_index i
            JOIN pg_catalog.pg_class tc ON tc.oid = i.indrelid
            JOIN pg_catalog.pg_namespace tn ON tn.oid = tc.relnamespace
            JOIN pg_catalog.pg_class ic ON ic.oid = i.indexrelid
            JOIN pg_catalog.pg_am am ON am.oid = ic.relam
            LEFT JOIN unnest(i.indkey) WITH ORDINALITY AS k2(attnum, ord) ON true
            LEFT JOIN pg_catalog.pg_attribute a2 ON a2.attrelid = i.indrelid AND a2.attnum = k2.attnum
            WHERE tc.relname = :table
              AND tn.nspname = :schema
            GROUP BY ic.relname, am.amname, i.indisprimary, i.indisunique, i.indexrelid, i.indrelid, i.indkey
            ORDER BY i.indisprimary DESC, ic.relname
        SQL);
        $stmt->execute([':table' => $table, ':schema' => $schema]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function getTableConstraints(string $table, string $schema = 'public'): array
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT
                con.conname AS name,
                CASE con.contype
                    WHEN 'p' THEN 'PRIMARY KEY'
                    WHEN 'u' THEN 'UNIQUE'
                    WHEN 'f' THEN 'FOREIGN KEY'
                    WHEN 'c' THEN 'CHECK'
                    WHEN 'x' THEN 'EXCLUDE'
                    ELSE con.contype::text
                END AS type,
                pg_catalog.pg_get_constraintdef(con.oid, true) AS definition
            FROM pg_catalog.pg_constraint con
            JOIN pg_catalog.pg_class c ON c.oid = con.conrelid
            JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace
            WHERE c.relname = :table
              AND n.nspname = :schema
            ORDER BY con.contype, con.conname
        SQL);
        $stmt->execute([':table' => $table, ':schema' => $schema]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function getForeignKeys(string $table, string $schema = 'public'): array
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT
                tc.constraint_name AS name,
                kcu.column_name AS column_name,
                ccu.table_schema AS referenced_schema,
                ccu.table_name AS referenced_table,
                ccu.column_name AS referenced_column,
                rc.update_rule AS on_update,
                rc.delete_rule AS on_delete
            FROM information_schema.table_constraints tc
            JOIN information_schema.key_column_usage kcu
                ON tc.constraint_name = kcu.constraint_name
               AND tc.table_schema = kcu.table_schema
            JOIN information_schema.constraint_column_usage ccu
                ON ccu.constraint_name = tc.constraint_name
               AND ccu.table_schema = tc.table_schema
            JOIN information_schema.referential_constraints rc
                ON rc.constraint_name = tc.constraint_name
               AND rc.constraint_schema = tc.table_schema
            WHERE tc.constraint_type = 'FOREIGN KEY'
              AND tc.table_name = :table
              AND tc.table_schema = :schema
            ORDER BY tc.constraint_name, kcu.ordinal_position
        SQL);
        $stmt->execute([':table' => $table, ':schema' => $schema]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function listTriggers(string $table, string $schema = 'public'): array
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT
                trigger_name AS name,
                event_manipulation AS event,
                action_timing AS timing,
                action_statement AS statement,
                action_orientation AS orientation
            FROM information_schema.triggers
            WHERE event_object_table = :table
              AND event_object_schema = :schema
            ORDER BY trigger_name
        SQL);
        $stmt->execute([':table' => $table, ':schema' => $schema]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }
}
