<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\AuditLogService;
use App\Services\BackupService;
use App\Services\ExportService;
use App\Services\ImportService;
use App\Services\TemporaryFileManager;

/**
 * Handles SQL, CSV, JSON, XML, and native backup/restore import & export.
 */
final class ImportExportController extends BaseController
{
    private const MAX_UPLOAD_BYTES = 33554432; // 32 MiB

    public function exportPage(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $driver = $this->requireDriver($ctx['serverId'], $ctx['database']);
        if ($driver instanceof Response) {
            return $driver;
        }
        $schema = $driver->supportsSchemas() ? ($ctx['schema'] ?: 'public') : null;
        $tables = $driver->listTables($ctx['database'], $schema);
        $scope = $ctx['table'] !== '' ? 'table' : 'database';

        $tmpManager = new TemporaryFileManager($this->config['paths']['tmp']);
        $backupService = new BackupService($tmpManager);

        return $this->renderPage('import_export/export', [
            'title' => 'Export',
            'tables' => $tables,
            'driverName' => $driver->getDriverName(),
            'utilities' => $backupService->getAvailableUtilities(),
        ], $ctx, 'export', $scope);
    }

    public function exportRun(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $fallback = $this->url('/export', ['server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema'], 'table' => $ctx['table']]);
        if ($err = $this->verifyCsrfOrRedirect($request, $fallback)) {
            return $err;
        }
        $driver = $this->requireDriver($ctx['serverId'], $ctx['database']);
        if ($driver instanceof Response) {
            return $driver;
        }
        $schema = $driver->supportsSchemas() ? ($ctx['schema'] ?: 'public') : null;
        $format = strtolower((string) $request->post('format', 'sql'));
        $compression = strtolower((string) $request->post('compression', 'none'));
        $rowLimit = max(0, (int) $request->post('row_limit', 0));
        $selectedTables = (array) $request->post('tables', []);
        if (empty($selectedTables) && $ctx['table'] !== '') {
            $selectedTables = [$ctx['table']];
        }

        $baseName = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $ctx['table'] !== '' ? $ctx['table'] : $ctx['database']);
        $audit = new AuditLogService($this->config['paths']['logs']);

        // Native backup (pg_dump / mariadb-dump)
        if ($format === 'native' || $format === 'native_custom') {
            $creds = $this->session->get('server_credentials', []);
            $srvCred = $creds[$ctx['serverId']] ?? null;
            if ($srvCred === null) {
                $this->flash('danger', 'Active server credentials required for native backup.');
                return Response::redirect($fallback);
            }
            $tmpManager = new TemporaryFileManager($this->config['paths']['tmp']);
            $backup = new BackupService($tmpManager);
            $mode = $format === 'native_custom' ? 'custom' : (string) $request->post('native_mode', 'full');
            $targetTable = count($selectedTables) === 1 && $ctx['table'] !== '' ? (string) $selectedTables[0] : null;
            try {
                $outFile = $backup->createNativeBackup(
                    $ctx['serverConfig'],
                    (string) $srvCred['username'],
                    (string) $srvCred['password'],
                    $ctx['database'],
                    $mode,
                    $targetTable
                );
                $ext = $format === 'native_custom' ? 'dump' : 'sql';
                $audit->log($ctx['serverId'], $ctx['database'], 'native_backup', $baseName . '.' . $ext);
                if (!headers_sent()) {
                    header('Content-Type: application/octet-stream');
                    header('Content-Disposition: attachment; filename="' . $baseName . '.' . $ext . '"');
                    header('Content-Length: ' . filesize($outFile));
                    header('X-Content-Type-Options: nosniff');
                }
                readfile($outFile);
                $tmpManager->remove($outFile);
                exit;
            } catch (\Throwable $e) {
                $this->flash('danger', 'Native backup failed: ' . $e->getMessage());
                return Response::redirect($fallback);
            }
        }

        if (empty($selectedTables)) {
            $this->flash('danger', 'Please select at least one table to export.');
            return Response::redirect($fallback);
        }

        $export = new ExportService();
        $ext = match ($format) {
            'csv' => 'csv',
            'json' => 'json',
            'xml' => 'xml',
            default => 'sql',
        };
        $mime = match ($format) {
            'csv' => 'text/csv; charset=utf-8',
            'json' => 'application/json; charset=utf-8',
            'xml' => 'application/xml; charset=utf-8',
            default => 'application/sql; charset=utf-8',
        };

        $filename = $baseName . '.' . $ext . ($compression === 'gzip' ? '.gz' : '');
        $audit->log($ctx['serverId'], $ctx['database'], 'export_' . $format, $filename);

        ob_start();
        if ($format === 'csv') {
            $delim = (string) $request->post('csv_delimiter', ',');
            if ($delim === '\t') {
                $delim = "\t";
            }
            $encl = (string) $request->post('csv_enclosure', '"');
            $hdr = (bool) $request->post('csv_header', true);
            $export->streamTableCsv($driver, $ctx['database'], (string) $selectedTables[0], $schema, $delim, $encl, $hdr, $rowLimit);
        } elseif ($format === 'json') {
            $export->streamJsonExport($driver, $ctx['database'], $selectedTables, $schema, $rowLimit);
        } elseif ($format === 'xml') {
            $export->streamXmlExport($driver, $ctx['database'], $selectedTables, $schema, $rowLimit);
        } else {
            $includeStructure = (bool) $request->post('include_structure', true);
            $includeData = (bool) $request->post('include_data', true);
            $export->streamSqlExport($driver, $ctx['database'], $selectedTables, $includeStructure, $includeData, $schema, $rowLimit);
        }
        $payload = (string) ob_get_clean();

        if ($compression === 'gzip' && function_exists('gzencode')) {
            $payload = gzencode($payload, 6) ?: $payload;
            $mime = 'application/gzip';
        }

        if (!headers_sent()) {
            header('Content-Type: ' . $mime);
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('X-Content-Type-Options: nosniff');
        }
        echo $payload;
        exit;
    }

    public function importPage(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $driver = $this->requireDriver($ctx['serverId'], $ctx['database']);
        if ($driver instanceof Response) {
            return $driver;
        }
        $schema = $driver->supportsSchemas() ? ($ctx['schema'] ?: 'public') : null;
        $tables = $driver->listTables($ctx['database'], $schema);
        $scope = $ctx['table'] !== '' ? 'table' : 'database';

        $tmpManager = new TemporaryFileManager($this->config['paths']['tmp']);
        $backupService = new BackupService($tmpManager);

        return $this->renderPage('import_export/import', [
            'title' => 'Import',
            'tables' => $tables,
            'driverName' => $driver->getDriverName(),
            'utilities' => $backupService->getAvailableUtilities(),
            'uploadMax' => ini_get('upload_max_filesize') ?: '40M',
            'postMax' => ini_get('post_max_size') ?: '40M',
        ], $ctx, 'import', $scope);
    }

    public function importRun(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        $redirect = $this->url('/import', ['server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema'], 'table' => $ctx['table']]);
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

        $file = $request->file('import_file');
        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $this->flash('danger', 'Please upload a valid file within PHP upload limits.');
            return Response::redirect($redirect);
        }
        if ((int) ($file['size'] ?? 0) > self::MAX_UPLOAD_BYTES) {
            $this->flash('danger', 'Uploaded file exceeds the 32 MiB application limit.');
            return Response::redirect($redirect);
        }

        $origName = (string) ($file['name'] ?? '');
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $allowed = ['sql', 'csv', 'json', 'xml', 'gz', 'dump', 'backup'];
        if (!in_array($ext, $allowed, true)) {
            $this->flash('danger', 'Unsupported file extension. Allowed: ' . implode(', ', $allowed));
            return Response::redirect($redirect);
        }

        $tmpManager = new TemporaryFileManager($this->config['paths']['tmp']);
        $workFile = (string) $file['tmp_name'];

        // Transparently decompress .gz files into storage/tmp/
        if ($ext === 'gz' && function_exists('gzopen')) {
            $innerExt = strtolower(pathinfo(substr($origName, 0, -3), PATHINFO_EXTENSION)) ?: 'sql';
            if (!in_array($innerExt, ['sql', 'csv', 'json', 'xml'], true)) {
                $this->flash('danger', 'Unsupported compressed inner format.');
                return Response::redirect($redirect);
            }
            $decompressed = $tmpManager->createTempFile('imp_', $innerExt);
            $gz = gzopen($workFile, 'rb');
            $out = fopen($decompressed, 'wb');
            if ($gz && $out) {
                while (!gzeof($gz)) {
                    fwrite($out, (string) gzread($gz, 65536));
                }
                gzclose($gz);
                fclose($out);
            }
            $workFile = $decompressed;
            $ext = $innerExt;
        }

        $formatOverride = (string) $request->post('format', 'auto');
        $effectiveFormat = $formatOverride !== 'auto' ? $formatOverride : $ext;
        $audit = new AuditLogService($this->config['paths']['logs']);
        $importService = new ImportService();

        try {
            if ($effectiveFormat === 'native' || $effectiveFormat === 'native_custom' || $ext === 'dump' || $ext === 'backup') {
                $creds = $this->session->get('server_credentials', []);
                $srvCred = $creds[$ctx['serverId']] ?? null;
                if ($srvCred === null) {
                    throw new \RuntimeException('Active credentials required for native restore.');
                }
                $backup = new BackupService($tmpManager);
                $isCustom = ($effectiveFormat === 'native_custom' || $ext === 'dump' || $ext === 'backup');
                $backup->restoreNativeBackup(
                    $ctx['serverConfig'],
                    (string) $srvCred['username'],
                    (string) $srvCred['password'],
                    $ctx['database'],
                    $workFile,
                    $isCustom
                );
                $audit->log($ctx['serverId'], $ctx['database'], 'native_restore', $origName);
                $this->flash('success', "Native restore completed from '{$origName}'.");
            } elseif ($effectiveFormat === 'sql') {
                $useTx = (bool) $request->post('use_transaction', true);
                $res = $importService->importSqlFile($driver, $workFile, $useTx);
                $audit->log($ctx['serverId'], $ctx['database'], 'import_sql', $origName);
                $this->flash('success', "SQL import complete: {$res['statements_executed']} statement(s) executed.");
            } else {
                $targetTable = trim((string) ($request->post('target_table') ?: $ctx['table']));
                if ($targetTable === '') {
                    throw new \InvalidArgumentException('Target table is required for CSV/JSON/XML import.');
                }
                if ($effectiveFormat === 'csv') {
                    $hasHeader = (bool) $request->post('csv_has_header', true);
                    $delim = (string) $request->post('csv_delimiter', ',');
                    if ($delim === '\t') {
                        $delim = "\t";
                    }
                    $encl = (string) $request->post('csv_enclosure', '"');
                    $res = $importService->importCsvFile($driver, $workFile, $ctx['database'], $targetTable, $hasHeader, $schema, $delim, $encl);
                } elseif ($effectiveFormat === 'json') {
                    $res = $importService->importJsonFile($driver, $workFile, $ctx['database'], $targetTable, $schema);
                } elseif ($effectiveFormat === 'xml') {
                    $res = $importService->importXmlFile($driver, $workFile, $ctx['database'], $targetTable, $schema);
                } else {
                    throw new \InvalidArgumentException("Unsupported import format: {$effectiveFormat}");
                }
                $audit->log($ctx['serverId'], $ctx['database'], 'import_' . $effectiveFormat, $targetTable);
                $this->flash('success', strtoupper($effectiveFormat) . " import complete: {$res['rows_inserted']} row(s) inserted into '{$targetTable}'.");
            }
        } catch (\Throwable $e) {
            $this->flash('danger', 'Import failed: ' . $e->getMessage());
        }

        return Response::redirect($redirect);
    }
}
