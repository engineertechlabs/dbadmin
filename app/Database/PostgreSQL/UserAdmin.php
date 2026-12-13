<?php

declare(strict_types=1);

namespace App\Database\PostgreSQL;

/**
 * PostgreSQL role, privilege, membership, and server administration helper.
 */
final class UserAdmin
{
    private const ALLOWED_TABLE_PRIVS = ['SELECT', 'INSERT', 'UPDATE', 'DELETE', 'TRUNCATE', 'REFERENCES', 'TRIGGER'];
    private const ALLOWED_DB_PRIVS = ['CREATE', 'CONNECT', 'TEMPORARY'];

    public function __construct(private \PDO $pdo)
    {
    }

    public function listUsers(): array
    {
        $sql = <<<'SQL'
            SELECT
                r.rolname AS username,
                r.rolsuper,
                r.rolinherit,
                r.rolcreaterole,
                r.rolcreatedb,
                r.rolcanlogin,
                r.rolreplication,
                r.rolconnlimit,
                r.rolvaliduntil,
                ARRAY(
                    SELECT b.rolname
                    FROM pg_catalog.pg_auth_members m
                    JOIN pg_catalog.pg_roles b ON m.roleid = b.oid
                    WHERE m.member = r.oid
                    ORDER BY b.rolname
                ) AS member_of_raw
            FROM pg_catalog.pg_roles r
            WHERE r.rolname NOT LIKE 'pg_%'
            ORDER BY r.rolname
        SQL;
        $rows = $this->pdo->query($sql)->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            $raw = trim((string) ($row['member_of_raw'] ?? '{}'), '{}');
            $row['member_of'] = $raw === '' ? [] : explode(',', $raw);
        }
        unset($row);
        return $rows;
    }

    public function createUser(array $spec): void
    {
        $name = trim((string) ($spec['username'] ?? ''));
        if ($name === '') {
            throw new \InvalidArgumentException('Role name is required.');
        }
        $opts = $this->buildRoleOptions($spec, true);
        $this->pdo->exec('CREATE ROLE ' . $this->quoteIdent($name) . ' WITH ' . implode(' ', $opts));
    }

    public function modifyUser(string $identifier, array $spec): void
    {
        $opts = $this->buildRoleOptions($spec, false);
        if (empty($opts)) {
            return;
        }
        $this->pdo->exec('ALTER ROLE ' . $this->quoteIdent($identifier) . ' WITH ' . implode(' ', $opts));
    }

    public function dropUser(string $identifier): void
    {
        // Check for owned databases or shared dependencies before dropping (never auto-CASCADE)
        $stmtDb = $this->pdo->prepare(
            'SELECT datname FROM pg_catalog.pg_database d JOIN pg_catalog.pg_roles r ON r.oid = d.datdba WHERE r.rolname = :role'
        );
        $stmtDb->execute([':role' => $identifier]);
        $ownedDbs = $stmtDb->fetchAll(\PDO::FETCH_COLUMN);
        if (!empty($ownedDbs)) {
            throw new \RuntimeException(
                "Cannot drop role '{$identifier}': owns database(s): " . implode(', ', $ownedDbs) . '. Reassign ownership first.'
            );
        }

        $stmtDep = $this->pdo->prepare(
            'SELECT COUNT(*) FROM pg_catalog.pg_shdepend s JOIN pg_catalog.pg_roles r ON r.oid = s.refobjid WHERE r.rolname = :role'
        );
        $stmtDep->execute([':role' => $identifier]);
        $depCount = (int) $stmtDep->fetchColumn();
        if ($depCount > 0) {
            throw new \RuntimeException(
                "Cannot drop role '{$identifier}': {$depCount} dependent object/privilege reference(s) exist. Reassign or revoke owned objects first."
            );
        }

        $this->pdo->exec('DROP ROLE ' . $this->quoteIdent($identifier));
    }

    public function getUserPrivileges(string $identifier, ?string $database = null): array
    {
        $currentDb = (string) $this->pdo->query('SELECT current_database()')->fetchColumn();

        // 1. Database-level ownership & privileges across all non-template databases on the server
        $stmtDb = $this->pdo->prepare(<<<'SQL'
            SELECT
                d.datname AS database_name,
                pg_catalog.pg_get_userbyid(d.datdba) AS owner,
                (pg_catalog.pg_get_userbyid(d.datdba) = :role) AS is_owner,
                COALESCE((
                    SELECT bool_or(acl.grantee = r.oid)
                    FROM unnest(COALESCE(d.datacl, ARRAY[]::aclitem[])) AS item,
                         aclexplode(ARRAY[item]) AS acl
                ), false) AS has_direct_acl,
                pg_catalog.has_database_privilege(:role, d.datname, 'CONNECT') AS can_connect,
                pg_catalog.has_database_privilege(:role, d.datname, 'CREATE') AS can_create,
                pg_catalog.has_database_privilege(:role, d.datname, 'TEMP') AS can_temp
            FROM pg_catalog.pg_database d
            CROSS JOIN (SELECT oid FROM pg_catalog.pg_roles WHERE rolname = :role) r
            WHERE d.datistemplate = false
            ORDER BY d.datname
        SQL);
        $stmtDb->execute([':role' => $identifier]);
        $dbGrants = $stmtDb->fetchAll(\PDO::FETCH_ASSOC);

        // 2. Schema-level ownership & privileges in the connected database
        $stmtSch = $this->pdo->prepare(<<<'SQL'
            SELECT
                n.nspname AS schema_name,
                pg_catalog.pg_get_userbyid(n.nspowner) AS owner,
                (pg_catalog.pg_get_userbyid(n.nspowner) = :role) AS is_owner,
                pg_catalog.has_schema_privilege(:role, n.nspname, 'USAGE') AS can_usage,
                pg_catalog.has_schema_privilege(:role, n.nspname, 'CREATE') AS can_create
            FROM pg_catalog.pg_namespace n
            WHERE n.nspname NOT LIKE 'pg_%'
              AND n.nspname <> 'information_schema'
            ORDER BY n.nspname
        SQL);
        $stmtSch->execute([':role' => $identifier]);
        $schemaGrants = $stmtSch->fetchAll(\PDO::FETCH_ASSOC);

        // 3. Owned tables/views/sequences in the connected database
        $stmtOwned = $this->pdo->prepare(<<<'SQL'
            SELECT
                n.nspname AS table_schema,
                c.relname AS table_name,
                CASE c.relkind
                    WHEN 'v' THEN 'VIEW'
                    WHEN 'm' THEN 'MATVIEW'
                    WHEN 'S' THEN 'SEQUENCE'
                    ELSE 'TABLE'
                END AS object_type
            FROM pg_catalog.pg_class c
            JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace
            WHERE n.nspname NOT LIKE 'pg_%'
              AND n.nspname <> 'information_schema'
              AND c.relkind IN ('r', 'p', 'v', 'm', 'S')
              AND pg_catalog.pg_get_userbyid(c.relowner) = :role
            ORDER BY n.nspname, c.relname
        SQL);
        $stmtOwned->execute([':role' => $identifier]);
        $ownedObjects = $stmtOwned->fetchAll(\PDO::FETCH_ASSOC);

        // 4. Explicit table grants (and effective table privileges) in the connected database
        $stmt = $this->pdo->prepare(<<<'SQL'
            SELECT table_schema, table_name, privilege_type, is_grantable
            FROM information_schema.role_table_grants
            WHERE grantee = :role
            ORDER BY table_schema, table_name, privilege_type
        SQL);
        $stmt->execute([':role' => $identifier]);
        $tableGrants = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        // 5. Role memberships
        $stmtMem = $this->pdo->prepare(<<<'SQL'
            SELECT b.rolname
            FROM pg_catalog.pg_auth_members m
            JOIN pg_catalog.pg_roles r ON r.oid = m.member
            JOIN pg_catalog.pg_roles b ON b.oid = m.roleid
            WHERE r.rolname = :role
            ORDER BY b.rolname
        SQL);
        $stmtMem->execute([':role' => $identifier]);
        $memberships = $stmtMem->fetchAll(\PDO::FETCH_COLUMN);

        return [
            'role' => $identifier,
            'current_database' => $currentDb,
            'database_grants' => $dbGrants,
            'schema_grants' => $schemaGrants,
            'owned_objects' => $ownedObjects,
            'memberships' => $memberships,
            'table_grants' => $tableGrants,
        ];
    }

    public function grantPrivileges(string $identifier, array $privileges, string $scope = 'database', string $target = 'postgres', ?string $table = null): void
    {
        $qRole = $this->quoteIdent($identifier);
        if ($scope === 'table' && $table !== null && $table !== '') {
            $privs = $this->filterPrivs($privileges, self::ALLOWED_TABLE_PRIVS);
            $schema = str_contains($table, '.') ? explode('.', $table, 2)[0] : 'public';
            $tbl = str_contains($table, '.') ? explode('.', $table, 2)[1] : $table;
            $qObj = $this->quoteIdent($schema) . '.' . $this->quoteIdent($tbl);
            $this->pdo->exec("GRANT {$privs} ON TABLE {$qObj} TO {$qRole}");
            return;
        }
        $privs = $this->filterPrivs($privileges, self::ALLOWED_DB_PRIVS);
        $this->pdo->exec("GRANT {$privs} ON DATABASE " . $this->quoteIdent($target) . " TO {$qRole}");
    }

    public function revokePrivileges(string $identifier, array $privileges, string $scope = 'database', string $target = 'postgres', ?string $table = null): void
    {
        $qRole = $this->quoteIdent($identifier);
        if ($scope === 'table' && $table !== null && $table !== '') {
            $privs = $this->filterPrivs($privileges, self::ALLOWED_TABLE_PRIVS);
            $schema = str_contains($table, '.') ? explode('.', $table, 2)[0] : 'public';
            $tbl = str_contains($table, '.') ? explode('.', $table, 2)[1] : $table;
            $qObj = $this->quoteIdent($schema) . '.' . $this->quoteIdent($tbl);
            $this->pdo->exec("REVOKE {$privs} ON TABLE {$qObj} FROM {$qRole}");
            return;
        }
        $privs = $this->filterPrivs($privileges, self::ALLOWED_DB_PRIVS);
        $this->pdo->exec("REVOKE {$privs} ON DATABASE " . $this->quoteIdent($target) . " FROM {$qRole}");
    }

    public function manageRoleMembership(string $role, string $member, string $action = 'grant'): void
    {
        $qRole = $this->quoteIdent($role);
        $qMember = $this->quoteIdent($member);
        if (strtolower($action) === 'revoke') {
            $this->pdo->exec("REVOKE {$qRole} FROM {$qMember}");
        } else {
            $this->pdo->exec("GRANT {$qRole} TO {$qMember}");
        }
    }

    public function previewUserSql(string $action, array $spec): string
    {
        $name = $this->quoteIdent(trim((string) ($spec['username'] ?? 'role')));
        return match ($action) {
            'create' => "CREATE ROLE {$name} WITH " . (!empty($spec['login']) ? 'LOGIN' : 'NOLOGIN') . (!empty($spec['password']) ? " PASSWORD '***'" : '') . ';',
            'modify' => "ALTER ROLE {$name} WITH ...;",
            'drop' => "DROP ROLE {$name};",
            default => '',
        };
    }

    public function getServerStatus(): array
    {
        $active = (int) $this->pdo->query("SELECT COUNT(*) FROM pg_stat_activity WHERE state = 'active'")->fetchColumn();
        $totalConn = (int) $this->pdo->query('SELECT COUNT(*) FROM pg_stat_activity')->fetchColumn();
        $maxConn = (string) $this->pdo->query('SHOW max_connections')->fetchColumn();
        $uptime = (string) $this->pdo->query("SELECT date_trunc('second', now() - pg_postmaster_start_time())::text")->fetchColumn();
        return [
            'version' => (string) $this->pdo->query('SHOW server_version')->fetchColumn(),
            'current_user' => (string) $this->pdo->query('SELECT current_user')->fetchColumn(),
            'current_database' => (string) $this->pdo->query('SELECT current_database()')->fetchColumn(),
            'Threads_connected' => $totalConn . ' (' . $active . ' active)',
            'max_connections' => $maxConn,
            'Uptime' => $uptime,
        ];
    }

    public function getServerVariables(string $filter = ''): array
    {
        $stmt = $this->pdo->query('SELECT name, setting AS value, short_desc AS description FROM pg_catalog.pg_settings ORDER BY name');
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        $filterLower = mb_strtolower(trim($filter));
        if ($filterLower === '') {
            return $rows;
        }
        return array_values(array_filter(
            $rows,
            static fn (array $r): bool => str_contains(mb_strtolower((string) $r['name']), $filterLower)
        ));
    }

    public function getProcessList(): array
    {
        $sql = <<<'SQL'
            SELECT
                pid AS Id,
                usename AS User,
                datname AS db,
                COALESCE(client_addr::text, 'local') AS Host,
                state AS State,
                COALESCE(date_trunc('second', now() - query_start)::text, '') AS Time,
                left(query, 200) AS Info
            FROM pg_stat_activity
            WHERE datname IS NOT NULL
            ORDER BY pid
        SQL;
        return $this->pdo->query($sql)->fetchAll(\PDO::FETCH_ASSOC);
    }

    private function buildRoleOptions(array $spec, bool $isCreate): array
    {
        $opts = [];
        if (array_key_exists('login', $spec) || $isCreate) {
            $opts[] = !empty($spec['login']) ? 'LOGIN' : 'NOLOGIN';
        }
        if (array_key_exists('superuser', $spec) || $isCreate) {
            $opts[] = !empty($spec['superuser']) ? 'SUPERUSER' : 'NOSUPERUSER';
        }
        if (array_key_exists('createdb', $spec) || $isCreate) {
            $opts[] = !empty($spec['createdb']) ? 'CREATEDB' : 'NOCREATEDB';
        }
        if (array_key_exists('createrole', $spec) || $isCreate) {
            $opts[] = !empty($spec['createrole']) ? 'CREATEROLE' : 'NOCREATEROLE';
        }
        if (array_key_exists('replication', $spec) || $isCreate) {
            $opts[] = !empty($spec['replication']) ? 'REPLICATION' : 'NOREPLICATION';
        }
        if (array_key_exists('inherit', $spec)) {
            $opts[] = !empty($spec['inherit']) ? 'INHERIT' : 'NOINHERIT';
        }
        if (isset($spec['conn_limit']) && $spec['conn_limit'] !== '') {
            $opts[] = 'CONNECTION LIMIT ' . (int) $spec['conn_limit'];
        }
        if (!empty($spec['password'])) {
            $opts[] = 'PASSWORD ' . $this->pdo->quote((string) $spec['password']);
        }
        return $opts;
    }

    private function filterPrivs(array $privileges, array $allowed): string
    {
        $valid = [];
        foreach ($privileges as $p) {
            $up = strtoupper(trim((string) $p));
            if ($up === 'ALL' || $up === 'ALL PRIVILEGES') {
                return 'ALL PRIVILEGES';
            }
            if (in_array($up, $allowed, true)) {
                $valid[] = $up;
            }
        }
        if (empty($valid)) {
            throw new \InvalidArgumentException('At least one valid privilege is required.');
        }
        return implode(', ', $valid);
    }

    private function quoteIdent(string $ident): string
    {
        return '"' . str_replace('"', '""', $ident) . '"';
    }
}
