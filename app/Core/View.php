<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Renders PHP templates with isolated scope and HTML escaping helpers.
 */
final class View
{
    private string $viewsPath;
    private array $globals = [];

    public function __construct(string $viewsPath, array $globals = [])
    {
        $this->viewsPath = rtrim($viewsPath, '/');
        $this->globals = $globals;
    }

    public function share(string $key, mixed $value): void
    {
        $this->globals[$key] = $value;
    }

    public function render(string $template, array $data = []): string
    {
        $file = $this->viewsPath . '/' . ltrim($template, '/') . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException("View not found: {$template}");
        }

        $vars = array_merge($this->globals, $data);
        $e = static fn (mixed $v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $view = $this;

        extract($vars, EXTR_SKIP);
        ob_start();
        require $file;
        return (string) ob_get_clean();
    }

    public function renderWithLayout(string $layout, string $template, array $data = []): string
    {
        $content = $this->render($template, $data);
        return $this->render($layout, array_merge($data, ['content' => $content]));
    }
}
