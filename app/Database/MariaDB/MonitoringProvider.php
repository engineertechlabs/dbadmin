<?php

declare(strict_types=1);

namespace App\Database\MariaDB;

/**
 * Read-only MariaDB/MySQL performance monitoring and diagnostics provider.
 */
final class MonitoringProvider
{
    public function __construct(private \PDO $pdo)
    {
    }

    public function getOverviewMetrics(): array
    {
        $status = [];
        foreach ($this->pdo->query("SHOW GLOBAL STATUS WHERE Variable_name IN ('Uptime','Threads_connected','Threads_running','Questions','Slow_queries','Innodb_buffer_pool_read_requests','Innodb_buffer_pool_reads')")->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $status[$r['Variable_name']] = $r['Value'];
        }
        $maxConn = $this->pdo->query("SHOW VARIABLES LIKE 'max_connections'")->fetch(\PDO::FETCH_ASSOC);
        $perfSchema = $this->pdo->query("SHOW VARIABLES LIKE 'performance_schema'")->fetch(\PDO::FETCH_ASSOC);

        $dbCount = (int) $this->pdo->query('SELECT COUNT(*) FROM information_schema.SCHEMATA')->fetchColumn();
        $totalBytes = (int) $this->pdo->query('SELECT COALESCE(SUM(DATA_LENGTH + INDEX_LENGTH), 0) FROM information_schema.TABLES')->fetchColumn();

        $totalConns = (int) ($status['Threads_connected'] ?? 0);
        $running = (int) ($status['Threads_running'] ?? 0);
        $idle = max(0, $totalConns - $running);
        $longRunning = (int) $this->pdo->query("SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE COMMAND <> 'Sleep' AND TIME > 5")->fetchColumn();

        $bpReq = (int) ($status['Innodb_buffer_pool_read_requests'] ?? 0);
        $bpReads = (int) ($status['Innodb_buffer_pool_reads'] ?? 0);
        $bpHit = $bpReq > 0 ? round((1 - ($bpReads / $bpReq)) * 100, 2) . '%' : 'Unavailable';

        $uptimeSec = (int) ($status['Uptime'] ?? 0);
        $uptimeStr = sprintf('%dd %dh %dm %ds', intdiv($uptimeSec, 86400), intdiv($uptimeSec % 86400, 3600), intdiv($uptimeSec % 3600, 60), $uptimeSec % 60);

        return [
            'engine' => 'MariaDB / MySQL',
            'version' => (string) $this->pdo->query('SELECT VERSION()')->fetchColumn(),
            'uptime' => $uptimeStr,
            'active_connections' => $totalConns,
            'max_connections' => $maxConn['Value'] ?? 'Unavailable',
            'running_queries' => $running,
            'idle_connections' => $idle,
            'long_running_queries' => $longRunning,
            'database_count' => $dbCount,
            'total_storage_bytes' => $totalBytes,
            'buffer_pool_hit_ratio' => $bpHit,
            'questions_total' => $status['Questions'] ?? 'Unavailable',
            'slow_queries_total' => $status['Slow_queries'] ?? 'Unavailable',
            'performance_schema' => $perfSchema['Value'] ?? 'Unavailable',
        ];
    }

    public function getConnectionsDetail(array $options = []): array
    {
        $limit = max(1, min(200, (int) ($options['limit'] ?? 50)));
        $offset = max(0, (int) ($options['offset'] ?? 0));
        $filter = trim((string) ($options['filter'] ?? ''));
        $sortCol = (string) ($options['sort'] ?? 'TIME');
        $sortDir = strtoupper((string) ($options['dir'] ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC';

        $allowedSort = ['ID', 'USER', 'HOST', 'DB', 'COMMAND', 'TIME', 'STATE'];
        if (!in_array(strtoupper($sortCol), $allowedSort, true)) {
            $sortCol = 'TIME';
        }

        $where = '';
        $params = [];
        if ($filter !== '') {
            $where = 'WHERE USER LIKE :f OR DB LIKE :f OR STATE LIKE :f OR COMMAND LIKE :f';
            $params[':f'] = '%' . $filter . '%';
        }

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM information_schema.PROCESSLIST {$where}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = "SELECT ID AS pid, USER AS username, HOST AS host, DB AS db, COMMAND AS command, TIME AS duration_sec, STATE AS state, INFO AS query FROM information_schema.PROCESSLIST {$where} ORDER BY {$sortCol} {$sortDir} LIMIT {$limit} OFFSET {$offset}";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return ['rows' => $stmt->fetchAll(\PDO::FETCH_ASSOC), 'total' => $total, 'limit' => $limit, 'offset' => $offset];
    }

    public function getQueryStats(): array
    {
        $ps = $this->pdo->query("SHOW VARIABLES LIKE 'performance_schema'")->fetch(\PDO::FETCH_ASSOC);
        if (strtoupper((string) ($ps['Value'] ?? 'OFF')) !== 'ON') {
            return ['available' => false, 'reason' => 'Unavailable (performance_schema is OFF)', 'rows' => []];
        }

        try {
            $sql = <<<'SQL'
                SELECT
                    SCHEMA_NAME AS db,
                    DIGEST_TEXT AS query_pattern,
                    COUNT_STAR AS calls,
                    ROUND(SUM_TIMER_WAIT / 1000000000, 2) AS total_ms,
                    ROUND(AVG_TIMER_WAIT / 1000000000, 2) AS avg_ms,
                    ROUND(MIN_TIMER_WAIT / 1000000000, 2) AS min_ms,
                    ROUND(MAX_TIMER_WAIT / 1000000000, 2) AS max_ms,
                    SUM_ROWS_EXAMINED AS rows_examined,
                    SUM_ROWS_SENT AS rows_sent
                FROM performance_schema.events_statements_summary_by_digest
                WHERE DIGEST_TEXT IS NOT NULL
                ORDER BY SUM_TIMER_WAIT DESC
                LIMIT 50
            SQL;
            return ['available' => true, 'note' => 'Cumulative digest statistics since server start/reset.', 'rows' => $this->pdo->query($sql)->fetchAll(\PDO::FETCH_ASSOC)];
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
                s.SCHEMA_NAME AS name,
                COUNT(t.TABLE_NAME) AS table_count,
                COALESCE(SUM(t.DATA_LENGTH), 0) AS data_bytes,
                COALESCE(SUM(t.INDEX_LENGTH), 0) AS index_bytes,
                COALESCE(SUM(t.DATA_LENGTH + t.INDEX_LENGTH), 0) AS total_bytes
            FROM information_schema.SCHEMATA s
            LEFT JOIN information_schema.TABLES t ON t.TABLE_SCHEMA = s.SCHEMA_NAME
            GROUP BY s.SCHEMA_NAME
            ORDER BY total_bytes DESC
        SQL)->fetchAll(\PDO::FETCH_ASSOC);

        $totalTables = (int) $this->pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_TYPE = 'BASE TABLE'")->fetchColumn();
        $tblRows = $this->pdo->query(
            "SELECT TABLE_SCHEMA AS db, TABLE_NAME AS name, ENGINE AS engine, TABLE_ROWS AS row_estimate, COALESCE(DATA_LENGTH, 0) AS data_bytes, COALESCE(INDEX_LENGTH, 0) AS index_bytes, COALESCE(DATA_LENGTH, 0) + COALESCE(INDEX_LENGTH, 0) AS total_bytes FROM information_schema.TABLES WHERE TABLE_TYPE = 'BASE TABLE' ORDER BY total_bytes DESC LIMIT {$limit} OFFSET {$offset}"
        )->fetchAll(\PDO::FETCH_ASSOC);

        return [
            'note' => 'MariaDB sizes reflect information_schema DATA_LENGTH + INDEX_LENGTH (estimates for InnoDB).',
            'databases' => $dbs,
            'tables' => $tblRows,
            'total_tables' => $totalTables,
            'limit' => $limit,
            'offset' => $offset,
        ];
    }

    public function getIndexDiagnostics(): array
    {
        $rows = $this->pdo->query(<<<'SQL'
            SELECT
                TABLE_SCHEMA AS db,
                TABLE_NAME AS table_name,
                INDEX_NAME AS index_name,
                INDEX_TYPE AS index_type,
                GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ', ') AS columns,
                MAX(CARDINALITY) AS cardinality,
                CASE WHEN NON_UNIQUE = 0 THEN 'Yes' ELSE 'No' END AS is_unique
            FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA NOT IN ('information_schema', 'mysql', 'performance_schema', 'sys')
            GROUP BY TABLE_SCHEMA, TABLE_NAME, INDEX_NAME, INDEX_TYPE, NON_UNIQUE
            ORDER BY TABLE_SCHEMA, TABLE_NAME, INDEX_NAME
            LIMIT 200
        SQL)->fetchAll(\PDO::FETCH_ASSOC);

        return [
            'note' => 'Scan counts require performance_schema.table_io_waits_summary_by_index_usage. Zero scans do not prove an index is unused.',
            'rows' => $rows,
        ];
    }

    public function getLocksAndTransactions(): array
    {
        $trx = [];
        $locks = [];
        $note = '';
        try {
            $trx = $this->pdo->query(<<<'SQL'
                SELECT
                    trx_id,
                    trx_state,
                    trx_started,
                    trx_mysql_thread_id AS pid,
                    trx_isolation_level,
                    trx_rows_locked,
                    trx_query
                FROM information_schema.INNODB_TRX
                ORDER BY trx_started ASC
                LIMIT 50
            SQL)->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            $note = 'INNODB_TRX unavailable or permission required: ' . $e->getMessage();
        }

        try {
            $locks = $this->pdo->query(<<<'SQL'
                SELECT
                    REQUESTING_ENGINE_TRANSACTION_ID AS waiting_trx,
                    REQUESTING_THREAD_ID AS waiting_thread,
                    BLOCKING_ENGINE_TRANSACTION_ID AS blocking_trx,
                    BLOCKING_THREAD_ID AS blocking_thread
                FROM performance_schema.data_lock_waits
                LIMIT 50
            SQL)->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Throwable) {
            // performance_schema.data_lock_waits may not exist or be disabled
        }

        return ['transactions' => $trx, 'locks' => $locks, 'note' => $note];
    }
}
