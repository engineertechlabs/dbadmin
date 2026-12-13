<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;

/**
 * Handles database-level overview, PostgreSQL schema management, and table creation.
 */
final class DatabaseController extends BaseController
{
    public function index(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        if ($ctx['database'] === '') {
            return Response::redirect($this->url('/', ['server' => $ctx['serverId']]));
        }

        try {
            $driver = $this->requireDriver($ctx['serverId'], $ctx['database']);
            if ($driver instanceof Response) {
                return $driver;
            }
            $schemas = $driver->supportsSchemas() ? $driver->listSchemas($ctx['database']) : [];
        } catch (\Throwable $e) {
            $this->flash('danger', 'Unable to open database \'' . $ctx['database'] . '\': ' . $e->getMessage());
            return Response::redirect($this->url('/', ['server' => $ctx['serverId']]));
        }
        $activeSchema = $driver->supportsSchemas() ? ($ctx['schema'] ?: 'public') : null;
        $ctx['schema'] = $activeSchema ?? '';

        $tables = $this->safeCall(fn () => $driver->listTables($ctx['database'], $activeSchema), [], 'tables');
        $views = $this->safeCall(fn () => $driver->listViews($ctx['database'], $activeSchema), [], 'views');
        $matviews = $driver->supportsSchemas() ? $this->safeCall(fn () => $driver->listMaterializedViews($ctx['database'], $activeSchema), [], 'materialized views') : [];
        $sequences = $driver->supportsSchemas() ? $this->safeCall(fn () => $driver->listSequences($ctx['database'], $activeSchema), [], 'sequences') : [];
        $functions = $this->safeCall(fn () => $driver->listFunctions($ctx['database'], $activeSchema), [], 'routines');
        $dbInfo = $this->safeCall(fn () => $driver->getDatabaseInfo($ctx['database']), [], 'database info');

        return $this->renderPage('database/index', [
            'title' => $ctx['database'],
            'dbInfo' => $dbInfo,
            'schemas' => $schemas,
            'tables' => $tables,
            'views' => $views,
            'matviews' => $matviews,
            'sequences' => $sequences,
            'functions' => $functions,
            'supportsSchemas' => $driver->supportsSchemas(),
            'driverName' => $driver->getDriverName(),
        ], $ctx, 'structure', 'database');
    }

    public function createSchema(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/database', ['server' => $ctx['serverId'], 'db' => $ctx['database']]);
        if ($err = $this->verifyCsrfOrRedirect($request, $redirect)) {
            return $err;
        }
        if ($err = $this->requireRole($request, $redirect, \App\Services\AppUserService::ROLE_ADMIN, \App\Services\AppUserService::ROLE_OPERATOR)) {
            return $err;
        }
        $driver = $this->requireDriver($ctx['serverId'], $ctx['database']);
        if ($driver instanceof Response) {
            return $driver;
        }

        $schema = trim((string) $request->post('schema_name', ''));
        try {
            $driver->createSchema($ctx['database'], $schema);
            $this->flash('success', "Schema '{$schema}' created.");
            $redirect = $this->url('/database', ['server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $schema]);
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }
        return Response::redirect($redirect);
    }

    public function dropSchema(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/database', ['server' => $ctx['serverId'], 'db' => $ctx['database']]);
        if ($err = $this->verifyCsrfOrRedirect($request, $redirect)) {
            return $err;
        }
        if ($err = $this->requireRole($request, $redirect, \App\Services\AppUserService::ROLE_ADMIN, \App\Services\AppUserService::ROLE_OPERATOR)) {
            return $err;
        }
        $driver = $this->requireDriver($ctx['serverId'], $ctx['database']);
        if ($driver instanceof Response) {
            return $driver;
        }

        $schema = trim((string) $request->post('schema_name', ''));
        $cascade = (bool) $request->post('cascade', false);
        try {
            $driver->dropSchema($ctx['database'], $schema, $cascade);
            $this->flash('success', "Schema '{$schema}' dropped.");
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }
        return Response::redirect($redirect);
    }

    public function renameSchema(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/database', ['server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema']]);
        if ($err = $this->verifyCsrfOrRedirect($request, $redirect)) {
            return $err;
        }
        if ($err = $this->requireRole($request, $redirect, \App\Services\AppUserService::ROLE_ADMIN, \App\Services\AppUserService::ROLE_OPERATOR)) {
            return $err;
        }
        $driver = $this->requireDriver($ctx['serverId'], $ctx['database']);
        if ($driver instanceof Response) {
            return $driver;
        }

        $oldSchema = trim((string) $request->post('old_schema', ''));
        $newSchema = trim((string) $request->post('new_schema', ''));
        try {
            $driver->renameSchema($ctx['database'], $oldSchema, $newSchema);
            $this->flash('success', "Schema '{$oldSchema}' renamed to '{$newSchema}'.");
            $redirect = $this->url('/database', ['server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $newSchema]);
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }
        return Response::redirect($redirect);
    }

    public function createTable(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/database', ['server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema']]);
        if ($err = $this->verifyCsrfOrRedirect($request, $redirect)) {
            return $err;
        }
        if ($err = $this->requireRole($request, $redirect, \App\Services\AppUserService::ROLE_ADMIN, \App\Services\AppUserService::ROLE_OPERATOR)) {
            return $err;
        }
        $driver = $this->requireDriver($ctx['serverId'], $ctx['database']);
        if ($driver instanceof Response) {
            return $driver;
        }

        $table = trim((string) $request->post('table_name', ''));
        $colNames = (array) $request->post('col_name', []);
        $colTypes = (array) $request->post('col_type', []);
        $colNulls = (array) $request->post('col_nullable', []);
        $colDefaults = (array) $request->post('col_default', []);
        $colPrimary = (array) $request->post('col_primary', []);
        $colIdentity = (array) $request->post('col_identity', []);

        $columns = [];
        foreach ($colNames as $i => $name) {
            $name = trim((string) $name);
            if ($name === '') {
                continue;
            }
            $columns[] = [
                'name' => $name,
                'type' => trim((string) ($colTypes[$i] ?? 'VARCHAR(255)')),
                'nullable' => !empty($colNulls[$i]),
                'default' => (string) ($colDefaults[$i] ?? ''),
                'primary' => !empty($colPrimary[$i]),
                'identity' => !empty($colIdentity[$i]),
            ];
        }

        try {
            $driver->createTable($ctx['database'], $table, $columns, [], $ctx['schema'] ?: null);
            $this->flash('success', "Table '{$table}' created.");
            return Response::redirect($this->url('/table/structure', [
                'server' => $ctx['serverId'],
                'db' => $ctx['database'],
                'schema' => $ctx['schema'],
                'table' => $table,
            ]));
        } catch (\Throwable $e) {
            $this->flash('danger', 'Failed to create table: ' . $e->getMessage());
            return Response::redirect($redirect);
        }
    }
}
