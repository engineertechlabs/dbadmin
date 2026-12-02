<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;

/**
 * Handles server overview, database listing, creation, dropping, and renaming.
 */
final class ServerController extends BaseController
{
    public function index(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $driver = $this->requireDriver($ctx['serverId']);
        if ($driver instanceof Response) {
            return $driver;
        }

        $databases = [];
        $version = '';
        try {
            $databases = $driver->listDatabases();
            $version = $driver->getServerVersion();
        } catch (\Throwable $e) {
            $this->flash('danger', 'Failed to query server metadata: ' . $e->getMessage());
        }

        return $this->renderPage('server/index', [
            'title' => $ctx['serverConfig']['name'] ?? 'Server',
            'databases' => $databases,
            'serverVersion' => $version,
            'driverName' => $driver->getDriverName(),
            'supportsSchemas' => $driver->supportsSchemas(),
        ], $ctx, 'databases', 'server');
    }

    public function navTreeAjax(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $filter = (string) $request->query('filter', '');
        $tree = $this->navService->buildTree($ctx['serverId'], $ctx['database'], $ctx['schema'], $filter);
        $html = $this->view->render('partials/nav_tree', [
            'baseUrl' => $this->baseUrl(),
            'navTree' => $tree,
            'ctx' => $ctx,
        ]);
        return Response::json(['ok' => true, 'html' => $html]);
    }

    public function navChildrenAjax(Request $request): Response
    {
        $serverId = (string) $request->query('server', '');
        $database = (string) $request->query('db', '');
        $schema = (string) $request->query('schema', '');
        if ($serverId === '' || $database === '') {
            return Response::json(['ok' => false, 'error' => 'Server and database are required.'], 400);
        }

        try {
            $children = $this->navService->getNodeChildren($serverId, $database, $schema);
            $html = $this->view->render('partials/nav_children', [
                'baseUrl' => $this->baseUrl(),
                'serverId' => $serverId,
                'database' => $database,
                'children' => $children,
                'ctx' => ['table' => (string) $request->query('table', '')],
            ]);
            return Response::json(['ok' => true, 'html' => $html]);
        } catch (\Throwable $e) {
            return Response::json(['ok' => false, 'error' => $e->getMessage()], 500);
        }
    }

    public function createDatabase(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $fallback = $this->url('/', ['server' => $ctx['serverId']]);
        if ($err = $this->verifyCsrfOrRedirect($request, $fallback)) {
            return $err;
        }
        if ($err = $this->requireRole($request, $fallback, \App\Services\AppUserService::ROLE_ADMIN, \App\Services\AppUserService::ROLE_OPERATOR)) {
            return $err;
        }
        $driver = $this->requireDriver($ctx['serverId']);
        if ($driver instanceof Response) {
            return $driver;
        }

        $name = trim((string) $request->post('db_name', ''));
        $encoding = trim((string) $request->post('encoding', ''));
        $collation = trim((string) $request->post('collation', ''));
        if ($name === '') {
            $this->flash('danger', 'Database name is required.');
            return Response::redirect($this->url('/', ['server' => $ctx['serverId']]));
        }

        try {
            $driver->createDatabase($name, ['encoding' => $encoding, 'collation' => $collation]);
            $this->flash('success', "Database '{$name}' created.");
        } catch (\Throwable $e) {
            $this->flash('danger', 'Failed to create database: ' . $e->getMessage());
        }

        return Response::redirect($this->url('/', ['server' => $ctx['serverId']]));
    }

    public function dropDatabase(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $fallback = $this->url('/', ['server' => $ctx['serverId']]);
        if ($err = $this->verifyCsrfOrRedirect($request, $fallback)) {
            return $err;
        }
        if ($err = $this->requireRole($request, $fallback, \App\Services\AppUserService::ROLE_ADMIN)) {
            return $err;
        }
        $driver = $this->requireDriver($ctx['serverId']);
        if ($driver instanceof Response) {
            return $driver;
        }

        $name = trim((string) $request->post('db_name', ''));
        $protected = $this->config['protected_databases'][$driver->getDriverName()] ?? [];
        if ($name === '' || in_array($name, $protected, true)) {
            $this->flash('danger', 'Cannot drop protected or empty database.');
            return Response::redirect($this->url('/', ['server' => $ctx['serverId']]));
        }

        try {
            $driver->dropDatabase($name);
            $this->flash('success', "Database '{$name}' dropped.");
        } catch (\Throwable $e) {
            $this->flash('danger', 'Failed to drop database: ' . $e->getMessage());
        }

        return Response::redirect($this->url('/', ['server' => $ctx['serverId']]));
    }

    public function renameDatabase(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        if ($err = $this->verifyCsrfOrRedirect($request, $this->url('/', ['server' => $ctx['serverId']]))) {
            return $err;
        }
        $driver = $this->requireDriver($ctx['serverId']);
        if ($driver instanceof Response) {
            return $driver;
        }

        $oldName = trim((string) $request->post('old_name', ''));
        $newName = trim((string) $request->post('new_name', ''));
        try {
            $driver->renameDatabase($oldName, $newName);
            $this->flash('success', "Database '{$oldName}' renamed to '{$newName}'.");
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        return Response::redirect($this->url('/', ['server' => $ctx['serverId']]));
    }
}
