<?php

declare(strict_types=1);

namespace App\Services;

use App\Security\Session;

/**
 * Manages session-scoped SQL query history without storing credentials.
 */
final class SqlHistoryService
{
    private const SESSION_KEY = 'sql_history';
    private const MAX_ENTRIES = 50;

    public function __construct(private Session $session)
    {
    }

    public function record(
        string $serverId,
        string $database,
        string $schema,
        string $sql,
        string $status,
        float $durationMs = 0.0,
        int $rowCount = 0,
        string $error = ''
    ): void {
        $sql = trim($sql);
        if ($sql === '') {
            return;
        }

        $history = $this->session->get(self::SESSION_KEY, []);
        if (!is_array($history)) {
            $history = [];
        }

        $history[] = [
            'id' => bin2hex(random_bytes(4)),
            'time' => date('Y-m-d H:i:s'),
            'server' => $serverId,
            'database' => $database,
            'schema' => $schema,
            'sql' => $sql,
            'status' => $status,
            'duration_ms' => round($durationMs, 2),
            'row_count' => $rowCount,
            'error' => mb_strimwidth($error, 0, 200, '…'),
        ];

        if (count($history) > self::MAX_ENTRIES) {
            $history = array_slice($history, -self::MAX_ENTRIES);
        }

        $this->session->set(self::SESSION_KEY, $history);
    }

    public function all(string $serverFilter = '', string $search = ''): array
    {
        $history = $this->session->get(self::SESSION_KEY, []);
        if (!is_array($history)) {
            return [];
        }
        $rev = array_reverse($history);
        $sLower = mb_strtolower(trim($search));
        return array_values(array_filter($rev, static function (array $h) use ($serverFilter, $sLower): bool {
            if ($serverFilter !== '' && ($h['server'] ?? '') !== $serverFilter) {
                return false;
            }
            if ($sLower !== '' && !str_contains(mb_strtolower((string) ($h['sql'] ?? '')), $sLower)) {
                return false;
            }
            return true;
        }));
    }

    public function deleteEntry(string $id): void
    {
        $history = $this->session->get(self::SESSION_KEY, []);
        if (!is_array($history)) {
            return;
        }
        $history = array_values(array_filter(
            $history,
            static fn (array $h): bool => ($h['id'] ?? '') !== $id
        ));
        $this->session->set(self::SESSION_KEY, $history);
    }

    public function clear(): void
    {
        $this->session->remove(self::SESSION_KEY);
    }
}
