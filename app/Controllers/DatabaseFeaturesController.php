<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\AppUserService;
use App\Services\AuditLogService;
use App\Services\DesignerLayoutService;
use App\Services\SqlExecutionService;

/**
 * Implements database-level phpMyAdmin tabs: Search, Query, Operations, Privileges,
 * Routines, Events, Triggers, Tracking, Designer, and Central Columns.
 */
final class DatabaseFeaturesController extends BaseController
{
    public function search(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $driver = $this->requireDriver($ctx['serverId'], $ctx['database']);
        if ($driver instanceof Response) {
            return $driver;
        }
        $schema = $driver->supportsSchemas() ? ($ctx['schema'] ?: 'public') : null;
        $tables = $this->safeCall(fn () => $driver->listTables($ctx['database'], $schema), [], 'tables');

        $term = (string) $request->query('q', '');
        $selectedTables = (array) $request->query('tables', []);
        $mode = (string) $request->query('mode', 'partial');
        $caseSensitive = (bool) $request->query('case_sensitive', false);
        $results = null;

        if ($term !== '') {
            $results = $this->safeCall(
                fn () => $driver->searchDatabase($ctx['database'], $term, $selectedTables, $mode, $caseSensitive, $schema),
                [],
                'database search'
            );
        }

        return $this->renderPage('database/search', [
            'title' => $ctx['database'] . ' — Search',
            'tables' => $tables,
            'term' => $term,
            'selectedTables' => $selectedTables,
            'mode' => $mode,
            'caseSensitive' => $caseSensitive,
            'results' => $results,
            'capabilities' => $driver->getCapabilities(),
        ], $ctx, 'search', 'database');
    }

    public function queryBuilder(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $driver = $this->requireDriver($ctx['serverId'], $ctx['database']);
        if ($driver instanceof Response) {
            return $driver;
        }
        $schema = $driver->supportsSchemas() ? ($ctx['schema'] ?: 'public') : null;
        $tables = $this->safeCall(fn () => $driver->listTables($ctx['database'], $schema), [], 'tables');

        $targetTable = trim((string) ($request->input('qb_table') ?: ($tables[0]['name'] ?? '')));
        $columns = $targetTable !== '' ? $this->safeCall(fn () => $driver->getTableStructure($ctx['database'], $targetTable, $schema), [], 'table columns') : [];
        $validColNames = array_column($columns, 'name');

        $selectedCols = (array) $request->input('qb_cols', []);
        $selectedCols = array_values(array_intersect($selectedCols, $validColNames));
        $condCol = (string) $request->input('qb_cond_col', '');
        $condOp = (string) $request->input('qb_cond_op', '=');
        $condVal = (string) $request->input('qb_cond_val', '');
        $sortCol = (string) $request->input('qb_sort', '');
        $sortDir = strtoupper((string) $request->input('qb_dir', 'ASC')) === 'DESC' ? 'DESC' : 'ASC';
        $limit = max(1, min(500, (int) $request->input('qb_limit', 25)));

        $generatedSql = '';
        $result = null;
        $error = null;

        if ($targetTable !== '' && in_array($targetTable, array_column($tables, 'name'), true)) {
            $qTable = $driver->supportsSchemas()
                ? $driver->quoteIdentifier($schema ?: 'public') . '.' . $driver->quoteIdentifier($targetTable)
                : $driver->quoteIdentifier($targetTable);
            $colSql = empty($selectedCols)
                ? '*'
                : implode(', ', array_map(static fn (string $c): string => $driver->quoteIdentifier($c), $selectedCols));
            $generatedSql = "SELECT {$colSql} FROM {$qTable}";

            if ($condCol !== '' && in_array($condCol, $validColNames, true)) {
                $qCondCol = $driver->quoteIdentifier($condCol);
                if (in_array($condOp, ['IS NULL', 'IS NOT NULL'], true)) {
                    $generatedSql .= " WHERE {$qCondCol} {$condOp}";
                } elseif (in_array($condOp, ['=', '!=', '<', '<=', '>', '>=', 'LIKE'], true)) {
                    $generatedSql .= " WHERE {$qCondCol} {$condOp} " . $driver->getPdo()->quote($condVal);
                }
            }
            if ($sortCol !== '' && in_array($sortCol, $validColNames, true)) {
                $generatedSql .= ' ORDER BY ' . $driver->quoteIdentifier($sortCol) . ' ' . $sortDir;
            }
            $generatedSql .= " LIMIT {$limit};";

            if ($request->isPost()) {
                if ($err = $this->verifyCsrfOrRedirect($request, $this->url('/database/query', ['server' => $ctx['serverId'], 'db' => $ctx['database']]))) {
                    return $err;
                }
                try {
                    $outcome = (new SqlExecutionService())->execute($driver, $generatedSql);
                    $result = $outcome['statements'][0]['result'] ?? null;
                } catch (\Throwable $e) {
                    $error = $e->getMessage();
                }
            }
        }

        return $this->renderPage('database/query', [
            'title' => $ctx['database'] . ' — Query',
            'tables' => $tables,
            'targetTable' => $targetTable,
            'columns' => $columns,
            'selectedCols' => $selectedCols,
            'condCol' => $condCol,
            'condOp' => $condOp,
            'condVal' => $condVal,
            'sortCol' => $sortCol,
            'sortDir' => $sortDir,
            'limit' => $limit,
            'generatedSql' => $generatedSql,
            'result' => $result,
            'error' => $error,
            'capabilities' => $driver->getCapabilities(),
        ], $ctx, 'query', 'database');
    }

    public function operations(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $driver = $this->requireDriver($ctx['serverId'], $ctx['database']);
        if ($driver instanceof Response) {
            return $driver;
        }
        $capabilities = $driver->getCapabilities();
        $roles = !empty($capabilities['change_database_owner'])
            ? $this->safeCall(fn () => $driver->listUsers(), [], 'database roles')
            : [];

        return $this->renderPage('database/operations', [
            'title' => $ctx['database'] . ' — Operations',
            'dbInfo' => $this->safeCall(fn () => $driver->getDatabaseInfo($ctx['database']), [], 'database info'),
            'roles' => $roles,
            'driverName' => $driver->getDriverName(),
            'capabilities' => $capabilities,
        ], $ctx, 'operations', 'database');
    }

    public function changeOwner(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/database/operations', [
            'server' => $ctx['serverId'],
            'db' => $ctx['database'],
            'schema' => $ctx['schema'],
        ]);
        if ($err = $this->verifyCsrfOrRedirect($request, $redirect)) {
            return $err;
        }
        if ($err = $this->requireRole($request, $redirect, AppUserService::ROLE_ADMIN, AppUserService::ROLE_OPERATOR)) {
            return $err;
        }

        $driver = $this->requireDriver($ctx['serverId'], $ctx['database']);
        if ($driver instanceof Response) {
            return $driver;
        }

        $database = trim((string) ($request->post('db_name', $ctx['database'])));
        $newOwner = trim((string) $request->post('new_owner', ''));
        $reassignObjects = (bool) $request->post('reassign_objects', false);

        if ($database === '' || $newOwner === '') {
            $this->flash('danger', 'Database name and new owner role are required.');
            return Response::redirect($redirect);
        }

        $protected = $this->config['protected_databases'][$driver->getDriverName()] ?? [];
        if (in_array($database, $protected, true)) {
            $this->flash('danger', "Cannot change owner of protected system database '{$database}'.");
            return Response::redirect($redirect);
        }

        try {
            $driver->changeDatabaseOwner($database, $newOwner, $reassignObjects);
            (new AuditLogService($this->config['paths']['logs']))->log(
                $ctx['serverId'],
                $database,
                'change_db_owner',
                $newOwner . ($reassignObjects ? ' (+objects)' : '')
            );
            $this->flash('success', "Database '{$database}' owner changed to '{$newOwner}'.");
        } catch (\Throwable $e) {
            $this->flash('danger', 'Failed to change database owner: ' . $e->getMessage());
        }
        return Response::redirect($redirect);
    }

    public function privileges(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $driver = $this->requireDriver($ctx['serverId'], $ctx['database']);
        if ($driver instanceof Response) {
            return $driver;
        }
        $privileges = [];
        $privilegeError = null;
        try {
            $privileges = $driver->getDatabasePrivileges($ctx['database']);
        } catch (\Throwable $e) {
            $privilegeError = $e->getMessage();
        }
        return $this->renderPage('database/privileges', [
            'title' => $ctx['database'] . ' — Privileges',
            'privileges' => $privileges,
            'privilegeError' => $privilegeError,
            'driverName' => $driver->getDriverName(),
            'capabilities' => $driver->getCapabilities(),
        ], $ctx, 'privileges', 'database');
    }

    public function routines(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $driver = $this->requireDriver($ctx['serverId'], $ctx['database']);
        if ($driver instanceof Response) {
            return $driver;
        }
        $schema = $driver->supportsSchemas() ? ($ctx['schema'] ?: 'public') : null;
        return $this->renderPage('database/routines', [
            'title' => $ctx['database'] . ' — Routines',
            'routines' => $this->safeCall(fn () => $driver->listDatabaseRoutines($ctx['database'], $schema), [], 'routines'),
            'driverName' => $driver->getDriverName(),
            'capabilities' => $driver->getCapabilities(),
        ], $ctx, 'routines', 'database');
    }

    public function dropRoutine(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/database/routines', ['server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema']]);
        if ($err = $this->verifyCsrfOrRedirect($request, $redirect)) {
            return $err;
        }
        if ($err = $this->requireRole($request, $redirect, AppUserService::ROLE_ADMIN, AppUserService::ROLE_OPERATOR)) {
            return $err;
        }
        $driver = $this->requireDriver($ctx['serverId'], $ctx['database']);
        if ($driver instanceof Response) {
            return $driver;
        }
        $schema = $driver->supportsSchemas() ? ($ctx['schema'] ?: 'public') : null;
        try {
            $driver->dropRoutine($ctx['database'], (string) $request->post('name', ''), (string) $request->post('type', 'FUNCTION'), $schema);
            $this->flash('success', 'Routine dropped.');
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }
        return Response::redirect($redirect);
    }

    public function events(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $driver = $this->requireDriver($ctx['serverId'], $ctx['database']);
        if ($driver instanceof Response) {
            return $driver;
        }
        return $this->renderPage('database/events', [
            'title' => $ctx['database'] . ' — Events',
            'events' => $this->safeCall(fn () => $driver->listDatabaseEvents($ctx['database']), [], 'events'),
            'driverName' => $driver->getDriverName(),
            'capabilities' => $driver->getCapabilities(),
        ], $ctx, 'events', 'database');
    }

    public function toggleEvent(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/database/events', ['server' => $ctx['serverId'], 'db' => $ctx['database']]);
        if ($err = $this->verifyCsrfOrRedirect($request, $redirect)) {
            return $err;
        }
        if ($err = $this->requireRole($request, $redirect, AppUserService::ROLE_ADMIN, AppUserService::ROLE_OPERATOR)) {
            return $err;
        }
        $driver = $this->requireDriver($ctx['serverId'], $ctx['database']);
        if ($driver instanceof Response) {
            return $driver;
        }
        try {
            $driver->toggleEvent($ctx['database'], (string) $request->post('name', ''), (bool) $request->post('enable', false));
            $this->flash('success', 'Event status updated.');
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }
        return Response::redirect($redirect);
    }

    public function dropEvent(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/database/events', ['server' => $ctx['serverId'], 'db' => $ctx['database']]);
        if ($err = $this->verifyCsrfOrRedirect($request, $redirect)) {
            return $err;
        }
        if ($err = $this->requireRole($request, $redirect, AppUserService::ROLE_ADMIN, AppUserService::ROLE_OPERATOR)) {
            return $err;
        }
        $driver = $this->requireDriver($ctx['serverId'], $ctx['database']);
        if ($driver instanceof Response) {
            return $driver;
        }
        try {
            $driver->dropEvent($ctx['database'], (string) $request->post('name', ''));
            $this->flash('success', 'Event dropped.');
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }
        return Response::redirect($redirect);
    }

    public function triggers(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $driver = $this->requireDriver($ctx['serverId'], $ctx['database']);
        if ($driver instanceof Response) {
            return $driver;
        }
        $schema = $driver->supportsSchemas() ? ($ctx['schema'] ?: 'public') : null;
        return $this->renderPage('database/triggers', [
            'title' => $ctx['database'] . ' — Triggers',
            'triggers' => $this->safeCall(fn () => $driver->listDatabaseTriggers($ctx['database'], $schema), [], 'triggers'),
            'capabilities' => $driver->getCapabilities(),
        ], $ctx, 'triggers', 'database');
    }

    public function dropTrigger(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/database/triggers', ['server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema']]);
        if ($err = $this->verifyCsrfOrRedirect($request, $redirect)) {
            return $err;
        }
        if ($err = $this->requireRole($request, $redirect, AppUserService::ROLE_ADMIN, AppUserService::ROLE_OPERATOR)) {
            return $err;
        }
        $driver = $this->requireDriver($ctx['serverId'], $ctx['database']);
        if ($driver instanceof Response) {
            return $driver;
        }
        $schema = $driver->supportsSchemas() ? ($ctx['schema'] ?: 'public') : null;
        try {
            $driver->dropTrigger($ctx['database'], (string) $request->post('table_name', ''), (string) $request->post('name', ''), $schema);
            $this->flash('success', 'Trigger dropped.');
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }
        return Response::redirect($redirect);
    }

    public function tracking(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $driver = $this->requireDriver($ctx['serverId'], $ctx['database']);
        if ($driver instanceof Response) {
            return $driver;
        }
        $logFile = $this->config['paths']['logs'] . '/audit.log';
        $entries = [];
        if (is_file($logFile) && is_readable($logFile)) {
            $lines = file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            foreach (array_reverse($lines) as $line) {
                if (str_contains($line, 'server=' . $ctx['serverId']) && str_contains($line, 'db=' . $ctx['database'])) {
                    $entries[] = $line;
                }
                if (count($entries) >= 100) {
                    break;
                }
            }
        }
        return $this->renderPage('database/tracking', [
            'title' => $ctx['database'] . ' — Tracking',
            'entries' => $entries,
            'capabilities' => $driver->getCapabilities(),
        ], $ctx, 'tracking', 'database');
    }

    public function designer(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $driver = $this->requireDriver($ctx['serverId'], $ctx['database']);
        if ($driver instanceof Response) {
            return $driver;
        }
        $schema = $driver->supportsSchemas() ? ($ctx['schema'] ?: 'public') : null;
        $graph = $this->safeCall(
            fn () => $driver->getDatabaseRelationships($ctx['database'], $schema),
            ['tables' => [], 'foreign_keys' => []],
            'database relationships'
        );
        $validTables = array_column($graph['tables'] ?? [], 'name');

        $layoutSvc = new DesignerLayoutService($this->config['paths']['connections']);
        $layout = $layoutSvc->load($ctx['serverId'], $ctx['database'], $schema ?? '', $validTables);

        return $this->renderPage('database/designer', [
            'title' => $ctx['database'] . ' — Designer',
            'graph' => $graph,
            'savedPositions' => $layout['positions'],
            'savedZoom' => $layout['zoom'],
            'savedPanX' => $layout['pan_x'],
            'savedPanY' => $layout['pan_y'],
            'driverName' => $driver->getDriverName(),
            'capabilities' => $driver->getCapabilities(),
        ], $ctx, 'designer', 'database');
    }

    public function saveDesignerLayout(Request $request): Response
    {
        if (!$this->csrf->verify($request)) {
            return Response::json(['ok' => false, 'error' => 'Invalid CSRF'], 403);
        }
        $ctx = $this->resolveContext($request);
        $driver = $this->requireDriver($ctx['serverId'], $ctx['database']);
        if ($driver instanceof Response) {
            return Response::json(['ok' => false, 'error' => 'Unauthorized'], 401);
        }
        $schema = $driver->supportsSchemas() ? ($ctx['schema'] ?: 'public') : null;
        $validTables = array_column($driver->listTables($ctx['database'], $schema), 'name');

        $positions = json_decode((string) $request->post('positions', '{}'), true);
        if (!is_array($positions)) {
            return Response::json(['ok' => false, 'error' => 'Invalid positions payload'], 400);
        }

        $layoutSvc = new DesignerLayoutService($this->config['paths']['connections']);
        $layoutSvc->save(
            $ctx['serverId'],
            $ctx['database'],
            $schema ?? '',
            $positions,
            $validTables,
            (float) $request->post('zoom', 1.0),
            (int) $request->post('pan_x', 0),
            (int) $request->post('pan_y', 0)
        );
        return Response::json(['ok' => true]);
    }

    public function designerAddFk(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/database/designer', ['server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema']]);
        if ($err = $this->verifyCsrfOrRedirect($request, $redirect)) {
            return $err;
        }
        if ($err = $this->requireRole($request, $redirect, AppUserService::ROLE_ADMIN, AppUserService::ROLE_OPERATOR)) {
            return $err;
        }
        $driver = $this->requireDriver($ctx['serverId'], $ctx['database']);
        if ($driver instanceof Response) {
            return $driver;
        }
        $schema = $driver->supportsSchemas() ? ($ctx['schema'] ?: 'public') : null;
        $srcTable = trim((string) $request->post('src_table', ''));

        try {
            $driver->addForeignKey($ctx['database'], $srcTable, [
                'name' => trim((string) $request->post('fk_name', '')),
                'column' => trim((string) $request->post('src_column', '')),
                'ref_schema' => trim((string) $request->post('ref_schema', $schema ?? $ctx['database'])),
                'ref_table' => trim((string) $request->post('ref_table', '')),
                'ref_column' => trim((string) $request->post('ref_column', '')),
                'on_update' => (string) $request->post('on_update', 'NO ACTION'),
                'on_delete' => (string) $request->post('on_delete', 'NO ACTION'),
            ], $schema);
            (new AuditLogService($this->config['paths']['logs']))->log($ctx['serverId'], $ctx['database'], 'add_fk', $srcTable);
            $this->flash('success', 'Foreign key relationship created.');
        } catch (\Throwable $e) {
            $this->flash('danger', 'Failed to create foreign key: ' . $e->getMessage());
        }
        return Response::redirect($redirect);
    }

    public function designerDropFk(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/database/designer', ['server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema']]);
        if ($err = $this->verifyCsrfOrRedirect($request, $redirect)) {
            return $err;
        }
        if ($err = $this->requireRole($request, $redirect, AppUserService::ROLE_ADMIN, AppUserService::ROLE_OPERATOR)) {
            return $err;
        }
        $driver = $this->requireDriver($ctx['serverId'], $ctx['database']);
        if ($driver instanceof Response) {
            return $driver;
        }
        $schema = $driver->supportsSchemas() ? ($ctx['schema'] ?: 'public') : null;
        $srcTable = trim((string) $request->post('src_table', ''));
        $fkName = trim((string) $request->post('fk_name', ''));

        try {
            $driver->dropForeignKey($ctx['database'], $srcTable, $fkName, $schema);
            (new AuditLogService($this->config['paths']['logs']))->log($ctx['serverId'], $ctx['database'], 'drop_fk', $srcTable . '.' . $fkName);
            $this->flash('success', "Foreign key '{$fkName}' dropped.");
        } catch (\Throwable $e) {
            $this->flash('danger', 'Failed to drop foreign key: ' . $e->getMessage());
        }
        return Response::redirect($redirect);
    }

    public function centralColumns(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $driver = $this->requireDriver($ctx['serverId'], $ctx['database']);
        if ($driver instanceof Response) {
            return $driver;
        }
        $file = $this->config['paths']['connections'] . '/central_columns.json';
        $all = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
        return $this->renderPage('database/central_columns', [
            'title' => $ctx['database'] . ' — Central columns',
            'columns' => $all[$ctx['serverId'] . ':' . $ctx['database']] ?? [],
            'driverName' => $driver->getDriverName(),
            'capabilities' => $driver->getCapabilities(),
        ], $ctx, 'central_columns', 'database');
    }

    public function saveCentralColumn(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/database/central-columns', ['server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema']]);
        if ($err = $this->verifyCsrfOrRedirect($request, $redirect)) {
            return $err;
        }
        $file = $this->config['paths']['connections'] . '/central_columns.json';
        $all = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
        $key = $ctx['serverId'] . ':' . $ctx['database'];
        $name = trim((string) $request->post('col_name', ''));
        if ($name !== '') {
            $all[$key][$name] = [
                'name' => $name,
                'type' => trim((string) $request->post('col_type', 'VARCHAR(255)')),
                'nullable' => (bool) $request->post('col_nullable', false),
                'default' => trim((string) $request->post('col_default', '')),
                'comment' => trim((string) $request->post('col_comment', '')),
            ];
            file_put_contents($file, json_encode($all, JSON_PRETTY_PRINT), LOCK_EX);
            $this->flash('success', "Central column '{$name}' saved.");
        }
        return Response::redirect($redirect);
    }

    public function deleteCentralColumn(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/database/central-columns', ['server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema']]);
        if ($err = $this->verifyCsrfOrRedirect($request, $redirect)) {
            return $err;
        }
        $file = $this->config['paths']['connections'] . '/central_columns.json';
        $all = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
        $key = $ctx['serverId'] . ':' . $ctx['database'];
        unset($all[$key][trim((string) $request->post('col_name', ''))]);
        file_put_contents($file, json_encode($all, JSON_PRETTY_PRINT), LOCK_EX);
        $this->flash('info', 'Central column removed.');
        return Response::redirect($redirect);
    }
}
