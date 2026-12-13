<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\AppUserService;
use App\Services\AuditLogService;

/**
 * Manages MariaDB user accounts and PostgreSQL roles & privileges.
 */
final class UserController extends BaseController
{
    public function index(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $driver = $this->requireDriver($ctx['serverId']);
        if ($driver instanceof Response) {
            return $driver;
        }
        if ($err = $this->requireRole($request, $this->url('/', ['server' => $ctx['serverId']]), AppUserService::ROLE_ADMIN)) {
            return $err;
        }

        $search = trim((string) $request->query('search', ''));
        $users = [];
        $error = null;
        try {
            $users = $driver->listUsers();
            if ($search !== '') {
                $q = mb_strtolower($search);
                $users = array_values(array_filter(
                    $users,
                    static fn (array $u): bool => str_contains(mb_strtolower((string) ($u['username'] ?? '')), $q)
                        || str_contains(mb_strtolower((string) ($u['host'] ?? '')), $q)
                ));
            }
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }

        return $this->renderPage('server/users', [
            'title' => 'User Accounts',
            'users' => $users,
            'search' => $search,
            'error' => $error,
            'driverName' => $driver->getDriverName(),
            'databases' => $driver->listDatabases(),
        ], $ctx, 'users', 'server');
    }

    public function create(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/users', ['server' => $ctx['serverId']]);
        if ($err = $this->verifyCsrfOrRedirect($request, $redirect)) {
            return $err;
        }
        if ($err = $this->requireRole($request, $redirect, AppUserService::ROLE_ADMIN)) {
            return $err;
        }
        $driver = $this->requireDriver($ctx['serverId']);
        if ($driver instanceof Response) {
            return $driver;
        }

        $password = (string) $request->post('password', '');
        $confirm = (string) $request->post('password_confirm', '');
        if ($password !== $confirm) {
            $this->flash('danger', 'Passwords do not match.');
            return Response::redirect($redirect);
        }
        if ($password !== '' && strlen($password) < 8) {
            $this->flash('danger', 'Password must be at least 8 characters.');
            return Response::redirect($redirect);
        }

        $username = trim((string) $request->post('username', ''));
        $spec = [
            'username' => $username,
            'host' => trim((string) $request->post('host', 'localhost')),
            'password' => $password,
            'locked' => (bool) $request->post('locked', false),
            'login' => (bool) $request->post('login', false),
            'superuser' => (bool) $request->post('superuser', false),
            'createdb' => (bool) $request->post('createdb', false),
            'createrole' => (bool) $request->post('createrole', false),
            'replication' => (bool) $request->post('replication', false),
            'inherit' => (bool) $request->post('inherit', true),
            'conn_limit' => trim((string) $request->post('conn_limit', '')),
        ];

        try {
            $driver->createUser($spec);
            $acct = $driver->getDriverName() === 'pgsql' ? $username : ($username . '@' . ($spec['host'] ?: 'localhost'));
            (new AuditLogService($this->config['paths']['logs']))->log($ctx['serverId'], '', 'create_db_user', $acct);
            $this->flash('success', "Account '{$acct}' created.");
        } catch (\Throwable $e) {
            $this->flash('danger', 'Create account failed: ' . $e->getMessage());
        }

        return Response::redirect($redirect);
    }

    public function edit(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/users', ['server' => $ctx['serverId']]);
        if ($err = $this->requireRole($request, $redirect, AppUserService::ROLE_ADMIN)) {
            return $err;
        }
        $targetDb = $ctx['database'] !== '' ? $ctx['database'] : null;
        $driver = $this->requireDriver($ctx['serverId'], $targetDb);
        if ($driver instanceof Response) {
            return $driver;
        }

        $account = trim((string) $request->query('account', ''));
        if ($account === '') {
            return Response::redirect($redirect);
        }

        try {
            $privs = $driver->getUserPrivileges($account, $targetDb);
            $allUsers = $driver->listUsers();
            $accountInfo = null;
            foreach ($allUsers as $u) {
                $id = $driver->getDriverName() === 'pgsql' ? $u['username'] : ($u['username'] . '@' . $u['host']);
                if ($id === $account) {
                    $accountInfo = $u;
                    break;
                }
            }
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
            return Response::redirect($redirect);
        }

        return $this->renderPage('server/user_edit', [
            'title' => 'Edit Privileges: ' . $account,
            'account' => $account,
            'accountInfo' => $accountInfo,
            'privs' => $privs,
            'allUsers' => $allUsers,
            'databases' => $driver->listDatabases(),
            'currentDb' => $ctx['database'],
            'driverName' => $driver->getDriverName(),
        ], $ctx, 'users', 'server');
    }

    public function modify(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $account = trim((string) $request->post('account', ''));
        $redirect = $this->url('/users/edit', array_filter([
            'server' => $ctx['serverId'],
            'db' => $ctx['database'],
            'account' => $account,
        ], static fn ($v) => $v !== ''));
        if ($err = $this->verifyCsrfOrRedirect($request, $redirect)) {
            return $err;
        }
        if ($err = $this->requireRole($request, $redirect, AppUserService::ROLE_ADMIN)) {
            return $err;
        }
        $driver = $this->requireDriver($ctx['serverId']);
        if ($driver instanceof Response) {
            return $driver;
        }

        $password = (string) $request->post('password', '');
        $confirm = (string) $request->post('password_confirm', '');
        if ($password !== '' && $password !== $confirm) {
            $this->flash('danger', 'Passwords do not match.');
            return Response::redirect($redirect);
        }
        if ($password !== '' && strlen($password) < 8) {
            $this->flash('danger', 'Password must be at least 8 characters.');
            return Response::redirect($redirect);
        }

        $spec = ['password' => $password];
        if ($driver->getDriverName() === 'pgsql') {
            $spec['login'] = (bool) $request->post('login', false);
            $spec['superuser'] = (bool) $request->post('superuser', false);
            $spec['createdb'] = (bool) $request->post('createdb', false);
            $spec['createrole'] = (bool) $request->post('createrole', false);
            $spec['replication'] = (bool) $request->post('replication', false);
            $spec['inherit'] = (bool) $request->post('inherit', false);
            $spec['conn_limit'] = trim((string) $request->post('conn_limit', ''));
        } else {
            $spec['locked'] = (bool) $request->post('locked', false);
        }

        try {
            $driver->modifyUser($account, $spec);
            (new AuditLogService($this->config['paths']['logs']))->log($ctx['serverId'], '', 'modify_db_user', $account);
            $this->flash('success', "Account '{$account}' updated.");
        } catch (\Throwable $e) {
            $this->flash('danger', 'Update failed: ' . $e->getMessage());
        }
        return Response::redirect($redirect);
    }

    public function drop(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/users', ['server' => $ctx['serverId']]);
        if ($err = $this->verifyCsrfOrRedirect($request, $redirect)) {
            return $err;
        }
        if ($err = $this->requireRole($request, $redirect, AppUserService::ROLE_ADMIN)) {
            return $err;
        }
        $driver = $this->requireDriver($ctx['serverId']);
        if ($driver instanceof Response) {
            return $driver;
        }

        $account = trim((string) $request->post('account', ''));
        try {
            $driver->dropUser($account);
            (new AuditLogService($this->config['paths']['logs']))->log($ctx['serverId'], '', 'drop_db_user', $account);
            $this->flash('success', "Account '{$account}' dropped.");
        } catch (\Throwable $e) {
            $this->flash('danger', 'Drop account failed: ' . $e->getMessage());
        }
        return Response::redirect($redirect);
    }

    public function updatePrivileges(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $account = trim((string) $request->post('account', ''));
        $scope = (string) $request->post('scope', 'database');
        $target = trim((string) $request->post('target', '*'));
        $redirectDb = $ctx['database'] !== '' ? $ctx['database'] : ($target !== '*' ? $target : '');
        $redirect = $this->url('/users/edit', array_filter([
            'server' => $ctx['serverId'],
            'db' => $redirectDb,
            'account' => $account,
        ], static fn ($v) => $v !== ''));
        if ($err = $this->verifyCsrfOrRedirect($request, $redirect)) {
            return $err;
        }
        if ($err = $this->requireRole($request, $redirect, AppUserService::ROLE_ADMIN)) {
            return $err;
        }
        $connectDb = ($scope === 'table' && $target !== '' && $target !== '*')
            ? $target
            : ($ctx['database'] !== '' ? $ctx['database'] : null);
        $driver = $this->requireDriver($ctx['serverId'], $connectDb);
        if ($driver instanceof Response) {
            return $driver;
        }

        $mode = (string) $request->post('priv_action', 'grant');
        $privileges = (array) $request->post('privileges', []);
        $table = trim((string) $request->post('table_name', ''));

        try {
            if ($mode === 'revoke') {
                $driver->revokePrivileges($account, $privileges, $scope, $target, $table ?: null);
                $this->flash('success', 'Privileges revoked.');
            } else {
                $driver->grantPrivileges($account, $privileges, $scope, $target, $table ?: null);
                $this->flash('success', 'Privileges granted.');
            }
            (new AuditLogService($this->config['paths']['logs']))->log($ctx['serverId'], $target, $mode . '_privs', $account);
        } catch (\Throwable $e) {
            $this->flash('danger', 'Privilege update failed: ' . $e->getMessage());
        }
        return Response::redirect($redirect);
    }

    public function membership(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $account = trim((string) $request->post('account', ''));
        $redirect = $this->url('/users/edit', array_filter([
            'server' => $ctx['serverId'],
            'db' => $ctx['database'],
            'account' => $account,
        ], static fn ($v) => $v !== ''));
        if ($err = $this->verifyCsrfOrRedirect($request, $redirect)) {
            return $err;
        }
        if ($err = $this->requireRole($request, $redirect, AppUserService::ROLE_ADMIN)) {
            return $err;
        }
        $driver = $this->requireDriver($ctx['serverId']);
        if ($driver instanceof Response) {
            return $driver;
        }

        $role = trim((string) $request->post('target_role', ''));
        $action = (string) $request->post('mem_action', 'grant');
        try {
            $driver->manageRoleMembership($role, $account, $action);
            $this->flash('success', "Role membership updated ({$action} {$role}).");
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }
        return Response::redirect($redirect);
    }
}
