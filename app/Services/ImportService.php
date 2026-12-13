<?php

declare(strict_types=1);

namespace App\Services;

use App\Database\DatabaseDriverInterface;

/**
 * Validates and imports SQL, CSV, JSON, and XML files into PostgreSQL or MariaDB/MySQL.
 */
final class ImportService
{
    public function importSqlFile(
        DatabaseDriverInterface $driver,
        string $filePath,
        bool $useTransaction = true
    ): array {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new \RuntimeException('SQL file is not readable.');
        }

        $sql = file_get_contents($filePath);
        if ($sql === false) {
            throw new \RuntimeException('Failed to read SQL file.');
        }

        $execService = new SqlExecutionService();
        $statements = $execService->splitStatements($sql, $driver->getDriverName());
        if (empty($statements)) {
            return ['statements_executed' => 0];
        }

        $pdo = $driver->getPdo();
        $executed = 0;

        if ($useTransaction) {
            $pdo->beginTransaction();
        }

        try {
            foreach ($statements as $idx => $stmtSql) {
                $pdo->exec($stmtSql);
                $executed++;
            }
            if ($useTransaction && $pdo->inTransaction()) {
                $pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($useTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw new \RuntimeException(
                sprintf('SQL import failed at statement #%d: %s', $executed + 1, $e->getMessage()),
                0,
                $e
            );
        }

        return ['statements_executed' => $executed];
    }

    public function importCsvFile(
        DatabaseDriverInterface $driver,
        string $filePath,
        string $database,
        string $table,
        bool $hasHeader = true,
        ?string $schema = null,
        string $delimiter = ',',
        string $enclosure = '"'
    ): array {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new \RuntimeException('CSV file is not readable.');
        }

        $handle = fopen($filePath, 'r');
        if ($handle === false) {
            throw new \RuntimeException('Failed to open CSV file.');
        }

        $columns = array_column($driver->getTableStructure($database, $table, $schema), 'name');
        $inserted = 0;
        $pdo = $driver->getPdo();
        $pdo->beginTransaction();

        try {
            $header = $hasHeader ? fgetcsv($handle, 0, $delimiter, $enclosure) : $columns;
            if (!is_array($header)) {
                throw new \RuntimeException('CSV file appears empty.');
            }
            $header = array_map('trim', $header);

            while (($row = fgetcsv($handle, 0, $delimiter, $enclosure)) !== false) {
                if ($row === [null] || count($row) === 0) {
                    continue;
                }
                $data = [];
                foreach ($header as $idx => $colName) {
                    if (!in_array($colName, $columns, true) || !array_key_exists($idx, $row)) {
                        continue;
                    }
                    $val = $row[$idx];
                    $data[$colName] = ($val === 'NULL') ? null : $val;
                }
                if (!empty($data)) {
                    $driver->insertRecord($database, $table, $data, $schema);
                    $inserted++;
                }
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            fclose($handle);
            throw $e;
        }

        fclose($handle);
        return ['rows_inserted' => $inserted];
    }

    public function importJsonFile(
        DatabaseDriverInterface $driver,
        string $filePath,
        string $database,
        string $table,
        ?string $schema = null
    ): array {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new \RuntimeException('JSON file is not readable.');
        }
        $raw = file_get_contents($filePath);
        if ($raw === false) {
            throw new \RuntimeException('Failed to read JSON file.');
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            throw new \InvalidArgumentException('Invalid JSON file: expected an array of row objects.');
        }

        $columns = array_column($driver->getTableStructure($database, $table, $schema), 'name');
        $pdo = $driver->getPdo();
        $inserted = 0;
        $pdo->beginTransaction();

        try {
            foreach ($decoded as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $data = [];
                foreach ($row as $k => $v) {
                    if (!in_array((string) $k, $columns, true)) {
                        continue;
                    }
                    if (is_array($v)) {
                        $data[(string) $k] = json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    } else {
                        $data[(string) $k] = $v;
                    }
                }
                if (!empty($data)) {
                    $driver->insertRecord($database, $table, $data, $schema);
                    $inserted++;
                }
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return ['rows_inserted' => $inserted];
    }

    public function importXmlFile(
        DatabaseDriverInterface $driver,
        string $filePath,
        string $database,
        string $table,
        ?string $schema = null
    ): array {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new \RuntimeException('XML file is not readable.');
        }
        $raw = file_get_contents($filePath);
        if ($raw === false) {
            throw new \RuntimeException('Failed to read XML file.');
        }
        if (preg_match('/<!(?:DOCTYPE|ENTITY)\b/i', $raw)) {
            throw new \InvalidArgumentException('XML DOCTYPE/ENTITY declarations are rejected for XXE protection.');
        }
        if (!function_exists('simplexml_load_string') || !function_exists('libxml_use_internal_errors')) {
            throw new \RuntimeException('PHP SimpleXML/LibXML extensions (php-xml) are required for XML import.');
        }

        $prevUseErrors = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($raw, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($prevUseErrors);

        if ($xml === false) {
            throw new \InvalidArgumentException('Invalid XML document.');
        }

        $columns = array_column($driver->getTableStructure($database, $table, $schema), 'name');
        $pdo = $driver->getPdo();
        $inserted = 0;
        $pdo->beginTransaction();

        try {
            $rowNodes = $xml->xpath('//row') ?: [];
            foreach ($rowNodes as $rowNode) {
                $data = [];
                foreach ($rowNode->column as $colNode) {
                    $colName = (string) ($colNode['name'] ?? '');
                    if ($colName === '' || !in_array($colName, $columns, true)) {
                        continue;
                    }
                    $isNull = strtolower((string) ($colNode['null'] ?? '')) === 'true';
                    $data[$colName] = $isNull ? null : (string) $colNode;
                }
                if (!empty($data)) {
                    $driver->insertRecord($database, $table, $data, $schema);
                    $inserted++;
                }
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return ['rows_inserted' => $inserted];
    }
}
