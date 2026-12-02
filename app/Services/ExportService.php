<?php

declare(strict_types=1);

namespace App\Services;

use App\Database\DatabaseDriverInterface;

/**
 * Streams SQL, CSV, JSON, and XML exports safely for PostgreSQL and MariaDB/MySQL.
 */
final class ExportService
{
    public function streamTableCsv(
        DatabaseDriverInterface $driver,
        string $database,
        string $table,
        ?string $schema = null,
        string $delimiter = ',',
        string $enclosure = '"',
        bool $includeHeader = true,
        int $limit = 0
    ): void {
        $pdo = $driver->getPdo();
        $qualified = $this->qualifyTable($driver, $database, $table, $schema);
        $limitSql = $limit > 0 ? ' LIMIT ' . $limit : '';

        $out = fopen('php://output', 'w');
        if ($out === false) {
            throw new \RuntimeException('Unable to open output stream.');
        }

        $stmt = $pdo->query("SELECT * FROM {$qualified}{$limitSql}");
        $headerWritten = false;
        while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
            if ($includeHeader && !$headerWritten) {
                fputcsv($out, array_keys($row), $delimiter, $enclosure);
                $headerWritten = true;
            }
            $formatted = array_map(
                static fn (mixed $v): string => $v === null ? 'NULL' : (string) $v,
                array_values($row)
            );
            fputcsv($out, $formatted, $delimiter, $enclosure);
        }

        if ($includeHeader && !$headerWritten) {
            $cols = array_column($driver->getTableStructure($database, $table, $schema), 'name');
            if (!empty($cols)) {
                fputcsv($out, $cols, $delimiter, $enclosure);
            }
        }
        fclose($out);
    }

    public function streamJsonExport(
        DatabaseDriverInterface $driver,
        string $database,
        array $tables,
        ?string $schema = null,
        int $limit = 0
    ): void {
        $pdo = $driver->getPdo();
        $limitSql = $limit > 0 ? ' LIMIT ' . $limit : '';

        if (count($tables) === 1) {
            $qualified = $this->qualifyTable($driver, $database, (string) $tables[0], $schema);
            $rows = $pdo->query("SELECT * FROM {$qualified}{$limitSql}")->fetchAll(\PDO::FETCH_ASSOC);
            $cols = !empty($rows) ? array_keys($rows[0]) : array_column($driver->getTableStructure($database, (string) $tables[0], $schema), 'name');
            echo SqlResultFormatter::toJson($cols, $rows);
            return;
        }

        $bundle = [];
        foreach ($tables as $table) {
            $tName = (string) $table;
            $qualified = $this->qualifyTable($driver, $database, $tName, $schema);
            $rows = $pdo->query("SELECT * FROM {$qualified}{$limitSql}")->fetchAll(\PDO::FETCH_ASSOC);
            $bundle[$tName] = json_decode(SqlResultFormatter::toJson(!empty($rows) ? array_keys($rows[0]) : [], $rows), true);
        }
        echo json_encode($bundle, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
    }

    public function streamXmlExport(
        DatabaseDriverInterface $driver,
        string $database,
        array $tables,
        ?string $schema = null,
        int $limit = 0
    ): void {
        $pdo = $driver->getPdo();
        $limitSql = $limit > 0 ? ' LIMIT ' . $limit : '';
        $esc = static fn (string $v): string => htmlspecialchars($v, ENT_XML1 | ENT_COMPAT, 'UTF-8');

        echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
        echo "<database name=\"" . $esc($database) . "\" engine=\"" . $esc($driver->getDriverName()) . "\">\n";

        foreach ($tables as $table) {
            $tName = (string) $table;
            $qualified = $this->qualifyTable($driver, $database, $tName, $schema);
            echo "  <table name=\"" . $esc($tName) . "\">\n";
            $stmt = $pdo->query("SELECT * FROM {$qualified}{$limitSql}");
            while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                echo "    <row>\n";
                foreach ($row as $col => $val) {
                    if ($val === null) {
                        echo "      <column name=\"" . $esc((string) $col) . "\" null=\"true\" />\n";
                    } else {
                        $str = (string) $val;
                        $isBinary = !mb_check_encoding($str, 'UTF-8') || str_contains($str, "\0");
                        $outVal = $isBinary ? ('base64:' . base64_encode($str)) : $str;
                        echo "      <column name=\"" . $esc((string) $col) . "\">" . $esc($outVal) . "</column>\n";
                    }
                }
                echo "    </row>\n";
            }
            echo "  </table>\n";
        }
        echo "</database>\n";
    }

    public function streamSqlExport(
        DatabaseDriverInterface $driver,
        string $database,
        array $tables,
        bool $includeStructure = true,
        bool $includeData = true,
        ?string $schema = null,
        int $limit = 0
    ): void {
        $pdo = $driver->getPdo();
        $driverName = $driver->getDriverName();
        $limitSql = $limit > 0 ? ' LIMIT ' . $limit : '';

        echo "-- Unified DB Admin SQL Dump\n";
        echo "-- Engine: {$driverName} (" . $driver->getServerVersion() . ")\n";
        echo "-- Database: {$database}\n";
        if ($driverName === 'pgsql' && $schema !== null && $schema !== '') {
            echo "-- Schema: {$schema}\n";
        }
        echo "-- Generated: " . date('c') . "\n\n";

        if ($driverName === 'mariadb') {
            echo "SET FOREIGN_KEY_CHECKS=0;\n\n";
        }

        foreach ($tables as $table) {
            $table = (string) $table;
            $qualified = $this->qualifyTable($driver, $database, $table, $schema);

            echo "-- --------------------------------------------------------\n";
            echo "-- Table: {$qualified}\n";
            echo "-- --------------------------------------------------------\n\n";

            if ($includeStructure) {
                echo "DROP TABLE IF EXISTS {$qualified};\n";
                echo $driver->getTableCreateSql($database, $table, $schema) . "\n\n";
            }

            if ($includeData) {
                $stmt = $pdo->query("SELECT * FROM {$qualified}{$limitSql}");
                while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                    $cols = implode(', ', array_map(
                        static fn (string $c): string => $driver->quoteIdentifier($c),
                        array_keys($row)
                    ));
                    $vals = implode(', ', array_map(
                        static fn (mixed $v): string => $v === null ? 'NULL' : $pdo->quote((string) $v),
                        array_values($row)
                    ));
                    echo "INSERT INTO {$qualified} ({$cols}) VALUES ({$vals});\n";
                }
                echo "\n";
            }
        }

        if ($driverName === 'mariadb') {
            echo "SET FOREIGN_KEY_CHECKS=1;\n";
        }
    }

    private function qualifyTable(
        DatabaseDriverInterface $driver,
        string $database,
        string $table,
        ?string $schema
    ): string {
        if ($driver->supportsSchemas()) {
            return $driver->quoteIdentifier($schema ?: 'public') . '.' . $driver->quoteIdentifier($table);
        }
        return $driver->quoteIdentifier($database) . '.' . $driver->quoteIdentifier($table);
    }
}
