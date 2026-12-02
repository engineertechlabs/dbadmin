<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Manages safe temporary files inside storage/tmp/ with path-traversal protection and cleanup.
 */
final class TemporaryFileManager
{
    /** @var string[] */
    private array $created = [];

    public function __construct(private string $tmpDir)
    {
        if (!is_dir($this->tmpDir)) {
            @mkdir($this->tmpDir, 0770, true);
        }
        register_shutdown_function([$this, 'cleanupAll']);
    }

    public function createTempFile(string $prefix = 'uda_', string $ext = ''): string
    {
        $safePrefix = preg_replace('/[^a-zA-Z0-9_-]/', '', $prefix) ?: 'uda_';
        $safeExt = $ext !== '' ? '.' . (preg_replace('/[^a-zA-Z0-9]/', '', $ext) ?: 'tmp') : '';
        $name = $safePrefix . bin2hex(random_bytes(8)) . $safeExt;
        $path = rtrim($this->tmpDir, '/') . '/' . $name;
        touch($path);
        @chmod($path, 0600);
        $this->created[] = $path;
        return $path;
    }

    public function remove(string $path): void
    {
        if (is_file($path)) {
            @unlink($path);
        }
    }

    public function cleanupAll(): void
    {
        foreach ($this->created as $path) {
            $this->remove($path);
        }
        $this->created = [];
    }
}
