<?php

declare(strict_types=1);

namespace App\Database\PostgreSQL;

/**
 * Read-only PostgreSQL performance monitoring and diagnostics provider.
 */
final class MonitoringProvider
{
    public function __construct(private \PDO $pdo)
    {
    }

    public function getOverviewMetrics(): array
    {
        $version = (string) $this->pdo->query('SHOW server_version')->fetchColumn();
        $maxConn = (string) $this->pdo->query('SHOW max_connections')->fetchColumn();
        $uptime = (string) $this->pdo->query("SELECT date_trunc('second', now() - pg_postmaster_start_time())::text")->fetchColumn();

        $totalConns = (int) $this->pdo->query('SELECT COUNT(*) FROM pg_stat_activity')->fetchColumn();
        $active = (int) $this->pdo->query("SELECT COUNT(*) FROM pg_stat_activity WHERE state = 'active'")->fetchColumn();
        $idle = (int) $this->pdo->query("SELECT COUNT(*) FROM pg_stat_activity WHERE state LIKE 'idle%'")->fetchColumn();
        $longRunning = (int) $this->pdo->query("SELECT COUNT(*) FROM pg_stat_activity WHERE state = 'active' AND now() - query_start > interval '5 seconds'")->fetchColumn();

        $dbStats = $this->pdo->query(<<<'SQL'
            SELECT
                COUNT(*) AS db_count,
                COALESCE(SUM(CASE WHEN pg_catalog.has_database_privilege(d.datname, 'CONNECT') THEN pg_catalog.pg_database_size(d.datname) ELSE 0 END), 0) AS total_bytes,
                COALESCE(SUM(s.blks_hit), 0) AS blks_hit,
                COALESCE(SUM(s.blks_read), 0) AS blks_read,
                COALESCE(SUM(s.xact_commit), 0) AS xact_commit,
                COALESCE(SUM(s.xact_rollback), 0) AS xact_rollback
            FROM pg_catalog.pg_database d
            LEFT JOIN pg_catalog.pg_stat_database s ON s.datid = d.oid
            WHERE d.datistemplate = false
        SQL)->fetch(\PDO::FETCH_ASSOC);

        $hit = (int) ($dbStats['blks_hit'] ?? 0);
        $read = (int) ($dbStats['blks_read'] ?? 0);
        $cacheRatio = ($hit + $read) > 0 ? round(($hit / ($hit + $read)) * 100, 2) . '%' : 'Unavailable';

        $hasPgss = (bool) $this->pdo->query("SELECT EXISTS (SELECT 1 FROM pg_extension WHERE extname = 'pg_stat_statements')")->fetchColumn();

        return [
            'engine' => 'PostgreSQL',
            'version' => $version,
            'uptime' => $uptime,
            'active_connections' => $totalConns,
            'max_connections' => $maxConn,
            'running_queries' => $active,
            'idle_connections' => $idle,
            'long_running_queries' => $longRunning,
            'database_count' => (int) ($dbStats['db_count'] ?? 0),
            'total_storage_bytes' => (int) ($dbStats['total_bytes'] ?? 0),
            'cache_hit_ratio' => $cacheRatio,
            'xact_commits' => (int) ($dbStats['xact_commit'] ?? 0),
            'xact_rollbacks' => (int) ($dbStats['xact_rollback'] ?? 0),
            'pg_stat_statements' => $hasPgss ? 'Installed' : 'Not installed',
        ];
    }

    public function getConnectionsDetail(array $options = []): array
    {
        $limit = max(1, min(200, (int) ($options['limit'] ?? 50)));
        $offset = max(0, (int) ($options['offset'] ?? 0));
        $filter = trim((string) ($options['filter'] ?? ''));
        $sortCol = (string) ($options['sort'] ?? 'duration_sec');
        $sortDir = strtoupper((string) ($options['dir'] ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC';

        $allowedSort = ['pid', 'username', 'db', 'state', 'duration_sec'];
        if (!in_array($sortCol, $allowedSort, true)) {
            $sortCol = 'duration_sec';
        }

        $where = 'WHERE datname IS NOT NULL';
        $params = [];
        if ($filter !== '') {
            $where .= ' AND (usename ILIKE :f OR datname ILIKE :f OR state ILIKE :f)';
            $params[':f'] = '%' . $filter . '%';
        }

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM pg_stat_activity {$where}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = <<<SQL
            SELECT
                pid,
                usename AS username,
                COALESCE(client_addr::text, 'local') AS host,
                datname AS db,
                COALESCE(wait_event_type || ':' || wait_event, wait_event, 'None') AS command,
                COALESCE(EXTRACT(EPOCH FROM (now() - query_start))::int, 0) AS duration_sec,
                COALESCE(state, '') AS state,
                query
            FROM pg_stat_activity
            {$where}
            ORDER BY {$sortCol} {$sortDir}
            LIMIT {$limit} OFFSET {$offset}
        SQL;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return ['rows' => $stmt->fetchAll(\PDO::FETCH_ASSOC), 'total' => $total, 'limit' => $limit, 'offset' => $offset];
    }

    public function getQueryStats(): array
    {
        $hasPgss = (bool) $this->pdo->query("SELECT EXISTS (SELECT 1 FROM pg_extension WHERE extname = 'pg_stat_statements')")->fetchColumn();
        if (!$hasPgss) {
            return ['available' => false, 'reason' => 'Unavailable (pg_stat_statements extension is not installed)', 'rows' => []];
        }

        try {
            $sql = <<<'SQL'
                SELECT
                    d.datname AS db,
                    s.query AS query_pattern,
                    s.calls,
                    ROUND(s.total_exec_time::numeric, 2) AS total_ms,
                    ROUND(s.mean_exec_time::numeric, 2) AS avg_ms,
                    ROUND(s.min_exec_time::numeric, 2) AS min_ms,
                    ROUND(s.max_exec_time::numeric, 2) AS max_ms,
                    s.rows AS rows_sent
                FROM pg_stat_statements s
                LEFT JOIN pg_database d ON d.oid = s.dbid
                ORDER BY s.total_exec_time DESC
                LIMIT 50
            SQL;
            return ['available' => true, 'note' => 'Cumulative pg_stat_statements statistics since last reset.', 'rows' => $this->pdo->query($sql)->fetchAll(\PDO::FETCH_ASSOC)];
        } catch (\Throwable $e) {
            return ['available' => false, 'reason' => 'Permission required (' . $e->getMessage() . ')', 'rows' => []];
        }
    }

    public function getStorageAnalysis(array $options = []): array
    {
        $limit = max(1, min(200, (int) ($options['limit'] ?? 50)));
        $offset = max(0, (int) ($options['offset'] ?? 0));

        $dbs = $this->pdo->query(<<<'SQL'
            SELECT
                d.datname AS name,
                CASE WHEN pg_catalog.has_database_privilege(d.datname, 'CONNECT') THEN pg_catalog.pg_database_size(d.datname) ELSE 0 END AS total_bytes
            FROM pg_catalog.pg_database d
            WHERE d.datistemplate = false
            ORDER BY total_bytes DESC
        SQL)->fetchAll(\PDO::FETCH_ASSOC);

        $totalTables = (int) $this->pdo->query("SELECT COUNT(*) FROM pg_catalog.pg_class c JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace WHERE c.relkind IN ('r','p') AND n.nspname NOT LIKE 'pg_%' AND n.nspname <> 'information_schema'")->fetchColumn();
        $tables = $this->pdo->query(<<<SQL
            SELECT
                n.nspname AS db,
                c.relname AS name,
                COALESCE(s.n_live_tup, 0) AS row_estimate,
                pg_catalog.pg_table_size(c.oid) AS data_bytes,
                pg_catalog.pg_indexes_size(c.oid) AS index_bytes,
                pg_catalog.pg_total_relation_size(c.oid) AS total_bytes
            FROM pg_catalog.pg_class c
            JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace
            LEFT JOIN pg_catalog.pg_stat_user_tables s ON s.relid = c.oid
            WHERE c.relkind IN ('r', 'p')
              AND n.nspname NOT LIKE 'pg_%'
              AND n.nspname <> 'information_schema'
            ORDER BY total_bytes DESC
            LIMIT {$limit} OFFSET {$offset}
        SQL)->fetchAll(\PDO::FETCH_ASSOC);

        return [
            'note' => 'PostgreSQL sizes reflect exact pg_table_size + pg_indexes_size (including TOAST & FSM) for the current database.',
            'databases' => $dbs,
            'tables' => $tables,
            'total_tables' => $totalTables,
            'limit' => $limit,
            'offset' => $offset,
        ];
    }

    public function getIndexDiagnostics(): array
    {
        $rows = $this->pdo->query(<<<'SQL'
            SELECT
                ui.schemaname AS db,
                ui.relname AS table_name,
                ui.indexrelname AS index_name,
                am.amname AS index_type,
                ui.idx_scan AS scans,
                ui.idx_tup_read AS tup_read,
                ui.idx_tup_fetch AS tup_fetch,
                pg_catalog.pg_relation_size(ui.indexrelid) AS size_bytes
            FROM pg_catalog.pg_stat_user_indexes ui
            JOIN pg_catalog.pg_class ic ON ic.oid = ui.indexrelid
            JOIN pg_catalog.pg_am am ON am.oid = ic.relam
            ORDER BY size_bytes DESC
            LIMIT 200
        SQL)->fetchAll(\PDO::FETCH_ASSOC);

        return [
            'note' => 'PostgreSQL index scan counts reset on pg_stat_reset() or crash recovery. Zero scans do not prove an index is unused (e.g. unique constraints).',
            'rows' => $rows,
        ];
    }

    public function getLocksAndTransactions(): array
    {
        $trx = $this->pdo->query(<<<'SQL'
            SELECT
                pid AS trx_id,
                state AS trx_state,
                xact_start AS trx_started,
                pid,
                COALESCE(wait_event_type || ':' || wait_event, 'None') AS trx_isolation_level,
                pg_catalog.pg_blocking_pids(pid) AS blocking_pids,
                query AS trx_query
            FROM pg_stat_activity
            WHERE xact_start IS NOT NULL
            ORDER BY xact_start ASC
            LIMIT 50
        SQL)->fetchAll(\PDO::FETCH_ASSOC);

        $locks = $this->pdo->query(<<<'SQL'
            SELECT
                l.pid,
                l.locktype,
                COALESCE(c.relname, l.relation::text, '-') AS relation,
                l.mode,
                l.granted
            FROM pg_catalog.pg_locks l
            LEFT JOIN pg_catalog.pg_class c ON c.oid = l.relation
            WHERE l.pid <> pg_backend_pid()
            ORDER BY l.granted ASC, l.pid
            LIMIT 100
        SQL)->fetchAll(\PDO::FETCH_ASSOC);

        return ['transactions' => $trx, 'locks' => $locks, 'note' => ''];
    }
}
