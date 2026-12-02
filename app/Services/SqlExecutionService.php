<?php

declare(strict_types=1);

namespace App\Services;

use App\Database\DatabaseDriverInterface;

/**
 * Coordinates safe SQL statement splitting, execution, EXPLAIN, and result limits.
 */
final class SqlExecutionService
{
    public const MAX_SQL_BYTES = 1048576; // 1 MiB
    public const MAX_DISPLAY_ROWS = 1000;

    public function execute(
        DatabaseDriverInterface $driver,
        string $sql,
        int $maxRows = self::MAX_DISPLAY_ROWS
    ): array {
        if (strlen($sql) > self::MAX_SQL_BYTES) {
            throw new \InvalidArgumentException('SQL payload exceeds maximum allowed size (1 MiB).');
        }

        $statements = $this->splitStatements($sql, $driver->getDriverName());
        if (empty($statements)) {
            throw new \InvalidArgumentException('No SQL statements to execute.');
        }

        $executed = [];
        $totalDuration = 0.0;

        foreach ($statements as $index => $stmtSql) {
            try {
                $res = $driver->executeQuery($stmtSql);
                $totalDuration += (float) ($res['duration_ms'] ?? 0);
                $truncated = false;
                if (!empty($res['has_result_set']) && count($res['rows']) > $maxRows) {
                    $res['rows'] = array_slice($res['rows'], 0, $maxRows);
                    $truncated = true;
                }
                $res['truncated'] = $truncated;
                $executed[] = [
                    'index' => $index + 1,
                    'sql' => $stmtSql,
                    'result' => $res,
                ];
            } catch (\Throwable $e) {
                throw new \RuntimeException(
                    sprintf('Statement #%d failed: %s', $index + 1, $e->getMessage()),
                    0,
                    $e
                );
            }
        }

        return [
            'statements' => $executed,
            'total_duration_ms' => round($totalDuration, 2),
        ];
    }

    public function buildExplainSql(string $sql, string $driverName, string $mode = 'default'): string
    {
        $statements = $this->splitStatements($sql, $driverName);
        if (empty($statements)) {
            throw new \InvalidArgumentException('Enter a SQL statement to explain.');
        }
        $first = $statements[0];
        if (preg_match('/^\s*EXPLAIN\b/i', $first)) {
            return $first;
        }
        if ($driverName === 'mariadb' && $mode === 'json') {
            return 'EXPLAIN FORMAT=JSON ' . $first;
        }
        if ($mode === 'analyze') {
            return $driverName === 'pgsql'
                ? 'EXPLAIN (ANALYZE, BUFFERS) ' . $first
                : 'EXPLAIN ANALYZE ' . $first;
        }
        return 'EXPLAIN ' . $first;
    }

    /**
     * Splits SQL into individual statements, respecting quotes, comments, and PostgreSQL dollar-quoting.
     *
     * @return string[]
     */
    public function splitStatements(string $sql, string $driverName = 'mariadb'): array
    {
        $statements = [];
        $buf = '';
        $len = strlen($sql);
        $inSingle = false;
        $inDouble = false;
        $inLineComment = false;
        $inBlockComment = false;
        $dollarTag = null;

        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];
            $next = ($i + 1 < $len) ? $sql[$i + 1] : '';
            $prev = ($i > 0) ? $sql[$i - 1] : '';

            if ($inLineComment) {
                $buf .= $ch;
                if ($ch === "\n") {
                    $inLineComment = false;
                }
                continue;
            }

            if ($inBlockComment) {
                $buf .= $ch;
                if ($ch === '*' && $next === '/') {
                    $buf .= '/';
                    $i++;
                    $inBlockComment = false;
                }
                continue;
            }

            if ($dollarTag !== null) {
                $tagLen = strlen($dollarTag);
                if (substr($sql, $i, $tagLen) === $dollarTag) {
                    $buf .= $dollarTag;
                    $i += $tagLen - 1;
                    $dollarTag = null;
                    continue;
                }
                $buf .= $ch;
                continue;
            }

            if (!$inSingle && !$inDouble) {
                if ($ch === '-' && $next === '-') {
                    $inLineComment = true;
                    $buf .= '--';
                    $i++;
                    continue;
                }
                if ($driverName !== 'pgsql' && $ch === '#') {
                    $inLineComment = true;
                    $buf .= $ch;
                    continue;
                }
                if ($ch === '/' && $next === '*') {
                    $inBlockComment = true;
                    $buf .= '/*';
                    $i++;
                    continue;
                }
                if ($driverName === 'pgsql' && $ch === '$') {
                    if (preg_match('/^\$([A-Za-z_][A-Za-z0-9_]*)?\$/', substr($sql, $i), $m)) {
                        $dollarTag = $m[0];
                        $buf .= $dollarTag;
                        $i += strlen($dollarTag) - 1;
                        continue;
                    }
                }
            }

            if ($ch === "'" && !$inDouble && $prev !== '\\') {
                $inSingle = !$inSingle;
            } elseif ($ch === '"' && !$inSingle && $prev !== '\\') {
                $inDouble = !$inDouble;
            }

            if ($ch === ';' && !$inSingle && !$inDouble) {
                $trimmed = trim($buf);
                if ($trimmed !== '') {
                    $statements[] = $trimmed;
                }
                $buf = '';
            } else {
                $buf .= $ch;
            }
        }

        $tail = trim($buf);
        if ($tail !== '') {
            $statements[] = $tail;
        }

        return $statements;
    }
}
