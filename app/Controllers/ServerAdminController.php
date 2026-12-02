<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\AppUserService;
use App\Services\AuditLogService;

/**
 * Handles Server Status, Server Variables, Process List, and Application RBAC users.
 */
final class ServerAdminController extends BaseController
{
    public function status(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $driver = $this->requireDriver($ctx['serverId']);
        if ($driver instanceof Response) {
            return $driver;
        }

        $overview = [];
        $error = null;
        try {
            $overview = $driver->getMonitoringOverview();
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }

        $refresh = (int) $request->query('refresh', 0);
        if (!in_array($refresh, [0, 5, 15, 30, 60], true)) {
            $refresh = 0;
        }

        return $this->renderPage('server/status', [
            'title' => 'Server Monitor & Status',
            'status' => $overview,
            'error' => $error,
            'refresh' => $refresh,
            'updatedAt' => date('Y-m-d H:i:s'),
            'driverName' => $driver->getDriverName(),
            'subTab' => 'overview',
        ], $ctx, 'status', 'server');
    }

    public function variables(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $driver = $this->requireDriver($ctx['serverId']);
        if ($driver instanceof Response) {
            return $driver;
        }

        $filter = trim((string) $request->query('filter', ''));
        $variables = [];
        $error = null;
        try {
            $variables = $driver->getServerVariables($filter);
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }

        return $this->renderPage('server/variables', [
            'title' => 'Server Variables',
            'variables' => $variables,
            'filter' => $filter,
            'error' => $error,
        ], $ctx, 'variables', 'server');
    }

    public function processes(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $driver = $this->requireDriver($ctx['serverId']);
        if ($driver instanceof Response) {
            return $driver;
        }

        $filter = trim((string) $request->query('filter', ''));
        $sort = (string) $request->query('sort', '');
        $dir = (string) $request->query('dir', 'DESC');
        $limit = max(1, min(200, (int) $request->query('limit', 50)));
        $offset = max(0, (int) $request->query('offset', 0));

        $connData = ['rows' => [], 'total' => 0, 'limit' => $limit, 'offset' => $offset];
        $error = null;
        try {
            $connData = $driver->getConnectionsDetail([
                'filter' => $filter,
                'sort' => $sort,
                'dir' => $dir,
                'limit' => $limit,
                'offset' => $offset,
            ]);
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }

        return $this->renderPage('server/processes', [
            'title' => 'Connections & Processes',
            'processes' => $connData['rows'],
            'total' => $connData['total'],
            'limit' => $connData['limit'],
            'offset' => $connData['offset'],
            'filter' => $filter,
            'sort' => $sort,
            'dir' => $dir,
            'error' => $error,
            'updatedAt' => date('Y-m-d H:i:s'),
            'subTab' => 'processes',
        ], $ctx, 'processes', 'server');
    }

    public function monitorQueries(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $driver = $this->requireDriver($ctx['serverId']);
        if ($driver instanceof Response) {
            return $driver;
        }
        $stats = ['available' => false, 'reason' => 'Unavailable', 'rows' => []];
        try {
            $stats = $driver->getQueryStats();
        } catch (\Throwable $e) {
            $stats = ['available' => false, 'reason' => $e->getMessage(), 'rows' => []];
        }
        return $this->renderPage('server/monitor_queries', [
            'title' => 'Query Performance',
            'stats' => $stats,
            'updatedAt' => date('Y-m-d H:i:s'),
            'subTab' => 'queries',
        ], $ctx, 'status', 'server');
    }

    public function monitorStorage(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $driver = $this->requireDriver($ctx['serverId']);
        if ($driver instanceof Response) {
            return $driver;
        }
        $limit = max(1, min(200, (int) $request->query('limit', 50)));
        $offset = max(0, (int) $request->query('offset', 0));
        $storage = ['note' => '', 'databases' => [], 'tables' => [], 'total_tables' => 0, 'limit' => $limit, 'offset' => $offset];
        $error = null;
        try {
            $storage = $driver->getStorageAnalysis(['limit' => $limit, 'offset' => $offset]);
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }
        return $this->renderPage('server/monitor_storage', [
            'title' => 'Storage Analysis',
            'storage' => $storage,
            'error' => $error,
            'updatedAt' => date('Y-m-d H:i:s'),
            'subTab' => 'storage',
        ], $ctx, 'status', 'server');
    }

    public function monitorIndexes(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $driver = $this->requireDriver($ctx['serverId']);
        if ($driver instanceof Response) {
            return $driver;
        }
        $indexes = ['note' => '', 'rows' => []];
        $error = null;
        try {
            $indexes = $driver->getIndexDiagnostics();
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }
        return $this->renderPage('server/monitor_indexes', [
            'title' => 'Index Diagnostics',
            'indexes' => $indexes,
            'error' => $error,
            'driverName' => $driver->getDriverName(),
            'updatedAt' => date('Y-m-d H:i:s'),
            'subTab' => 'indexes',
        ], $ctx, 'status', 'server');
    }

    public function monitorLocks(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $driver = $this->requireDriver($ctx['serverId']);
        if ($driver instanceof Response) {
            return $driver;
        }
        $data = ['transactions' => [], 'locks' => [], 'note' => ''];
        $error = null;
        try {
            $data = $driver->getLocksAndTransactions();
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }
        return $this->renderPage('server/monitor_locks', [
            'title' => 'Locks & Transactions',
            'data' => $data,
            'error' => $error,
            'updatedAt' => date('Y-m-d H:i:s'),
            'subTab' => 'locks',
        ], $ctx, 'status', 'server');
    }

    public function appUsers(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $driver = $this->requireDriver($ctx['serverId']);
        if ($driver instanceof Response) {
            return $driver;
        }
        if ($err = $this->requireRole($request, $this->url('/', ['server' => $ctx['serverId']]), AppUserService::ROLE_ADMIN)) {
            return $err;
        }
        $svc = $this->appUserService();

        return $this->renderPage('server/app_users', [
            'title' => 'Application Access Control',
            'appUsers' => $svc->listAppUsers(),
            'currentRole' => $svc->getCurrentRole(),
        ], $ctx, 'app_users', 'server');
    }

    public function switchRole(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/app-users', ['server' => $ctx['serverId']]);
        if ($err = $this->verifyCsrfOrRedirect($request, $redirect)) {
            return $err;
        }
        $role = (string) $request->post('role', AppUserService::ROLE_ADMIN);
        try {
            $this->appUserService()->setCurrentRole($role);
            $this->flash('success', "Active application role set to '{$role}'.");
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }
        return Response::redirect($redirect);
    }

    public function saveAppUser(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/app-users', ['server' => $ctx['serverId']]);
        if ($err = $this->verifyCsrfOrRedirect($request, $redirect)) {
            return $err;
        }
        if ($err = $this->requireRole($request, $redirect, AppUserService::ROLE_ADMIN)) {
            return $err;
        }

        $username = trim((string) $request->post('username', ''));
        $role = (string) $request->post('role', AppUserService::ROLE_READONLY);
        $password = (string) $request->post('password', '');

        try {
            $this->appUserService()->saveAppUser($username, $role, $password, true);
            (new AuditLogService($this->config['paths']['logs']))->log('app', '', 'save_app_user', $username . ':' . $role);
            $this->flash('success', "Application user '{$username}' saved.");
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }
        return Response::redirect($redirect);
    }

    public function toggleAppUser(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/app-users', ['server' => $ctx['serverId']]);
        if ($err = $this->verifyCsrfOrRedirect($request, $redirect)) {
            return $err;
        }
        if ($err = $this->requireRole($request, $redirect, AppUserService::ROLE_ADMIN)) {
            return $err;
        }
        try {
            $this->appUserService()->toggleActive(trim((string) $request->post('username', '')));
            $this->flash('success', 'Application user status updated.');
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }
        return Response::redirect($redirect);
    }

    public function deleteAppUser(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/app-users', ['server' => $ctx['serverId']]);
        if ($err = $this->verifyCsrfOrRedirect($request, $redirect)) {
            return $err;
        }
        if ($err = $this->requireRole($request, $redirect, AppUserService::ROLE_ADMIN)) {
            return $err;
        }
        $this->appUserService()->deleteAppUser(trim((string) $request->post('username', '')));
        $this->flash('success', 'Application user removed.');
        return Response::redirect($redirect);
    }
}
