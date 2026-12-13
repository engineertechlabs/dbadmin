<?php

declare(strict_types=1);

namespace App\Core;

use App\Controllers\AuthController;
use App\Controllers\DatabaseController;
use App\Controllers\DatabaseFeaturesController;
use App\Controllers\ImportExportController;
use App\Controllers\ServerAdminController;
use App\Controllers\ServerController;
use App\Controllers\SqlController;
use App\Controllers\TableController;
use App\Controllers\UserController;
use App\Database\DatabaseManager;
use App\Security\CredentialVault;
use App\Security\Csrf;
use App\Security\LocalhostGuard;
use App\Security\Session;
use App\Services\NavigationTreeService;

/**
 * Application bootstrapper, dependency container, and route registrar.
 */
final class Application
{
    public function __construct(private string $rootDir)
    {
    }

    public function run(): void
    {
        $config = require $this->rootDir . '/config/app.php';
        $servers = require $this->rootDir . '/config/connections.php';
        $request = Request::capture((string) $config['base_url']);

        if (!empty($config['localhost_only']) && !LocalhostGuard::check($request, $config['allowed_ips'])) {
            Response::html('<h1>403 Forbidden</h1><p>Unified DB Admin is restricted to localhost access.</p>', 403)->send();
            return;
        }

        $session = new Session($config['session'] ?? []);
        $csrf = new Csrf($session);
        $vault = new CredentialVault($config['paths']['connections']);
        $dbManager = new DatabaseManager($servers, $session, $vault);
        $navService = new NavigationTreeService($dbManager);
        $view = new View($config['paths']['views']);

        $auth = new AuthController($config, $view, $session, $csrf, $dbManager, $navService);
        $server = new ServerController($config, $view, $session, $csrf, $dbManager, $navService);
        $database = new DatabaseController($config, $view, $session, $csrf, $dbManager, $navService);
        $dbFeat = new DatabaseFeaturesController($config, $view, $session, $csrf, $dbManager, $navService);
        $table = new TableController($config, $view, $session, $csrf, $dbManager, $navService);
        $sql = new SqlController($config, $view, $session, $csrf, $dbManager, $navService);
        $io = new ImportExportController($config, $view, $session, $csrf, $dbManager, $navService);
        $users = new UserController($config, $view, $session, $csrf, $dbManager, $navService);
        $srvAdmin = new ServerAdminController($config, $view, $session, $csrf, $dbManager, $navService);

        $router = new Router();

        // Auth & Connections
        $router->get('/login', [$auth, 'showLogin']);
        $router->post('/login', [$auth, 'login']);
        $router->get('/logout', [$auth, 'logout']);
        $router->get('/connections', [$auth, 'connectionsPage']);
        $router->post('/connections/save', [$auth, 'saveConnection']);
        $router->post('/connections/remove', [$auth, 'removeConnection']);
        $router->post('/connections/test', [$auth, 'testConnectionAjax']);

        // Server
        $router->get('/', [$server, 'index']);
        $router->get('/nav/tree', [$server, 'navTreeAjax']);
        $router->get('/nav/children', [$server, 'navChildrenAjax']);
        $router->post('/database/create', [$server, 'createDatabase']);
        $router->post('/database/drop', [$server, 'dropDatabase']);
        $router->post('/database/rename', [$server, 'renameDatabase']);

        // Database & Schemas
        $router->get('/database', [$database, 'index']);
        $router->get('/database/search', [$dbFeat, 'search']);
        $router->get('/database/query', [$dbFeat, 'queryBuilder']);
        $router->post('/database/query', [$dbFeat, 'queryBuilder']);
        $router->get('/database/operations', [$dbFeat, 'operations']);
        $router->post('/database/owner', [$dbFeat, 'changeOwner']);
        $router->get('/database/privileges', [$dbFeat, 'privileges']);
        $router->get('/database/routines', [$dbFeat, 'routines']);
        $router->post('/database/routines/drop', [$dbFeat, 'dropRoutine']);
        $router->get('/database/events', [$dbFeat, 'events']);
        $router->post('/database/events/toggle', [$dbFeat, 'toggleEvent']);
        $router->post('/database/events/drop', [$dbFeat, 'dropEvent']);
        $router->get('/database/triggers', [$dbFeat, 'triggers']);
        $router->post('/database/triggers/drop', [$dbFeat, 'dropTrigger']);
        $router->get('/database/tracking', [$dbFeat, 'tracking']);
        $router->get('/database/designer', [$dbFeat, 'designer']);
        $router->post('/database/designer/save', [$dbFeat, 'saveDesignerLayout']);
        $router->post('/database/designer/fk/add', [$dbFeat, 'designerAddFk']);
        $router->post('/database/designer/fk/drop', [$dbFeat, 'designerDropFk']);
        $router->get('/database/central-columns', [$dbFeat, 'centralColumns']);
        $router->post('/database/central-columns/save', [$dbFeat, 'saveCentralColumn']);
        $router->post('/database/central-columns/delete', [$dbFeat, 'deleteCentralColumn']);
        $router->post('/schema/create', [$database, 'createSchema']);
        $router->post('/schema/drop', [$database, 'dropSchema']);
        $router->post('/schema/rename', [$database, 'renameSchema']);
        $router->post('/table/create', [$database, 'createTable']);

        // Table
        $router->get('/table/browse', [$table, 'browse']);
        $router->get('/table/structure', [$table, 'structure']);
        $router->get('/table/search', [$table, 'search']);
        $router->get('/table/insert', [$table, 'insertForm']);
        $router->post('/table/insert', [$table, 'insertSubmit']);
        $router->get('/table/edit', [$table, 'editForm']);
        $router->post('/table/edit', [$table, 'updateSubmit']);
        $router->post('/table/delete', [$table, 'deleteRow']);
        $router->post('/table/bulk', [$table, 'bulkAction']);
        $router->post('/table/column/add', [$table, 'addColumn']);
        $router->post('/table/column/modify', [$table, 'modifyColumn']);
        $router->post('/table/column/drop', [$table, 'dropColumn']);
        $router->post('/table/index/add', [$table, 'addIndex']);
        $router->post('/table/index/drop', [$table, 'dropIndex']);
        $router->post('/table/fk/add', [$table, 'addForeignKey']);
        $router->post('/table/fk/drop', [$table, 'dropForeignKey']);
        $router->get('/table/operations', [$table, 'operations']);
        $router->post('/table/operations', [$table, 'runOperation']);
        $router->get('/table/triggers', [$table, 'triggers']);
        $router->post('/table/triggers/drop', [$table, 'dropTrigger']);

        // SQL Editor
        $router->get('/sql', [$sql, 'index']);
        $router->post('/sql', [$sql, 'index']);
        $router->post('/sql/history/clear', [$sql, 'clearHistory']);
        $router->post('/sql/history/delete', [$sql, 'deleteHistoryEntry']);
        $router->post('/sql/saved/save', [$sql, 'saveQuery']);
        $router->post('/sql/saved/delete', [$sql, 'deleteSavedQuery']);
        $router->get('/sql/hints', [$sql, 'hintsAjax']);
        $router->post('/sql/autocorrect', [$sql, 'autoCorrectAjax']);
        $router->post('/sql/fix', [$sql, 'fixQueryAjax']);
        $router->post('/sql/export', [$sql, 'exportResult']);

        // Import & Export
        $router->get('/export', [$io, 'exportPage']);
        $router->post('/export', [$io, 'exportRun']);
        $router->get('/import', [$io, 'importPage']);
        $router->post('/import', [$io, 'importRun']);

        // User Accounts, Privileges & Server Administration
        $router->get('/users', [$users, 'index']);
        $router->post('/users/create', [$users, 'create']);
        $router->get('/users/edit', [$users, 'edit']);
        $router->post('/users/modify', [$users, 'modify']);
        $router->post('/users/drop', [$users, 'drop']);
        $router->post('/users/privileges', [$users, 'updatePrivileges']);
        $router->post('/users/membership', [$users, 'membership']);
        $router->get('/server/status', [$srvAdmin, 'status']);
        $router->get('/server/variables', [$srvAdmin, 'variables']);
        $router->get('/server/processes', [$srvAdmin, 'processes']);
        $router->get('/server/monitor/queries', [$srvAdmin, 'monitorQueries']);
        $router->get('/server/monitor/storage', [$srvAdmin, 'monitorStorage']);
        $router->get('/server/monitor/indexes', [$srvAdmin, 'monitorIndexes']);
        $router->get('/server/monitor/locks', [$srvAdmin, 'monitorLocks']);
        $router->get('/app-users', [$srvAdmin, 'appUsers']);
        $router->post('/app-users/role', [$srvAdmin, 'switchRole']);
        $router->post('/app-users/save', [$srvAdmin, 'saveAppUser']);
        $router->post('/app-users/toggle', [$srvAdmin, 'toggleAppUser']);
        $router->post('/app-users/delete', [$srvAdmin, 'deleteAppUser']);

        try {
            $response = $router->dispatch($request);
        } catch (\Throwable $e) {
            error_log('[UnifiedDBAdmin] ' . $e->getMessage());
            if ($request->isAjax()) {
                $response = Response::json(['ok' => false, 'error' => $e->getMessage()], 500);
            } else {
                $msg = htmlspecialchars($e->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $response = Response::html(
                    '<div style="padding:20px;font-family:sans-serif"><h2>Application Error</h2><pre>' . $msg . '</pre><p><a href="' . htmlspecialchars($config['base_url'], ENT_QUOTES) . '/">Return Home</a></p></div>',
                    500
                );
            }
        }

        $response->send();
    }
}
