<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Database\DatabaseConnection;

/**
 * Handles server authentication, connection testing, custom server profiles, and logout.
 */
final class AuthController extends BaseController
{
    public function showLogin(Request $request): Response
    {
        $servers = $this->dbManager->getAllServers();
        $selectedServer = (string) ($request->query('server') ?: $this->dbManager->getActiveServerId());
        if (!isset($servers[$selectedServer])) {
            $selectedServer = (string) array_key_first($servers);
        }

        return Response::html($this->view->render('auth/login', [
            'baseUrl' => $this->baseUrl(),
            'csrfToken' => $this->csrf->token(),
            'flashes' => $this->pullFlashes(),
            'servers' => $servers,
            'selectedServer' => $selectedServer,
        ]));
    }

    public function login(Request $request): Response
    {
        if ($err = $this->verifyCsrfOrRedirect($request, $this->url('/login'))) {
            return $err;
        }

        $serverId = (string) $request->post('server_id', '');
        $username = trim((string) $request->post('username', ''));
        $password = (string) $request->post('password', '');
        $database = trim((string) $request->post('database', ''));
        $saveCreds = (bool) $request->post('save_credentials', false);

        if ($serverId === '' || $username === '') {
            $this->flash('danger', 'Server and username are required.');
            return Response::redirect($this->url('/login', ['server' => $serverId]));
        }

        try {
            $this->dbManager->authenticateServer($serverId, $username, $password, $database ?: null, $saveCreds);
            $this->flash('success', 'Connected to ' . ($this->dbManager->getServerConfig($serverId)['name'] ?? $serverId) . '.');
            $params = ['server' => $serverId];
            $cfg = $this->dbManager->getServerConfig($serverId);
            $targetDb = $database !== '' ? $database : (string) ($cfg['default_database'] ?? '');
            if ($targetDb !== '') {
                $params['db'] = $targetDb;
                if (($cfg['driver'] ?? '') === 'pgsql') {
                    $params['schema'] = 'public';
                }
                return Response::redirect($this->url('/database', $params));
            }
            return Response::redirect($this->url('/', $params));
        } catch (\Throwable $e) {
            $this->flash('danger', 'Connection failed: ' . $e->getMessage());
            return Response::redirect($this->url('/login', ['server' => $serverId]));
        }
    }

    public function logout(Request $request): Response
    {
        $serverId = (string) $request->input('server', '');
        if ($serverId !== '') {
            $this->dbManager->disconnectServer($serverId);
            $this->flash('info', 'Disconnected from server.');
        } else {
            $this->dbManager->disconnectAll();
            $this->flash('info', 'Logged out of all servers.');
        }
        return Response::redirect($this->url('/login'));
    }

    public function connectionsPage(Request $request): Response
    {
        $ctx = $this->resolveContext($request);
        return $this->renderPage('server/connections', [
            'title' => 'Manage Connections',
            'focusNew' => $request->query('new') === '1',
        ], $ctx, 'connections', 'server');
    }

    public function saveConnection(Request $request): Response
    {
        if ($err = $this->verifyCsrfOrRedirect($request, $this->url('/connections'))) {
            return $err;
        }

        $id = trim((string) $request->post('id', ''));
        $name = trim((string) $request->post('name', ''));
        $driver = (string) $request->post('driver', 'mariadb');
        $host = trim((string) $request->post('host', '127.0.0.1'));
        $port = (int) $request->post('port', $driver === 'pgsql' ? 5432 : 3306);
        $defaultDb = trim((string) $request->post('default_database', ''));
        $username = trim((string) $request->post('username', ''));
        $password = (string) $request->post('password', '');

        if ($name === '' || $host === '' || $port <= 0 || $username === '' || !in_array($driver, ['mariadb', 'pgsql'], true)) {
            $this->flash('danger', 'Valid connection name, driver, host, port, and username are required.');
            return Response::redirect($this->url('/connections'));
        }

        try {
            $savedId = $this->dbManager->saveCustomConnection([
                'id' => $id,
                'name' => $name,
                'driver' => $driver,
                'host' => $host,
                'port' => $port,
                'default_database' => $defaultDb,
                'username' => $username,
                'charset' => $driver === 'pgsql' ? 'UTF8' : 'utf8mb4',
            ], $id === '' ? $password : ($password !== '' ? $password : null));
        } catch (\Throwable $e) {
            $this->flash('danger', 'Failed to save connection profile: ' . $e->getMessage());
            return Response::redirect($this->url('/connections', ['new' => 1]));
        }

        if ((string) $request->post('connect_now', '') === '1' && $username !== '') {
            try {
                $this->dbManager->authenticateServer($savedId, $username, $password, $defaultDb !== '' ? $defaultDb : null, false);
                $this->flash('success', "Connection profile '{$name}' saved and connected.");
                $params = ['server' => $savedId];
                if ($defaultDb !== '') {
                    $params['db'] = $defaultDb;
                    if ($driver === 'pgsql') {
                        $params['schema'] = 'public';
                    }
                    return Response::redirect($this->url('/database', $params));
                }
                return Response::redirect($this->url('/', $params));
            } catch (\Throwable $e) {
                $this->flash('warning', "Connection profile '{$name}' saved, but immediate login failed: " . $e->getMessage());
                return Response::redirect($this->url('/login', ['server' => $savedId]));
            }
        }

        $this->flash('success', "Connection profile '{$name}' saved.");
        return Response::redirect($this->url('/connections', ['server' => $savedId]));
    }

    public function removeConnection(Request $request): Response
    {
        if ($err = $this->verifyCsrfOrRedirect($request, $this->url('/connections'))) {
            return $err;
        }
        $id = trim((string) $request->post('id', ''));
        if ($id !== '') {
            $this->dbManager->removeConnection($id);
            $this->flash('info', 'Saved connection removed.');
        }
        return Response::redirect($this->url('/connections'));
    }

    public function testConnectionAjax(Request $request): Response
    {
        if (!$this->csrf->verify($request)) {
            return Response::json(['ok' => false, 'error' => 'Invalid CSRF token'], 403);
        }
        $driverType = (string) $request->post('driver', 'mariadb');
        $host = trim((string) $request->post('host', '127.0.0.1'));
        $port = (int) $request->post('port', 3306);
        $username = trim((string) $request->post('username', ''));
        $password = (string) $request->post('password', '');
        $database = trim((string) $request->post('database', ''));

        $conn = new DatabaseConnection('test', 'Test', $driverType, $host, $port, $username, $password, $database);
        $driver = $this->dbManager->createDriver($conn);
        return Response::json($driver->testConnection());
    }
}
