<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\AppUserService;
use App\Services\SavedQueryService;
use App\Services\SqlExecutionService;
use App\Services\SqlHistoryService;
use App\Services\SqlResultFormatter;

/**
 * Interactive SQL workspace controller coordinating execution, history, saved queries, hints, EXPLAIN, and export.
 */
final class SqlController extends BaseController
{
    public function index(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $driver = $this->requireDriver($ctx['serverId'], $ctx['database'] ?: null);
        if ($driver instanceof Response) {
            return $driver;
        }

        $scope = $ctx['table'] !== '' ? 'table' : ($ctx['database'] !== '' ? 'database' : 'server');
        $defaultSql = '';
        if ($ctx['table'] !== '') {
            $qTable = $driver->supportsSchemas()
                ? $driver->quoteIdentifier($ctx['schema'] ?: 'public') . '.' . $driver->quoteIdentifier($ctx['table'])
                : $driver->quoteIdentifier($ctx['table']);
            $defaultSql = "SELECT * FROM {$qTable} LIMIT 25;";
        }

        $sql = (string) ($request->post('sql') ?? $request->query('sql') ?? $defaultSql);
        $action = (string) $request->post('sql_action', 'execute');
        $results = null;
        $totalDuration = 0.0;
        $error = null;

        $historyService = new SqlHistoryService($this->session);
        $savedService = new SavedQueryService($this->config['paths']['connections']);

        if ($request->isPost()) {
            $fallback = $this->url('/sql', [
                'server' => $ctx['serverId'],
                'db' => $ctx['database'],
                'schema' => $ctx['schema'],
                'table' => $ctx['table'],
            ]);
            if ($err = $this->verifyCsrfOrRedirect($request, $fallback)) {
                return $err;
            }

            $execService = new SqlExecutionService();
            $execSql = $sql;

            try {
                if ($this->appUserService()->getCurrentRole() === AppUserService::ROLE_READONLY) {
                    foreach ($execService->splitStatements($execSql, $driver->getDriverName()) as $st) {
                        if (!preg_match('/^\s*(SELECT|SHOW|DESCRIBE|DESC|EXPLAIN|WITH)\b/i', $st)) {
                            throw new \RuntimeException('Readonly application role permits only SELECT, SHOW, DESCRIBE, EXPLAIN, and WITH queries.');
                        }
                    }
                }

                if ($action === 'explain') {
                    $execSql = $execService->buildExplainSql($sql, $driver->getDriverName(), 'default');
                } elseif ($action === 'explain_json') {
                    $execSql = $execService->buildExplainSql($sql, $driver->getDriverName(), 'json');
                } elseif ($action === 'explain_analyze') {
                    $execSql = $execService->buildExplainSql($sql, $driver->getDriverName(), 'analyze');
                }

                $outcome = $execService->execute($driver, $execSql);
                $results = $outcome['statements'];
                $totalDuration = $outcome['total_duration_ms'];

                $lastWithRows = null;
                $totalRows = 0;
                foreach ($results as $entry) {
                    $totalRows += (int) ($entry['result']['row_count'] ?? 0);
                    if (!empty($entry['result']['has_result_set'])) {
                        $lastWithRows = $entry['result'];
                    }
                }
                if ($lastWithRows !== null) {
                    $this->session->set('last_sql_result', [
                        'columns' => $lastWithRows['columns'],
                        'rows' => $lastWithRows['rows'],
                    ]);
                }

                $historyService->record(
                    $ctx['serverId'],
                    $ctx['database'],
                    $ctx['schema'],
                    $execSql,
                    'success',
                    $totalDuration,
                    $totalRows
                );
            } catch (\Throwable $e) {
                $error = $e->getMessage();
                $historyService->record(
                    $ctx['serverId'],
                    $ctx['database'],
                    $ctx['schema'],
                    $execSql,
                    'error',
                    0.0,
                    0,
                    $error
                );
            }
        }

        $histQ = trim((string) $request->query('history_q', ''));
        $histServer = trim((string) $request->query('history_server', ''));
        $savedQ = trim((string) $request->query('saved_q', ''));

        return $this->renderPage('sql/index', [
            'title' => 'SQL',
            'sql' => $sql,
            'results' => $results,
            'totalDuration' => $totalDuration,
            'error' => $error,
            'history' => $historyService->all($histServer, $histQ),
            'histQ' => $histQ,
            'histServer' => $histServer,
            'savedQueries' => $savedService->listAll($savedQ),
            'savedQ' => $savedQ,
            'driverName' => $driver->getDriverName(),
        ], $ctx, 'sql', $scope);
    }

    public function clearHistory(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/sql', [
            'server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema'], 'table' => $ctx['table'],
        ]);
        if ($err = $this->verifyCsrfOrRedirect($request, $redirect)) {
            return $err;
        }
        (new SqlHistoryService($this->session))->clear();
        $this->flash('info', 'SQL query history cleared.');
        return Response::redirect($redirect);
    }

    public function deleteHistoryEntry(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/sql', [
            'server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema'], 'table' => $ctx['table'],
        ]);
        if ($err = $this->verifyCsrfOrRedirect($request, $redirect)) {
            return $err;
        }
        (new SqlHistoryService($this->session))->deleteEntry(trim((string) $request->post('id', '')));
        return Response::redirect($redirect);
    }

    public function saveQuery(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/sql', [
            'server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema'], 'table' => $ctx['table'],
        ]);
        if ($err = $this->verifyCsrfOrRedirect($request, $redirect)) {
            return $err;
        }
        $svc = new SavedQueryService($this->config['paths']['connections']);
        try {
            $svc->save(
                trim((string) $request->post('id', '')),
                trim((string) $request->post('title', '')),
                trim((string) $request->post('group', 'General')),
                (string) $request->post('sql', ''),
                $ctx['serverId'],
                $ctx['database']
            );
            $this->flash('success', 'Query saved.');
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }
        return Response::redirect($redirect);
    }

    public function deleteSavedQuery(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/sql', [
            'server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema'], 'table' => $ctx['table'],
        ]);
        if ($err = $this->verifyCsrfOrRedirect($request, $redirect)) {
            return $err;
        }
        (new SavedQueryService($this->config['paths']['connections']))->delete(trim((string) $request->post('id', '')));
        $this->flash('info', 'Saved query removed.');
        return Response::redirect($redirect);
    }

    public function hintsAjax(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        if ($ctx['database'] === '') {
            return Response::json(['tables' => [], 'databases' => [], 'schemas' => []]);
        }

        $cacheKey = 'sql_hints_' . $ctx['serverId'] . '_' . $ctx['database'] . '_' . $ctx['schema'];
        $cached = $this->session->get($cacheKey);
        if (is_array($cached) && ($cached['ts'] ?? 0) > (time() - 120)) {
            return Response::json($cached['payload']);
        }

        try {
            $driver = $this->requireDriver($ctx['serverId'], $ctx['database']);
            if ($driver instanceof Response) {
                return Response::json(['tables' => []], 401);
            }
            $schema = $driver->supportsSchemas() ? ($ctx['schema'] ?: 'public') : null;
            $tables = $driver->listTables($ctx['database'], $schema);
            $hints = [];
            foreach (array_slice($tables, 0, 100) as $tbl) {
                $tName = (string) $tbl['name'];
                $cols = array_column($driver->getTableStructure($ctx['database'], $tName, $schema), 'name');
                $hints[$tName] = $cols;
            }
            $payload = [
                'tables' => $hints,
                'databases' => array_column($driver->listDatabases(), 'name'),
                'schemas' => $driver->supportsSchemas() ? array_column($driver->listSchemas($ctx['database']), 'name') : [],
            ];
            $this->session->set($cacheKey, ['ts' => time(), 'payload' => $payload]);
            return Response::json($payload);
        } catch (\Throwable) {
            return Response::json(['tables' => [], 'databases' => [], 'schemas' => []]);
        }
    }

    public function exportResult(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $fallback = $this->url('/sql', [
            'server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema'], 'table' => $ctx['table'],
        ]);
        if ($err = $this->verifyCsrfOrRedirect($request, $fallback)) {
            return $err;
        }

        $last = $this->session->get('last_sql_result');
        if (!is_array($last) || empty($last['columns'])) {
            $this->flash('danger', 'No SQL result set available to export.');
            return Response::redirect($fallback);
        }

        $format = strtolower((string) $request->post('format', 'csv'));
        $columns = (array) $last['columns'];
        $rows = (array) $last['rows'];

        if ($format === 'json') {
            $json = SqlResultFormatter::toJson($columns, $rows);
            return new Response($json, 200, [
                'Content-Type' => 'application/json; charset=utf-8',
                'Content-Disposition' => 'attachment; filename="query_result.json"',
            ]);
        }

        if (!headers_sent()) {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="query_result.csv"');
            header('X-Content-Type-Options: nosniff');
        }
        SqlResultFormatter::streamCsv($columns, $rows);
        exit;
    }
}
