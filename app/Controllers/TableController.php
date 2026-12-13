<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;

/**
 * Handles table browsing, structure, search, record CRUD, operations, and triggers.
 */
final class TableController extends BaseController
{
    public function browse(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        if ($ctx['database'] === '' || $ctx['table'] === '') {
            return Response::redirect($this->url('/database', ['server' => $ctx['serverId'], 'db' => $ctx['database']]));
        }

        $driver = $this->requireDriver($ctx['serverId'], $ctx['database']);
        if ($driver instanceof Response) {
            return $driver;
        }

        $schema = $driver->supportsSchemas() ? ($ctx['schema'] ?: 'public') : null;
        $limit = max(1, min(500, (int) $request->query('limit', 25)));
        $offset = max(0, (int) $request->query('offset', 0));
        $sort = (string) $request->query('sort', '');
        $dir = strtoupper((string) $request->query('dir', 'ASC')) === 'DESC' ? 'DESC' : 'ASC';

        $filters = [];
        $filterCol = trim((string) $request->query('filter_col', ''));
        $filterOp = trim((string) $request->query('filter_op', '='));
        $filterVal = (string) $request->query('filter_val', '');
        if ($filterCol !== '') {
            $filters[] = ['column' => $filterCol, 'operator' => $filterOp, 'value' => $filterVal];
        }

        $dbUrl = $this->url('/database', [
            'server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema'],
        ]);
        try {
            $structure = $driver->getTableStructure($ctx['database'], $ctx['table'], $schema);
        } catch (\Throwable $e) {
            $this->flash('danger', "Unable to inspect '{$ctx['table']}': " . $e->getMessage());
            return Response::redirect($dbUrl);
        }
        if (empty($structure)) {
            $this->flash('danger', "Table or view '{$ctx['table']}' was not found.");
            return Response::redirect($dbUrl);
        }
        $primaryKeys = array_values(array_map(
            static fn (array $c): string => (string) $c['name'],
            array_filter($structure, static fn (array $c): bool => !empty($c['is_primary']))
        ));

        try {
            $data = $driver->getTableData($ctx['database'], $ctx['table'], [
                'limit' => $limit,
                'offset' => $offset,
                'sort' => $sort,
                'dir' => $dir,
                'filters' => $filters,
            ], $schema);
        } catch (\Throwable $e) {
            $this->flash('danger', "Unable to browse '{$ctx['table']}': " . $e->getMessage());
            $data = ['rows' => [], 'total' => 0, 'limit' => $limit, 'offset' => $offset, 'duration_ms' => 0];
        }

        return $this->renderPage('table/browse', [
            'title' => $ctx['table'] . ' — Browse',
            'structure' => $structure,
            'primaryKeys' => $primaryKeys,
            'rows' => $data['rows'],
            'total' => $data['total'],
            'limit' => $data['limit'],
            'offset' => $data['offset'],
            'durationMs' => $data['duration_ms'] ?? 0,
            'sort' => $sort,
            'dir' => $dir,
            'filterCol' => $filterCol,
            'filterOp' => $filterOp,
            'filterVal' => $filterVal,
        ], $ctx, 'browse', 'table');
    }

    public function structure(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $driver = $this->requireDriver($ctx['serverId'], $ctx['database']);
        if ($driver instanceof Response) {
            return $driver;
        }
        $schema = $driver->supportsSchemas() ? ($ctx['schema'] ?: 'public') : null;
        $dbUrl = $this->url('/database', [
            'server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema'],
        ]);

        try {
            $structure = $driver->getTableStructure($ctx['database'], $ctx['table'], $schema);
        } catch (\Throwable $e) {
            $this->flash('danger', "Unable to inspect structure of '{$ctx['table']}': " . $e->getMessage());
            return Response::redirect($dbUrl);
        }

        return $this->renderPage('table/structure', [
            'title' => $ctx['table'] . ' — Structure',
            'structure' => $structure,
            'indexes' => $this->safeCall(fn () => $driver->getTableIndexes($ctx['database'], $ctx['table'], $schema), [], 'indexes'),
            'constraints' => $this->safeCall(fn () => $driver->getTableConstraints($ctx['database'], $ctx['table'], $schema), [], 'constraints'),
            'foreignKeys' => $this->safeCall(fn () => $driver->getForeignKeys($ctx['database'], $ctx['table'], $schema), [], 'foreign keys'),
            'tables' => $this->safeCall(fn () => $driver->listTables($ctx['database'], $schema), [], 'tables'),
            'createSql' => $this->safeCall(fn () => $driver->getTableCreateSql($ctx['database'], $ctx['table'], $schema), '', 'CREATE SQL'),
            'driverName' => $driver->getDriverName(),
        ], $ctx, 'structure', 'table');
    }

    public function search(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $driver = $this->requireDriver($ctx['serverId'], $ctx['database']);
        if ($driver instanceof Response) {
            return $driver;
        }
        $schema = $driver->supportsSchemas() ? ($ctx['schema'] ?: 'public') : null;
        $structure = $driver->getTableStructure($ctx['database'], $ctx['table'], $schema);
        if (empty($structure)) {
            $this->flash('danger', "Table or view '{$ctx['table']}' was not found.");
            return Response::redirect($this->url('/database', [
                'server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema'],
            ]));
        }
        $results = null;

        $glue = strtoupper((string) $request->query('glue', 'AND')) === 'OR' ? 'OR' : 'AND';
        if ($request->query('run') === '1') {
            $cols = (array) $request->query('col', []);
            $ops = (array) $request->query('op', []);
            $vals = (array) $request->query('val', []);
            $filters = [];
            foreach ($cols as $i => $colName) {
                $op = (string) ($ops[$i] ?? '=');
                $val = (string) ($vals[$i] ?? '');
                if ($val !== '' || in_array($op, ['IS NULL', 'IS NOT NULL'], true)) {
                    $filters[] = ['column' => (string) $colName, 'operator' => $op, 'value' => $val];
                }
            }
            $results = $driver->getTableData($ctx['database'], $ctx['table'], [
                'limit' => 100,
                'offset' => 0,
                'filters' => $filters,
                'filter_glue' => $glue,
            ], $schema);
        }

        $primaryKeys = array_values(array_map(
            static fn (array $c): string => (string) $c['name'],
            array_filter($structure, static fn (array $c): bool => !empty($c['is_primary']))
        ));

        return $this->renderPage('table/search', [
            'title' => $ctx['table'] . ' — Search',
            'structure' => $structure,
            'primaryKeys' => $primaryKeys,
            'results' => $results,
            'glue' => $glue,
            'driverName' => $driver->getDriverName(),
        ], $ctx, 'search', 'table');
    }

    public function insertForm(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $driver = $this->requireDriver($ctx['serverId'], $ctx['database']);
        if ($driver instanceof Response) {
            return $driver;
        }
        $schema = $driver->supportsSchemas() ? ($ctx['schema'] ?: 'public') : null;
        $structure = $driver->getTableStructure($ctx['database'], $ctx['table'], $schema);
        if (empty($structure)) {
            $this->flash('danger', "Table or view '{$ctx['table']}' was not found.");
            return Response::redirect($this->url('/database', [
                'server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema'],
            ]));
        }

        $copyRow = null;
        $copyPkRaw = (string) $request->query('copy_pk', '');
        if ($copyPkRaw !== '') {
            $copyPk = json_decode($copyPkRaw, true);
            if (is_array($copyPk) && !empty($copyPk)) {
                $copyRow = $driver->getRecordByPrimaryKey($ctx['database'], $ctx['table'], $copyPk, $schema);
            }
        }

        $rowCount = $copyRow !== null ? 1 : max(1, min(5, (int) $request->query('rows', 2)));

        return $this->renderPage('table/insert', [
            'title' => $ctx['table'] . ' — Insert',
            'structure' => $structure,
            'driverName' => $driver->getDriverName(),
            'copyRow' => $copyRow,
            'rowCount' => $rowCount,
        ], $ctx, 'insert', 'table');
    }

    public function insertSubmit(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/table/browse', [
            'server' => $ctx['serverId'],
            'db' => $ctx['database'],
            'schema' => $ctx['schema'],
            'table' => $ctx['table'],
        ]);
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
        $schema = $driver->supportsSchemas() ? ($ctx['schema'] ?: 'public') : null;

        $rowsInput = (array) $request->post('rows', []);
        $pdo = $driver->getPdo();
        $insertedCount = 0;
        $lastIds = [];

        try {
            $pdo->beginTransaction();
            foreach ($rowsInput as $rowBlock) {
                if (!is_array($rowBlock) || empty($rowBlock['enabled'])) {
                    continue;
                }
                $values = (array) ($rowBlock['fields'] ?? []);
                $nulls = (array) ($rowBlock['is_null'] ?? []);
                $skip = (array) ($rowBlock['skip_field'] ?? []);
                $funcs = (array) ($rowBlock['funcs'] ?? []);

                $data = [];
                foreach ($values as $col => $val) {
                    if (!empty($skip[$col])) {
                        continue;
                    }
                    if (!empty($nulls[$col])) {
                        $data[(string) $col] = null;
                        continue;
                    }
                    $fn = (string) ($funcs[$col] ?? '');
                    $data[(string) $col] = $this->applyInsertFunction($fn, (string) $val);
                }

                $res = $driver->insertRecord($ctx['database'], $ctx['table'], $data, $schema);
                $insertedCount++;
                if (is_string($res) && $res !== '' && $res !== '0') {
                    $lastIds[] = $res;
                }
            }
            $pdo->commit();
            if ($insertedCount === 0) {
                $this->flash('info', 'No rows selected for insertion.');
            } else {
                $idNote = !empty($lastIds) ? ' (Inserted ID: ' . implode(', ', $lastIds) . ')' : '';
                $this->flash('success', "{$insertedCount} row(s) inserted.{$idNote}");
            }
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $this->flash('danger', 'Insert failed: ' . $e->getMessage());
            return Response::redirect($this->url('/table/insert', [
                'server' => $ctx['serverId'],
                'db' => $ctx['database'],
                'schema' => $ctx['schema'],
                'table' => $ctx['table'],
            ]));
        }

        return Response::redirect($redirect);
    }

    private function applyInsertFunction(string $fn, string $val): string
    {
        return match ($fn) {
            'NOW' => date('Y-m-d H:i:s'),
            'CURDATE' => date('Y-m-d'),
            'CURTIME' => date('H:i:s'),
            'UUID' => sprintf(
                '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
                random_int(0, 0xffff),
                random_int(0, 0xffff),
                random_int(0, 0xffff),
                random_int(0, 0x0fff) | 0x4000,
                random_int(0, 0x3fff) | 0x8000,
                random_int(0, 0xffff),
                random_int(0, 0xffff),
                random_int(0, 0xffff)
            ),
            'MD5' => md5($val),
            'SHA256' => hash('sha256', $val),
            'LOWER' => mb_strtolower($val),
            'UPPER' => mb_strtoupper($val),
            default => $val,
        };
    }

    public function editForm(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $driver = $this->requireDriver($ctx['serverId'], $ctx['database']);
        if ($driver instanceof Response) {
            return $driver;
        }
        $schema = $driver->supportsSchemas() ? ($ctx['schema'] ?: 'public') : null;
        $structure = $driver->getTableStructure($ctx['database'], $ctx['table'], $schema);
        if (empty($structure)) {
            $this->flash('danger', "Table or view '{$ctx['table']}' was not found.");
            return Response::redirect($this->url('/database', [
                'server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema'],
            ]));
        }

        $pkJson = (string) $request->query('pk', '{}');
        $pk = json_decode($pkJson, true);
        if (!is_array($pk) || empty($pk)) {
            $this->flash('danger', 'Primary key is required to edit a row.');
            return Response::redirect($this->url('/table/browse', [
                'server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema'], 'table' => $ctx['table'],
            ]));
        }

        $row = $driver->getRecordByPrimaryKey($ctx['database'], $ctx['table'], $pk, $schema);
        if ($row === null) {
            $this->flash('danger', 'Record not found or primary key invalid.');
            return Response::redirect($this->url('/table/browse', [
                'server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema'], 'table' => $ctx['table'],
            ]));
        }

        return $this->renderPage('table/edit', [
            'title' => $ctx['table'] . ' — Edit Row',
            'structure' => $structure,
            'row' => $row,
            'pkJson' => $pkJson,
        ], $ctx, 'browse', 'table');
    }

    public function updateSubmit(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/table/browse', [
            'server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema'], 'table' => $ctx['table'],
        ]);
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
        $schema = $driver->supportsSchemas() ? ($ctx['schema'] ?: 'public') : null;

        $pk = json_decode((string) $request->post('pk', '{}'), true);
        $values = (array) $request->post('fields', []);
        $nulls = (array) $request->post('is_null', []);

        $data = [];
        foreach ($values as $col => $val) {
            $data[(string) $col] = !empty($nulls[$col]) ? null : $val;
        }

        try {
            $affected = $driver->updateRecord($ctx['database'], $ctx['table'], (array) $pk, $data, $schema);
            $this->flash('success', "{$affected} row(s) updated.");
        } catch (\Throwable $e) {
            $this->flash('danger', 'Update failed: ' . $e->getMessage());
        }
        return Response::redirect($redirect);
    }

    public function deleteRow(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/table/browse', [
            'server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema'], 'table' => $ctx['table'],
        ]);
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
        $schema = $driver->supportsSchemas() ? ($ctx['schema'] ?: 'public') : null;
        $pk = json_decode((string) $request->post('pk', '{}'), true);

        try {
            $affected = $driver->deleteRecord($ctx['database'], $ctx['table'], (array) $pk, $schema);
            $this->flash('success', "{$affected} row(s) deleted.");
        } catch (\Throwable $e) {
            $this->flash('danger', 'Delete failed: ' . $e->getMessage());
        }
        return Response::redirect($redirect);
    }

    public function bulkAction(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/table/browse', [
            'server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema'], 'table' => $ctx['table'],
        ]);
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
        $schema = $driver->supportsSchemas() ? ($ctx['schema'] ?: 'public') : null;

        $selected = (array) $request->post('selected_pks', []);
        $action = (string) $request->post('bulk_action', '');
        if (empty($selected)) {
            $this->flash('danger', 'No rows selected.');
            return Response::redirect($redirect);
        }

        $pks = [];
        foreach ($selected as $pkJson) {
            $decoded = json_decode((string) $pkJson, true);
            if (is_array($decoded) && !empty($decoded)) {
                $pks[] = $decoded;
            }
        }
        if (empty($pks)) {
            $this->flash('danger', 'Invalid row identifiers.');
            return Response::redirect($redirect);
        }

        if ($action === 'export_csv') {
            $rows = [];
            foreach ($pks as $pk) {
                $r = $driver->getRecordByPrimaryKey($ctx['database'], $ctx['table'], $pk, $schema);
                if ($r !== null) {
                    $rows[] = $r;
                }
            }
            $columns = !empty($rows) ? array_keys($rows[0]) : array_column($driver->getTableStructure($ctx['database'], $ctx['table'], $schema), 'name');
            if (!headers_sent()) {
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="' . preg_replace('/[^a-zA-Z0-9_.-]/', '_', $ctx['table']) . '_selected.csv"');
            }
            \App\Services\SqlResultFormatter::streamCsv($columns, $rows);
            exit;
        }

        if ($action === 'delete') {
            if ($err = $this->requireRole($request, $redirect, \App\Services\AppUserService::ROLE_ADMIN, \App\Services\AppUserService::ROLE_OPERATOR)) {
                return $err;
            }
            $pdo = $driver->getPdo();
            $deleted = 0;
            try {
                $pdo->beginTransaction();
                foreach ($pks as $pk) {
                    $deleted += $driver->deleteRecord($ctx['database'], $ctx['table'], $pk, $schema);
                }
                $pdo->commit();
                $this->flash('success', "{$deleted} selected row(s) deleted.");
            } catch (\Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $this->flash('danger', 'Bulk delete rolled back: ' . $e->getMessage());
            }
            return Response::redirect($redirect);
        }

        $this->flash('danger', 'Unknown bulk action.');
        return Response::redirect($redirect);
    }

    public function addColumn(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/table/structure', [
            'server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema'], 'table' => $ctx['table'],
        ]);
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
        $schema = $driver->supportsSchemas() ? ($ctx['schema'] ?: 'public') : null;

        try {
            $driver->addColumn($ctx['database'], $ctx['table'], [
                'name' => trim((string) $request->post('col_name', '')),
                'type' => trim((string) $request->post('col_type', '')),
                'nullable' => (bool) $request->post('col_nullable', false),
                'default' => trim((string) $request->post('col_default', '')),
            ], $schema);
            $this->flash('success', 'Column added.');
        } catch (\Throwable $e) {
            $this->flash('danger', 'Add column failed: ' . $e->getMessage());
        }
        return Response::redirect($redirect);
    }

    public function dropColumn(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/table/structure', [
            'server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema'], 'table' => $ctx['table'],
        ]);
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
        $schema = $driver->supportsSchemas() ? ($ctx['schema'] ?: 'public') : null;

        try {
            $driver->dropColumn($ctx['database'], $ctx['table'], trim((string) $request->post('column_name', '')), $schema);
            (new \App\Services\AuditLogService($this->config['paths']['logs']))->log($ctx['serverId'], $ctx['database'], 'drop_column', $ctx['table'] . '.' . $request->post('column_name', ''));
            $this->flash('success', 'Column dropped.');
        } catch (\Throwable $e) {
            $this->flash('danger', 'Drop column failed: ' . $e->getMessage());
        }
        return Response::redirect($redirect);
    }

    public function modifyColumn(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/table/structure', [
            'server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema'], 'table' => $ctx['table'],
        ]);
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
        $schema = $driver->supportsSchemas() ? ($ctx['schema'] ?: 'public') : null;
        $oldName = trim((string) $request->post('old_name', ''));

        try {
            $driver->modifyColumn($ctx['database'], $ctx['table'], $oldName, [
                'name' => trim((string) $request->post('col_name', $oldName)),
                'type' => trim((string) $request->post('col_type', '')),
                'nullable' => (bool) $request->post('col_nullable', false),
                'default' => (string) $request->post('col_default', ''),
            ], $schema);
            (new \App\Services\AuditLogService($this->config['paths']['logs']))->log($ctx['serverId'], $ctx['database'], 'modify_column', $ctx['table'] . '.' . $oldName);
            $this->flash('success', "Column '{$oldName}' updated.");
        } catch (\Throwable $e) {
            $this->flash('danger', 'Modify column failed: ' . $e->getMessage());
        }
        return Response::redirect($redirect);
    }

    public function addForeignKey(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/table/structure', [
            'server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema'], 'table' => $ctx['table'],
        ]);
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
        $schema = $driver->supportsSchemas() ? ($ctx['schema'] ?: 'public') : null;

        try {
            $driver->addForeignKey($ctx['database'], $ctx['table'], [
                'name' => trim((string) $request->post('fk_name', '')),
                'column' => trim((string) $request->post('fk_column', '')),
                'ref_schema' => trim((string) $request->post('ref_schema', $schema ?? $ctx['database'])),
                'ref_table' => trim((string) $request->post('ref_table', '')),
                'ref_column' => trim((string) $request->post('ref_column', '')),
                'on_update' => (string) $request->post('on_update', 'NO ACTION'),
                'on_delete' => (string) $request->post('on_delete', 'NO ACTION'),
            ], $schema);
            (new \App\Services\AuditLogService($this->config['paths']['logs']))->log($ctx['serverId'], $ctx['database'], 'add_fk', $ctx['table']);
            $this->flash('success', 'Foreign key created.');
        } catch (\Throwable $e) {
            $this->flash('danger', 'Create foreign key failed: ' . $e->getMessage());
        }
        return Response::redirect($redirect);
    }

    public function dropForeignKey(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/table/structure', [
            'server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema'], 'table' => $ctx['table'],
        ]);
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
        $schema = $driver->supportsSchemas() ? ($ctx['schema'] ?: 'public') : null;
        $fkName = trim((string) $request->post('fk_name', ''));

        try {
            $driver->dropForeignKey($ctx['database'], $ctx['table'], $fkName, $schema);
            (new \App\Services\AuditLogService($this->config['paths']['logs']))->log($ctx['serverId'], $ctx['database'], 'drop_fk', $ctx['table'] . '.' . $fkName);
            $this->flash('success', "Foreign key '{$fkName}' dropped.");
        } catch (\Throwable $e) {
            $this->flash('danger', 'Drop foreign key failed: ' . $e->getMessage());
        }
        return Response::redirect($redirect);
    }

    public function addIndex(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/table/structure', [
            'server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema'], 'table' => $ctx['table'],
        ]);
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
        $schema = $driver->supportsSchemas() ? ($ctx['schema'] ?: 'public') : null;

        try {
            $driver->addIndex(
                $ctx['database'],
                $ctx['table'],
                trim((string) $request->post('index_name', '')),
                (array) $request->post('index_columns', []),
                (string) $request->post('index_type', 'INDEX'),
                $schema
            );
            $this->flash('success', 'Index created.');
        } catch (\Throwable $e) {
            $this->flash('danger', 'Create index failed: ' . $e->getMessage());
        }
        return Response::redirect($redirect);
    }

    public function dropIndex(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/table/structure', [
            'server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema'], 'table' => $ctx['table'],
        ]);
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
        $schema = $driver->supportsSchemas() ? ($ctx['schema'] ?: 'public') : null;

        try {
            $driver->dropIndex($ctx['database'], $ctx['table'], trim((string) $request->post('index_name', '')), $schema);
            $this->flash('success', 'Index dropped.');
        } catch (\Throwable $e) {
            $this->flash('danger', 'Drop index failed: ' . $e->getMessage());
        }
        return Response::redirect($redirect);
    }

    public function operations(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $driver = $this->requireDriver($ctx['serverId'], $ctx['database']);
        if ($driver instanceof Response) {
            return $driver;
        }

        $maintResult = $this->session->get('last_maint_result');
        $this->session->remove('last_maint_result');

        return $this->renderPage('table/operations', [
            'title' => $ctx['table'] . ' — Operations',
            'driverName' => $driver->getDriverName(),
            'maintResult' => $maintResult,
        ], $ctx, 'operations', 'table');
    }

    public function runOperation(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/table/operations', [
            'server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema'], 'table' => $ctx['table'],
        ]);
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
        $schema = $driver->supportsSchemas() ? ($ctx['schema'] ?: 'public') : null;
        $op = (string) $request->post('operation', '');
        $audit = new \App\Services\AuditLogService($this->config['paths']['logs']);

        try {
            switch ($op) {
                case 'rename':
                    $newName = trim((string) $request->post('new_name', ''));
                    $driver->renameTable($ctx['database'], $ctx['table'], $newName, $schema);
                    $audit->log($ctx['serverId'], $ctx['database'], 'rename_table', $ctx['table'] . '->' . $newName);
                    $this->flash('success', "Table renamed to '{$newName}'.");
                    return Response::redirect($this->url('/table/structure', [
                        'server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema'], 'table' => $newName,
                    ]));
                case 'duplicate':
                    $target = trim((string) $request->post('target_name', ''));
                    $existing = array_column($driver->listTables($ctx['database'], $schema), 'name');
                    if (in_array($target, $existing, true)) {
                        throw new \RuntimeException("Destination table '{$target}' already exists.");
                    }
                    $withData = (bool) $request->post('with_data', false);
                    $driver->duplicateTable($ctx['database'], $ctx['table'], $target, $withData, $schema);
                    $audit->log($ctx['serverId'], $ctx['database'], 'duplicate_table', $ctx['table'] . '->' . $target);
                    $this->flash('success', "Table duplicated as '{$target}'.");
                    break;
                case 'comment':
                    $comment = (string) $request->post('table_comment', '');
                    $driver->setTableComment($ctx['database'], $ctx['table'], $comment, $schema);
                    $audit->log($ctx['serverId'], $ctx['database'], 'comment_table', $ctx['table']);
                    $this->flash('success', 'Table comment updated.');
                    break;
                case 'maintenance':
                    $maintOp = (string) $request->post('maint_op', 'ANALYZE');
                    $res = $driver->runMaintenance($ctx['database'], $ctx['table'], $maintOp, $schema);
                    $this->session->set('last_maint_result', $res);
                    $this->flash('success', "Maintenance operation '{$maintOp}' executed.");
                    break;
                case 'reset_autoinc':
                    if ($driver->getDriverName() === 'pgsql') {
                        $qTbl = ($schema ?: 'public') . '.' . $ctx['table'];
                        $driver->getPdo()->exec("DO \$\$ DECLARE s text; BEGIN SELECT pg_get_serial_sequence(" . $driver->getPdo()->quote($qTbl) . ", a.attname) INTO s FROM pg_attribute a JOIN pg_class c ON c.oid=a.attrelid JOIN pg_namespace n ON n.oid=c.relnamespace WHERE c.relname=" . $driver->getPdo()->quote($ctx['table']) . " AND n.nspname=" . $driver->getPdo()->quote($schema ?: 'public') . " AND a.attnum>0 LIMIT 1; IF s IS NOT NULL THEN PERFORM setval(s, 1, false); END IF; END \$\$;");
                    } else {
                        $qTbl = $driver->quoteIdentifier($ctx['database']) . '.' . $driver->quoteIdentifier($ctx['table']);
                        $driver->getPdo()->exec("ALTER TABLE {$qTbl} AUTO_INCREMENT = 1");
                    }
                    $this->flash('success', 'Auto-increment / sequence reset attempted.');
                    break;
                case 'truncate':
                    $driver->truncateTable($ctx['database'], $ctx['table'], $schema);
                    $audit->log($ctx['serverId'], $ctx['database'], 'truncate_table', $ctx['table']);
                    $this->flash('success', "Table '{$ctx['table']}' truncated.");
                    break;
                case 'drop':
                    $driver->dropTable($ctx['database'], $ctx['table'], $schema);
                    $audit->log($ctx['serverId'], $ctx['database'], 'drop_table', $ctx['table']);
                    $this->flash('success', "Table '{$ctx['table']}' dropped.");
                    return Response::redirect($this->url('/database', [
                        'server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema'],
                    ]));
                default:
                    $this->flash('danger', 'Unknown operation.');
            }
        } catch (\Throwable $e) {
            $this->flash('danger', 'Operation failed: ' . $e->getMessage());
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

        return $this->renderPage('table/triggers', [
            'title' => $ctx['table'] . ' — Triggers',
            'triggers' => $this->safeCall(fn () => $driver->listTriggers($ctx['database'], $ctx['table'], $schema), [], 'triggers'),
            'driverName' => $driver->getDriverName(),
        ], $ctx, 'triggers', 'table');
    }

    public function dropTrigger(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/table/triggers', [
            'server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema'], 'table' => $ctx['table'],
        ]);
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
        $schema = $driver->supportsSchemas() ? ($ctx['schema'] ?: 'public') : null;
        try {
            $driver->dropTrigger($ctx['database'], $ctx['table'], trim((string) $request->post('name', '')), $schema);
            $this->flash('success', 'Trigger dropped (associated trigger functions preserved).');
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }
        return Response::redirect($redirect);
    }
}
