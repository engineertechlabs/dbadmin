<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Formats SQL result cells safely and streams CSV/JSON result exports.
 */
final class SqlResultFormatter
{
    public static function formatCell(mixed $value, int $maxLength = 200): array
    {
        if ($value === null) {
            return ['is_null' => true, 'is_binary' => false, 'display' => 'NULL', 'byte_length' => 0];
        }
        $str = (string) $value;
        $isBinary = !mb_check_encoding($str, 'UTF-8') || str_contains($str, "\0");
        if ($isBinary) {
            $len = strlen($str);
            return [
                'is_null' => false,
                'is_binary' => true,
                'display' => "[BLOB - {$len} B]",
                'byte_length' => $len,
            ];
        }
        return [
            'is_null' => false,
            'is_binary' => false,
            'display' => mb_strimwidth($str, 0, $maxLength, '…'),
            'byte_length' => strlen($str),
        ];
    }

    public static function streamCsv(array $columns, array $rows): void
    {
        $out = fopen('php://output', 'w');
        if ($out === false) {
            throw new \RuntimeException('Unable to open output stream.');
        }
        if (!empty($columns)) {
            fputcsv($out, $columns);
        }
        foreach ($rows as $row) {
            $line = [];
            foreach ($columns as $col) {
                $val = $row[$col] ?? null;
                if ($val === null) {
                    $line[] = 'NULL';
                } else {
                    $str = (string) $val;
                    $isBinary = !mb_check_encoding($str, 'UTF-8') || str_contains($str, "\0");
                    $line[] = $isBinary ? '[BLOB ' . strlen($str) . ' B]' : $str;
                }
            }
            fputcsv($out, $line);
        }
        fclose($out);
    }

    public static function toJson(array $columns, array $rows): string
    {
        $cleanRows = [];
        foreach ($rows as $row) {
            $item = [];
            foreach ($columns as $col) {
                $val = $row[$col] ?? null;
                if ($val === null) {
                    $item[$col] = null;
                } else {
                    $str = (string) $val;
                    $isBinary = !mb_check_encoding($str, 'UTF-8') || str_contains($str, "\0");
                    $item[$col] = $isBinary ? ('base64:' . base64_encode($str)) : $val;
                }
            }
            $cleanRows[] = $item;
        }
        return json_encode($cleanRows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';
    }
}
