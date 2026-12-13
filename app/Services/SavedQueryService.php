<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Manages saved SQL queries organized by folder/group in storage/connections/saved_queries.json.
 */
final class SavedQueryService
{
    private string $filePath;

    public function __construct(string $connectionsDir)
    {
        $this->filePath = rtrim($connectionsDir, '/') . '/saved_queries.json';
    }

    public function listAll(string $search = '', string $group = ''): array
    {
        $all = $this->loadRaw();
        $searchLower = mb_strtolower(trim($search));
        $groupLower = mb_strtolower(trim($group));

        $out = [];
        foreach ($all as $item) {
            if ($groupLower !== '' && mb_strtolower((string) ($item['group'] ?? '')) !== $groupLower) {
                continue;
            }
            if ($searchLower !== '') {
                $hay = mb_strtolower(($item['title'] ?? '') . ' ' . ($item['sql'] ?? '') . ' ' . ($item['group'] ?? ''));
                if (!str_contains($hay, $searchLower)) {
                    continue;
                }
            }
            $out[] = $item;
        }
        return $out;
    }

    public function save(string $id, string $title, string $group, string $sql, string $server = '', string $database = ''): string
    {
        $title = trim($title);
        $sql = trim($sql);
        if ($title === '' || $sql === '') {
            throw new \InvalidArgumentException('Query title and SQL content are required.');
        }

        $all = $this->loadRaw();
        if ($id === '' || !isset($all[$id])) {
            $id = 'q_' . bin2hex(random_bytes(5));
        }

        $all[$id] = [
            'id' => $id,
            'title' => $title,
            'group' => trim($group) ?: 'General',
            'sql' => $sql,
            'server' => $server,
            'database' => $database,
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        $this->writeRaw($all);
        return $id;
    }

    public function delete(string $id): void
    {
        $all = $this->loadRaw();
        unset($all[$id]);
        $this->writeRaw($all);
    }

    private function loadRaw(): array
    {
        if (!is_file($this->filePath) || !is_readable($this->filePath)) {
            return [];
        }
        $data = json_decode((string) file_get_contents($this->filePath), true);
        return is_array($data) ? $data : [];
    }

    private function writeRaw(array $data): void
    {
        $dir = dirname($this->filePath);
        if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) {
            throw new \RuntimeException("Unable to create saved queries directory: {$dir}");
        }
        $encoded = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($encoded === false || @file_put_contents($this->filePath, $encoded, LOCK_EX) === false) {
            throw new \RuntimeException("Unable to write saved queries file: {$this->filePath}");
        }
        @chmod($this->filePath, 0660);
    }
}
