<?php

declare(strict_types=1);

namespace App\Database\MariaDB;

/**
 * MariaDB/MySQL user account, privilege, and server administration helper.
 */
final class UserAdmin
{
    private const ALLOWED_PRIVILEGES = [
        'SELECT', 'INSERT', 'UPDATE', 'DELETE', 'CREATE', 'DROP', 'ALTER',
        'INDEX', 'EXECUTE', 'CREATE VIEW', 'SHOW VIEW', 'TRIGGER', 'EVENT',
        'LOCK TABLES', 'PROCESS', 'RELOAD', 'SHUTDOWN', 'FILE',
    ];

    public function __construct(private \PDO $pdo)
    {
    }

    public function listUsers(): array
    {
        try {
            $cols = [];
            foreach ($this->pdo->query('SHOW COLUMNS FROM mysql.user')->fetchAll(\PDO::FETCH_ASSOC) as $col) {
                $cols[strtolower((string) ($col['Field'] ?? ''))] = true;
            }
            $pluginExpr = isset($cols['plugin']) ? "COALESCE(plugin, '')" : "''";
            $lockedExpr = isset($cols['account_locked']) ? "COALESCE(account_locked, 'N')" : "'N'";

            $sql = <<<SQL
                SELECT
                    User AS username,
                    Host AS host,
                    {$pluginExpr} AS plugin,
                    {$lockedExpr} AS account_locked
                FROM mysql.user
                ORDER BY User, Host
            SQL;
            return $this->pdo->query($sql)->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            throw new \RuntimeException('Unable to list MariaDB users (requires SELECT on mysql.user): ' . $e->getMessage(), 0, $e);
        }
    }

    public function createUser(array $spec): void
    {
        $user = trim((string) ($spec['username'] ?? ''));
        $host = trim((string) ($spec['host'] ?? 'localhost')) ?: 'localhost';
        $pass = (string) ($spec['password'] ?? '');
        $locked = !empty($spec['locked']);

        if ($user === '') {
            throw new \InvalidArgumentException('Username is required.');
        }

        $account = $this->quoteAccount($user, $host);
        $sql = 'CREATE USER ' . $account;
        if ($pass !== '') {
            $sql .= ' IDENTIFIED BY ' . $this->pdo->quote($pass);
        }
        $sql .= $locked ? ' ACCOUNT LOCK' : ' ACCOUNT UNLOCK';
        $this->pdo->exec($sql);
    }

    public function modifyUser(string $identifier, array $spec): void
    {
        [$user, $host] = $this->parseIdentifier($identifier);
        $account = $this->quoteAccount($user, $host);
        $clauses = [];

        $pass = (string) ($spec['password'] ?? '');
        if ($pass !== '') {
            $clauses[] = 'IDENTIFIED BY ' . $this->pdo->quote($pass);
        }
        if (array_key_exists('locked', $spec)) {
            $clauses[] = !empty($spec['locked']) ? 'ACCOUNT LOCK' : 'ACCOUNT UNLOCK';
        }

        if (empty($clauses)) {
            return;
        }
        $this->pdo->exec('ALTER USER ' . $account . ' ' . implode(' ', $clauses));
    }

    public function dropUser(string $identifier): void
    {
        [$user, $host] = $this->parseIdentifier($identifier);
        $this->pdo->exec('DROP USER ' . $this->quoteAccount($user, $host));
    }

    public function getUserPrivileges(string $identifier): array
    {
        [$user, $host] = $this->parseIdentifier($identifier);
        $stmt = $this->pdo->query('SHOW GRANTS FOR ' . $this->quoteAccount($user, $host));
        $grants = [];
        while ($row = $stmt->fetch(\PDO::FETCH_NUM)) {
            $grants[] = (string) ($row[0] ?? '');
        }
        return ['grants' => $grants, 'account' => $user . '@' . $host];
    }

    /**
     * Resolve all MariaDB accounts with effective access to $database across
     * global (mysql.user), database (mysql.db), table (mysql.tables_priv),
     * column (mysql.columns_priv), and routine (mysql.procs_priv) grant tables.
     *
     * @throws \RuntimeException when grant metadata tables cannot be read.
     */
    public function getDatabasePrivileges(string $database): array
    {
        $displayCols = [
            'Select_priv', 'Insert_priv', 'Update_priv', 'Delete_priv',
            'Create_priv', 'Drop_priv', 'Alter_priv', 'Grant_priv',
        ];
        $extraPrivCols = [
            'References_priv', 'Index_priv', 'Create_tmp_table_priv', 'Lock_tables_priv',
            'Create_view_priv', 'Show_view_priv', 'Create_routine_priv', 'Alter_routine_priv',
            'Execute_priv', 'Event_priv', 'Trigger_priv', 'Super_priv', 'Show_db_priv',
        ];
        $allCheckCols = array_merge($displayCols, $extraPrivCols);

        $accounts = [];
        $initAccount = static function (string $user, string $host) use (&$accounts, $displayCols): string {
            $key = $user . '@' . $host;
            if (!isset($accounts[$key])) {
                $entry = [
                    'grantee' => $user,
                    'host' => $host,
                    'has_global' => false,
                    'has_db' => false,
                    'has_table' => false,
                    'has_column' => false,
                    'has_routine' => false,
                    'global_privs' => [],
                    'db_privs' => [],
                    'db_patterns' => [],
                    'table_privs' => [],
                    'column_privs' => [],
                    'routine_privs' => [],
                    'priv_sources' => [],
                ];
                foreach ($displayCols as $col) {
                    $entry[$col] = 'N';
                    $entry['priv_sources'][$col] = 'none';
                }
                $accounts[$key] = $entry;
            }
            return $key;
        };

        // 1. Global privileges from mysql.user
        try {
            $userCols = [];
            foreach ($this->pdo->query('SHOW COLUMNS FROM mysql.user')->fetchAll(\PDO::FETCH_ASSOC) as $c) {
                $userCols[(string) ($c['Field'] ?? '')] = true;
            }
            $selectParts = ['User', 'Host'];
            if (isset($userCols['is_role'])) {
                $selectParts[] = 'is_role';
            }
            $availablePrivCols = [];
            foreach ($allCheckCols as $col) {
                if (isset($userCols[$col])) {
                    $selectParts[] = $col;
                    $availablePrivCols[] = $col;
                }
            }
            $userSql = 'SELECT ' . implode(', ', $selectParts) . ' FROM mysql.user ORDER BY User, Host';
            $userRows = $this->pdo->query($userSql)->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            throw new \RuntimeException('Insufficient privileges to read MariaDB global grant table (mysql.user): ' . $e->getMessage(), 0, $e);
        }

        foreach ($userRows as $row) {
            if (($row['is_role'] ?? 'N') === 'Y') {
                continue;
            }
            $grantedGlobal = [];
            foreach ($availablePrivCols as $col) {
                if (($row[$col] ?? 'N') === 'Y') {
                    $grantedGlobal[] = str_replace('_priv', '', $col);
                }
            }
            if (empty($grantedGlobal)) {
                continue;
            }
            $key = $initAccount((string) ($row['User'] ?? ''), (string) ($row['Host'] ?? ''));
            $accounts[$key]['has_global'] = true;
            $accounts[$key]['global_privs'] = $grantedGlobal;
            foreach ($displayCols as $col) {
                if (($row[$col] ?? 'N') === 'Y') {
                    $accounts[$key][$col] = 'Y';
                    $accounts[$key]['priv_sources'][$col] = 'global';
                }
            }
        }

        // 2. Database-level privileges from mysql.db (exact match or wildcard LIKE match)
        try {
            $dbCols = [];
            foreach ($this->pdo->query('SHOW COLUMNS FROM mysql.db')->fetchAll(\PDO::FETCH_ASSOC) as $c) {
                $dbCols[(string) ($c['Field'] ?? '')] = true;
            }
            $dbStmt = $this->pdo->prepare("SELECT * FROM mysql.db WHERE Db <> '' AND (:db_eq = Db OR :db_like LIKE Db) ORDER BY User, Host");
            $dbStmt->execute([':db_eq' => $database, ':db_like' => $database]);
            $dbRows = $dbStmt->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            throw new \RuntimeException('Insufficient privileges to read MariaDB database grant table (mysql.db): ' . $e->getMessage(), 0, $e);
        }

        foreach ($dbRows as $row) {
            $key = $initAccount((string) ($row['User'] ?? ''), (string) ($row['Host'] ?? ''));
            $accounts[$key]['has_db'] = true;
            $pattern = (string) ($row['Db'] ?? '');
            if ($pattern !== '' && !in_array($pattern, $accounts[$key]['db_patterns'], true)) {
                $accounts[$key]['db_patterns'][] = $pattern;
            }
            foreach ($allCheckCols as $col) {
                if (isset($dbCols[$col]) && ($row[$col] ?? 'N') === 'Y') {
                    $label = str_replace('_priv', '', $col);
                    if (!in_array($label, $accounts[$key]['db_privs'], true)) {
                        $accounts[$key]['db_privs'][] = $label;
                    }
                }
            }
            foreach ($displayCols as $col) {
                if (($row[$col] ?? 'N') === 'Y') {
                    $accounts[$key][$col] = 'Y';
                    $prev = $accounts[$key]['priv_sources'][$col];
                    $accounts[$key]['priv_sources'][$col] = ($prev === 'global' || $prev === 'both') ? 'both' : 'direct';
                }
            }
        }

        // 3. Table-level privileges from mysql.tables_priv
        try {
            $tblStmt = $this->pdo->prepare('SELECT User, Host, Table_name, Table_priv FROM mysql.tables_priv WHERE Db = :db ORDER BY User, Host, Table_name');
            $tblStmt->execute([':db' => $database]);
            foreach ($tblStmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                $privStr = trim((string) ($row['Table_priv'] ?? ''));
                if ($privStr === '') {
                    continue;
                }
                $key = $initAccount((string) ($row['User'] ?? ''), (string) ($row['Host'] ?? ''));
                $accounts[$key]['has_table'] = true;
                $accounts[$key]['table_privs'][] = [
                    'table' => (string) ($row['Table_name'] ?? ''),
                    'privs' => $privStr,
                ];
            }
        } catch (\Throwable $e) {
            throw new \RuntimeException('Insufficient privileges to read MariaDB table grant table (mysql.tables_priv): ' . $e->getMessage(), 0, $e);
        }

        // 4. Column-level privileges from mysql.columns_priv
        try {
            $colStmt = $this->pdo->prepare('SELECT User, Host, Table_name, Column_name, Column_priv FROM mysql.columns_priv WHERE Db = :db ORDER BY User, Host, Table_name, Column_name');
            $colStmt->execute([':db' => $database]);
            foreach ($colStmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                $privStr = trim((string) ($row['Column_priv'] ?? ''));
                if ($privStr === '') {
                    continue;
                }
                $key = $initAccount((string) ($row['User'] ?? ''), (string) ($row['Host'] ?? ''));
                $accounts[$key]['has_column'] = true;
                $accounts[$key]['column_privs'][] = [
                    'table' => (string) ($row['Table_name'] ?? ''),
                    'column' => (string) ($row['Column_name'] ?? ''),
                    'privs' => $privStr,
                ];
            }
        } catch (\Throwable $e) {
            throw new \RuntimeException('Insufficient privileges to read MariaDB column grant table (mysql.columns_priv): ' . $e->getMessage(), 0, $e);
        }

        // 5. Routine-level privileges from mysql.procs_priv
        try {
            $procStmt = $this->pdo->prepare('SELECT User, Host, Routine_name, Routine_type, Proc_priv FROM mysql.procs_priv WHERE Db = :db ORDER BY User, Host, Routine_name');
            $procStmt->execute([':db' => $database]);
            foreach ($procStmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                $privStr = trim((string) ($row['Proc_priv'] ?? ''));
                if ($privStr === '') {
                    continue;
                }
                $key = $initAccount((string) ($row['User'] ?? ''), (string) ($row['Host'] ?? ''));
                $accounts[$key]['has_routine'] = true;
                $accounts[$key]['routine_privs'][] = [
                    'routine' => (string) ($row['Routine_name'] ?? ''),
                    'type' => (string) ($row['Routine_type'] ?? ''),
                    'privs' => $privStr,
                ];
            }
        } catch (\Throwable $e) {
            throw new \RuntimeException('Insufficient privileges to read MariaDB routine grant table (mysql.procs_priv): ' . $e->getMessage(), 0, $e);
        }

        $result = array_values($accounts);
        usort($result, static function (array $a, array $b): int {
            $cmp = strcmp($a['grantee'], $b['grantee']);
            return $cmp !== 0 ? $cmp : strcmp($a['host'], $b['host']);
        });
        return $result;
    }

    public function grantPrivileges(string $identifier, array $privileges, string $scope = 'global', string $target = '*', ?string $table = null): void
    {
        [$user, $host] = $this->parseIdentifier($identifier);
        [$privSql, $withGrant] = $this->buildPrivilegeList($privileges);
        $onSql = $this->buildOnClause($scope, $target, $table);
        $sql = "GRANT {$privSql} ON {$onSql} TO " . $this->quoteAccount($user, $host) . ($withGrant ? ' WITH GRANT OPTION' : '');
        $this->pdo->exec($sql);
    }

    public function revokePrivileges(string $identifier, array $privileges, string $scope = 'global', string $target = '*', ?string $table = null): void
    {
        [$user, $host] = $this->parseIdentifier($identifier);
        [$privSql, $withGrant] = $this->buildPrivilegeList($privileges);
        $onSql = $this->buildOnClause($scope, $target, $table);
        $sql = "REVOKE {$privSql} ON {$onSql} FROM " . $this->quoteAccount($user, $host);
        $this->pdo->exec($sql);
        if ($withGrant) {
            $this->pdo->exec("REVOKE GRANT OPTION ON {$onSql} FROM " . $this->quoteAccount($user, $host));
        }
    }

    public function previewUserSql(string $action, array $spec): string
    {
        $user = trim((string) ($spec['username'] ?? 'user'));
        $host = trim((string) ($spec['host'] ?? 'localhost')) ?: 'localhost';
        $account = $this->quoteAccount($user, $host);

        return match ($action) {
            'create' => "CREATE USER {$account}" . (!empty($spec['password']) ? " IDENTIFIED BY '***'" : '') . (!empty($spec['locked']) ? ' ACCOUNT LOCK' : ' ACCOUNT UNLOCK') . ';',
            'modify' => "ALTER USER {$account}" . (!empty($spec['password']) ? " IDENTIFIED BY '***'" : '') . (!empty($spec['locked']) ? ' ACCOUNT LOCK' : ' ACCOUNT UNLOCK') . ';',
            'drop' => "DROP USER {$account};",
            'grant' => "GRANT " . implode(', ', $spec['privileges'] ?? ['SELECT']) . " ON " . $this->buildOnClause((string) ($spec['scope'] ?? 'global'), (string) ($spec['target'] ?? '*'), $spec['table'] ?? null) . " TO {$account};",
            default => '',
        };
    }

    public function getServerStatus(): array
    {
        $status = [];
        foreach ($this->pdo->query("SHOW GLOBAL STATUS WHERE Variable_name IN ('Uptime','Threads_connected','Questions','Slow_queries')")->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $status[$row['Variable_name']] = $row['Value'];
        }
        $maxConn = $this->pdo->query("SHOW VARIABLES LIKE 'max_connections'")->fetch(\PDO::FETCH_ASSOC);
        $status['max_connections'] = $maxConn['Value'] ?? '';
        $status['current_user'] = (string) $this->pdo->query('SELECT CURRENT_USER()')->fetchColumn();
        $status['version'] = (string) $this->pdo->query('SELECT VERSION()')->fetchColumn();
        return $status;
    }

    public function getServerVariables(string $filter = ''): array
    {
        $rows = $this->pdo->query('SHOW GLOBAL VARIABLES')->fetchAll(\PDO::FETCH_ASSOC);
        $filterLower = mb_strtolower(trim($filter));
        $out = [];
        foreach ($rows as $row) {
            $name = (string) ($row['Variable_name'] ?? '');
            if ($filterLower !== '' && !str_contains(mb_strtolower($name), $filterLower)) {
                continue;
            }
            $out[] = ['name' => $name, 'value' => (string) ($row['Value'] ?? ''), 'description' => ''];
        }
        return $out;
    }

    public function getProcessList(): array
    {
        return $this->pdo->query('SHOW FULL PROCESSLIST')->fetchAll(\PDO::FETCH_ASSOC);
    }

    private function quoteAccount(string $user, string $host): string
    {
        return $this->pdo->quote($user) . '@' . $this->pdo->quote($host);
    }

    /** @return array{0:string,1:string} */
    private function parseIdentifier(string $identifier): array
    {
        $pos = strrpos($identifier, '@');
        if ($pos === false) {
            return [$identifier, 'localhost'];
        }
        return [substr($identifier, 0, $pos), substr($identifier, $pos + 1)];
    }

    private function quoteIdent(string $ident): string
    {
        return '`' . str_replace('`', '``', $ident) . '`';
    }

    /** @return array{0:string,1:bool} */
    private function buildPrivilegeList(array $privileges): array
    {
        $withGrant = false;
        $valid = [];
        foreach ($privileges as $p) {
            $up = strtoupper(trim((string) $p));
            if ($up === 'GRANT OPTION') {
                $withGrant = true;
                continue;
            }
            if ($up === 'ALL' || $up === 'ALL PRIVILEGES') {
                $valid = ['ALL PRIVILEGES'];
                break;
            }
            if (in_array($up, self::ALLOWED_PRIVILEGES, true)) {
                $valid[] = $up;
            }
        }
        if (empty($valid)) {
            throw new \InvalidArgumentException('At least one valid privilege is required.');
        }
        return [implode(', ', $valid), $withGrant];
    }

    private function buildOnClause(string $scope, string $target, ?string $table): string
    {
        if ($scope === 'global' || $target === '*') {
            return '*.*';
        }
        $qDb = $this->quoteIdent($target);
        if ($scope === 'table' && $table !== null && $table !== '') {
            return $qDb . '.' . $this->quoteIdent($table);
        }
        return $qDb . '.*';
    }
}
