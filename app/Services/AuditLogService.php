<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Records structural/DDL operations to storage/logs/audit.log without exposing credentials.
 */
final class AuditLogService
{
    public function __construct(private string $logsDir)
    {
    }

    public function log(string $serverId, string $database, string $action, string $target, string $status = 'ok'): void
    {
        if (!is_dir($this->logsDir)) {
            @mkdir($this->logsDir, 0775, true);
        }
        $file = rtrim($this->logsDir, '/') . '/audit.log';
        $line = sprintf(
            "[%s] server=%s db=%s action=%s target=%s status=%s\n",
            date('c'),
            $serverId,
            $database !== '' ? $database : '-',
            $action,
            $target,
            $status
        );
        @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
    }
}
