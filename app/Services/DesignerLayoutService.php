<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Persists and validates Designer diagram layouts (table positions, zoom, pan, version)
 * inside storage/connections/designer_layouts.json without modifying database schemas.
 */
final class DesignerLayoutService
{
    private const VERSION = 1;
    private string $filePath;

    public function __construct(string $connectionsDir)
    {
        $this->filePath = rtrim($connectionsDir, '/') . '/designer_layouts.json';
    }

    /** @param string[] $validTables */
    public function load(string $serverId, string $database, string $schema, array $validTables): array
    {
        $all = $this->loadRaw();
        $key = $this->makeKey($serverId, $database, $schema);
        $entry = $all[$key] ?? null;
        if (!is_array($entry)) {
            return ['version' => self::VERSION, 'zoom' => 1.0, 'pan_x' => 0, 'pan_y' => 0, 'positions' => []];
        }

        // Support legacy format where positions were stored directly at root
        $rawPos = isset($entry['positions']) && is_array($entry['positions']) ? $entry['positions'] : $entry;
        $positions = [];
        foreach ($rawPos as $tbl => $coords) {
            if (!in_array((string) $tbl, $validTables, true) || !is_array($coords)) {
                continue;
            }
            $positions[(string) $tbl] = [
                'x' => max(0, min(5000, (int) ($coords['x'] ?? 0))),
                'y' => max(0, min(5000, (int) ($coords['y'] ?? 0))),
            ];
        }

        $zoom = (float) ($entry['zoom'] ?? 1.0);
        if ($zoom < 0.4 || $zoom > 2.0) {
            $zoom = 1.0;
        }

        return [
            'version' => (int) ($entry['version'] ?? self::VERSION),
            'zoom' => $zoom,
            'pan_x' => max(0, min(5000, (int) ($entry['pan_x'] ?? 0))),
            'pan_y' => max(0, min(5000, (int) ($entry['pan_y'] ?? 0))),
            'positions' => $positions,
        ];
    }

    /** @param string[] $validTables */
    public function save(
        string $serverId,
        string $database,
        string $schema,
        array $rawPositions,
        array $validTables,
        float $zoom = 1.0,
        int $panX = 0,
        int $panY = 0
    ): void {
        $positions = [];
        foreach ($rawPositions as $tbl => $coords) {
            if (!in_array((string) $tbl, $validTables, true) || !is_array($coords)) {
                continue;
            }
            $positions[(string) $tbl] = [
                'x' => max(0, min(5000, (int) ($coords['x'] ?? 0))),
                'y' => max(0, min(5000, (int) ($coords['y'] ?? 0))),
            ];
        }

        $all = $this->loadRaw();
        $all[$this->makeKey($serverId, $database, $schema)] = [
            'version' => self::VERSION,
            'zoom' => max(0.4, min(2.0, $zoom)),
            'pan_x' => max(0, min(5000, $panX)),
            'pan_y' => max(0, min(5000, $panY)),
            'positions' => $positions,
            'updated_at' => date('c'),
        ];

        $dir = dirname($this->filePath);
        if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) {
            throw new \RuntimeException("Unable to create designer layout directory: {$dir}");
        }
        $encoded = json_encode($all, JSON_PRETTY_PRINT);
        if ($encoded === false || @file_put_contents($this->filePath, $encoded, LOCK_EX) === false) {
            throw new \RuntimeException("Unable to write designer layout file: {$this->filePath}");
        }
        @chmod($this->filePath, 0660);
    }

    private function makeKey(string $serverId, string $database, string $schema): string
    {
        return $serverId . ':' . $database . ':' . $schema;
    }

    private function loadRaw(): array
    {
        if (!is_file($this->filePath) || !is_readable($this->filePath)) {
            return [];
        }
        $data = json_decode((string) file_get_contents($this->filePath), true);
        return is_array($data) ? $data : [];
    }
}
