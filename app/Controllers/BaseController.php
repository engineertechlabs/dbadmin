<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Database\DatabaseDriverInterface;
use App\Database\DatabaseManager;
use App\Security\Csrf;
use App\Security\Session;
use App\Services\AppUserService;
use App\Services\NavigationTreeService;

/**
 * Shared controller helpers for authentication, CSRF, flash messages, and layout context.
 */
abstract class BaseController
{
    public function __construct(
        protected array $config,
        protected View $view,
        protected Session $session,
        protected Csrf $csrf,
        protected DatabaseManager $dbManager,
        protected NavigationTreeService $navService
    ) {
    }

    protected function baseUrl(): string
    {
        return rtrim((string) ($this->config['base_url'] ?? '/dbadmin'), '/');
    }

    protected function url(string $path, array $params = []): string
    {
        $url = $this->baseUrl() . '/' . ltrim($path, '/');
        if ($path === '/' || $path === '') {
            $url = $this->baseUrl() . '/';
        }
        if (!empty($params)) {
            $url .= '?' . http_build_query($params);
        }
        return $url;
    }

    protected function flash(string $type, string $message): void
    {
        $flashes = $this->session->get('_flashes', []);
        $flashes[] = ['type' => $type, 'message' => $message];
        $this->session->set('_flashes', $flashes);
    }

    protected function pullFlashes(): array
    {
        $flashes = $this->session->get('_flashes', []);
        $this->session->remove('_flashes');
        return is_array($flashes) ? $flashes : [];
    }

    protected function safeCall(callable $fn, mixed $default, string $label = ''): mixed
    {
        try {
            return $fn();
        } catch (\Throwable $e) {
            if ($label !== '') {
                $this->flash('warning', "Could not load {$label}: " . $e->getMessage());
            }
            return $default;
        }
    }

    protected function verifyCsrfOrRedirect(Request $request, string $fallbackUrl): ?Response
    {
        if ($this->csrf->verify($request)) {
            return null;
        }
        if ($request->isAjax()) {
            return Response::json(['ok' => false, 'error' => 'Invalid or expired CSRF token.'], 403);
        }
        $this->flash('danger', 'Invalid or expired CSRF token. Please try again.');
        return Response::redirect($fallbackUrl);
    }

    protected function resolveContext(Request $request): array
    {
        $serverId = (string) ($request->input('server') ?: $this->dbManager->getActiveServerId());
        $serverConfig = $this->dbManager->getServerConfig($serverId);
        if ($serverConfig === null) {
            $serverId = $this->dbManager->getActiveServerId();
            $serverConfig = $this->dbManager->getServerConfig($serverId) ?? [];
        }
        $this->dbManager->setActiveServer($serverId);

        $database = (string) ($request->input('db') ?? ($serverConfig['default_database'] ?? ''));
        $schema = (string) ($request->input('schema') ?? (($serverConfig['driver'] ?? '') === 'pgsql' ? 'public' : ''));
        $table = (string) ($request->input('table') ?? '');

        return [
            'serverId' => $serverId,
            'serverConfig' => $serverConfig,
            'database' => $database,
            'schema' => $schema,
            'table' => $table,
        ];
    }

    protected function requireDriver(string $serverId, ?string $database = null): DatabaseDriverInterface|Response
    {
        try {
            return $this->dbManager->getDriver($serverId, $database);
        } catch (\Throwable $e) {
            if (str_starts_with($e->getMessage(), 'AUTH_REQUIRED:')) {
                return Response::redirect($this->url('/login', ['server' => $serverId]));
            }
            throw $e;
        }
    }

    protected function appUserService(): AppUserService
    {
        return new AppUserService($this->config['paths']['connections'], $this->session);
    }

    protected function requireRole(Request $request, string $fallbackUrl, string ...$allowed): ?Response
    {
        $appUsers = $this->appUserService();
        if ($appUsers->hasRole(...$allowed)) {
            return null;
        }
        $msg = 'Permission denied: your application role (' . $appUsers->getCurrentRole() . ') cannot perform this action.';
        if ($request->isAjax()) {
            return Response::json(['ok' => false, 'error' => $msg], 403);
        }
        $this->flash('danger', $msg);
        return Response::redirect($fallbackUrl);
    }

    protected function renderPage(
        string $template,
        array $data,
        array $ctx,
        string $activeTab = '',
        string $scope = 'server'
    ): Response {
        $navTree = $this->navService->buildTree(
            $ctx['serverId'],
            $ctx['database'],
            $ctx['schema'],
            (string) ($data['navFilter'] ?? '')
        );

        $shared = array_merge($data, [
            'baseUrl' => $this->baseUrl(),
            'csrfToken' => $this->csrf->token(),
            'flashes' => $this->pullFlashes(),
            'servers' => $this->dbManager->getAllServers(),
            'ctx' => $ctx,
            'navTree' => $navTree,
            'activeTab' => $activeTab,
            'scope' => $scope,
            'appRole' => $this->appUserService()->getCurrentRole(),
        ]);

        return Response::html($this->view->renderWithLayout('layouts/main', $template, $shared));
    }
}
