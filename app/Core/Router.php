<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Simple HTTP router mapping method + path to controller callables.
 */
final class Router
{
    /** @var array<string, array<string, callable>> */
    private array $routes = [];

    public function get(string $path, callable $handler): void
    {
        $this->routes['GET'][$path] = $handler;
    }

    public function post(string $path, callable $handler): void
    {
        $this->routes['POST'][$path] = $handler;
    }

    public function dispatch(Request $request): Response
    {
        $method = $request->method() === 'HEAD' ? 'GET' : $request->method();
        $path = $request->path();

        $handler = $this->routes[$method][$path] ?? null;
        if ($handler === null) {
            if ($request->isAjax()) {
                return Response::json(['ok' => false, 'error' => 'Route not found: ' . $path], 404);
            }
            return Response::html('<h1>404 Not Found</h1><p>Route not found.</p>', 404);
        }

        $result = $handler($request);
        if ($result instanceof Response) {
            return $result;
        }
        return Response::html((string) $result);
    }
}
