<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var string $csrfToken */
/** @var array $flashes */
/** @var array $servers */
/** @var array $ctx */
/** @var array $navTree */
/** @var string $activeTab */
/** @var string $scope */
/** @var string $content */
/** @var string $title */

$srvCfg = $ctx['serverConfig'] ?? [];
$srvId = $ctx['serverId'] ?? '';
$db = $ctx['database'] ?? '';
$schema = $ctx['schema'] ?? '';
$table = $ctx['table'] ?? '';
$driver = $srvCfg['driver'] ?? 'mariadb';

$baseParams = ['server' => $srvId];
if ($db !== '') {
    $baseParams['db'] = $db;
}
if ($schema !== '') {
    $baseParams['schema'] = $schema;
}
if ($table !== '') {
    $baseParams['table'] = $table;
}
$qStr = static fn (array $p): string => '?' . http_build_query($p);
?>
<!doctype html>
<html lang="en" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="same-origin">
    <meta name="robots" content="noindex,nofollow,notranslate">
    <link rel="icon" href="<?= $e($baseUrl) ?>/assets/img/uda-favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" type="text/css" href="<?= $e($baseUrl) ?>/assets/jquery/jquery-ui.css">
    <link rel="stylesheet" type="text/css" href="<?= $e($baseUrl) ?>/assets/js/vendor/codemirror/lib/codemirror.css">
    <link rel="stylesheet" type="text/css" href="<?= $e($baseUrl) ?>/assets/js/vendor/codemirror/addon/hint/show-hint.css">
    <link rel="stylesheet" type="text/css" href="<?= $e($baseUrl) ?>/assets/css/theme.css">
    <link rel="stylesheet" type="text/css" href="<?= $e($baseUrl) ?>/assets/css/unified.css?v=<?= @filemtime(__DIR__ . '/../../../public/assets/css/unified.css') ?: 1 ?>">
    <title><?= $e(($title ?? 'Unified DB Admin') . ' | Unified DB Admin') ?></title>
</head>
<body data-base-url="<?= $e($baseUrl) ?>">

<!-- Left Navigation Sidebar (phpMyAdmin 5.2.3 #pma_navigation) -->
<div id="pma_navigation" class="d-print-none">
    <div id="pma_navigation_resizer"></div>
    <div id="pma_navigation_collapser" title="Show/Hide navigation panel">←</div>
    <div id="pma_navigation_content">
        <div id="pma_navigation_header">
            <div id="pmalogo">
                <a href="<?= $e($baseUrl . '/' . $qStr(['server' => $srvId])) ?>" title="Unified DB Admin">
                    <img id="imgpmalogo" src="<?= $e($baseUrl) ?>/assets/img/uda-logo.svg" alt="Unified DB Admin" style="max-width:190px;height:auto;">
                </a>
            </div>

            <div id="navipanellinks">
                <a href="<?= $e($baseUrl . '/' . $qStr(['server' => $srvId])) ?>" title="Home">
                    <img src="<?= $e($baseUrl) ?>/assets/img/b_home.png" alt="Home" class="icon">
                </a>
                <a class="logout disableAjax" href="<?= $e($baseUrl . '/logout') ?>" title="Log out">
                    <img src="<?= $e($baseUrl) ?>/assets/img/s_loggoff.png" alt="Log out" class="icon">
                </a>
                <a href="<?= $e($baseUrl . '/connections' . $qStr(['server' => $srvId])) ?>" title="Connection settings">
                    <img src="<?= $e($baseUrl) ?>/assets/img/s_cog.png" alt="Settings" class="icon">
                </a>
                <a id="pma_navigation_reload" href="#" title="Reload navigation panel">
                    <img src="<?= $e($baseUrl) ?>/assets/img/s_reload.png" alt="Reload" class="icon">
                </a>
            </div>

            <div id="serverChoice">
                <select id="select_server" onchange="if(this.value==='__new__'){window.location.href='<?= $e($baseUrl) ?>/connections?new=1#add-server';}else if(this.value){window.location.href='<?= $e($baseUrl) ?>/?server='+encodeURIComponent(this.value);}">
                    <?php foreach ($servers as $id => $srv): ?>
                        <option value="<?= $e($id) ?>" <?= $id === $srvId ? 'selected' : '' ?>>
                            <?= $e($srv['name']) ?> (<?= $e(strtoupper($srv['driver'])) ?>:<?= $e($srv['port']) ?>)<?= !empty($srv['connected']) ? ' *' : '' ?>
                        </option>
                    <?php endforeach; ?>
                    <option value="__new__">+ New Server...</option>
                </select>
            </div>

            <img src="<?= $e($baseUrl) ?>/assets/img/ajax_clock_small.gif" alt="Loading..." class="throbber" style="visibility:hidden;display:none;">
        </div>

        <div id="pma_navigation_tree" class="list_container synced highlight">
            <div class="pma_quick_warp"></div>
            <ul>
                <li class="fast_filter db_fast_filter">
                    <form class="ajax fast_filter" onsubmit="return false;">
                        <div class="input-group">
                            <input class="searchClause form-control" id="uda_nav_filter" type="text"
                                   placeholder="Type to filter these..." aria-label="Filter databases and tables">
                            <button class="btn btn-outline-secondary searchClauseClear" id="uda_nav_filter_clear" type="button" title="Clear filter">X</button>
                        </div>
                    </form>
                </li>
            </ul>
            <div id="pma_navigation_tree_content">
                <?= $view->render('partials/nav_tree', ['baseUrl' => $baseUrl, 'navTree' => $navTree, 'ctx' => $ctx]) ?>
            </div>
        </div>
    </div>
</div>

<!-- Top Breadcrumb & Tab Navigation (phpMyAdmin 5.2.3 #floating_menubar) -->
<div id="floating_menubar" class="d-print-none">
    <nav id="server-breadcrumb" aria-label="breadcrumb">
        <ol class="breadcrumb breadcrumb-navbar">
            <li class="breadcrumb-item">
                <img src="<?= $e($baseUrl) ?>/assets/img/s_host.png" alt="" class="icon">
                <span class="uda-engine-badge uda-engine-<?= $e($driver) ?>"><?= $e($driver === 'pgsql' ? 'PGSQL' : 'MariaDB') ?></span>
                <a href="<?= $e($baseUrl . '/' . $qStr(['server' => $srvId])) ?>">
                    Server: <?= $e(($srvCfg['host'] ?? '127.0.0.1') . ':' . ($srvCfg['port'] ?? '')) ?> (<?= $e($srvCfg['name'] ?? $srvId) ?>)
                </a>
            </li>

            <?php if ($db !== ''): ?>
                <li class="breadcrumb-item">
                    <img src="<?= $e($baseUrl) ?>/assets/img/s_db.png" alt="" class="icon">
                    <a href="<?= $e($baseUrl . '/database' . $qStr(['server' => $srvId, 'db' => $db])) ?>">
                        Database: <?= $e($db) ?>
                    </a>
                </li>

                <?php if ($driver === 'pgsql' && $schema !== ''): ?>
                    <li class="breadcrumb-item">
                        <a href="<?= $e($baseUrl . '/database' . $qStr(['server' => $srvId, 'db' => $db, 'schema' => $schema])) ?>">
                            Schema: <?= $e($schema) ?>
                        </a>
                    </li>
                <?php endif; ?>

                <?php if ($table !== ''): ?>
                    <li class="breadcrumb-item">
                        <img src="<?= $e($baseUrl) ?>/assets/img/s_tbl.png" alt="" class="icon">
                        <a href="<?= $e($baseUrl . '/table/browse' . $qStr($baseParams)) ?>">
                            Table: <?= $e($table) ?>
                        </a>
                    </li>
                <?php endif; ?>
            <?php endif; ?>

            <li class="uda-breadcrumb-actions">
                <a href="<?= $e($baseUrl . '/connections' . $qStr(['server' => $srvId])) ?>">Connections</a>
                <a href="<?= $e($baseUrl . '/logout?server=' . urlencode($srvId)) ?>">Disconnect</a>
            </li>
        </ol>
    </nav>

    <div id="topmenucontainer" class="menucontainer">
        <nav class="navbar navbar-expand-lg navbar-light bg-light">
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse show" id="navbarNav">
                <ul id="topmenu" class="navbar-nav">
                    <?php if ($scope === 'table' && $table !== ''): ?>
                        <?php
                        $tabs = [
                            ['id' => 'browse', 'label' => 'Browse', 'icon' => 'b_browse.png', 'href' => $baseUrl . '/table/browse' . $qStr($baseParams)],
                            ['id' => 'structure', 'label' => 'Structure', 'icon' => 'b_props.png', 'href' => $baseUrl . '/table/structure' . $qStr($baseParams)],
                            ['id' => 'sql', 'label' => 'SQL', 'icon' => 'b_sql.png', 'href' => $baseUrl . '/sql' . $qStr($baseParams)],
                            ['id' => 'search', 'label' => 'Search', 'icon' => 'b_search.png', 'href' => $baseUrl . '/table/search' . $qStr($baseParams)],
                            ['id' => 'insert', 'label' => 'Insert', 'icon' => 'b_insrow.png', 'href' => $baseUrl . '/table/insert' . $qStr($baseParams)],
                            ['id' => 'export', 'label' => 'Export', 'icon' => 'b_export.png', 'href' => $baseUrl . '/export' . $qStr($baseParams)],
                            ['id' => 'import', 'label' => 'Import', 'icon' => 'b_import.png', 'href' => $baseUrl . '/import' . $qStr($baseParams)],
                            ['id' => 'operations', 'label' => 'Operations', 'icon' => 'b_tblops.png', 'href' => $baseUrl . '/table/operations' . $qStr($baseParams)],
                            ['id' => 'triggers', 'label' => 'Triggers', 'icon' => 'b_triggers.png', 'href' => $baseUrl . '/table/triggers' . $qStr($baseParams)],
                        ];
                        ?>
                    <?php elseif ($scope === 'database' && $db !== ''): ?>
                        <?php
                        $dbParams = ['server' => $srvId, 'db' => $db];
                        if ($schema !== '') {
                            $dbParams['schema'] = $schema;
                        }
                        $tabs = [
                            ['id' => 'structure', 'label' => 'Structure', 'icon' => 'b_props.png', 'href' => $baseUrl . '/database' . $qStr($dbParams)],
                            ['id' => 'sql', 'label' => 'SQL', 'icon' => 'b_sql.png', 'href' => $baseUrl . '/sql' . $qStr($dbParams)],
                            ['id' => 'search', 'label' => 'Search', 'icon' => 'b_search.png', 'href' => $baseUrl . '/database/search' . $qStr($dbParams)],
                            ['id' => 'query', 'label' => 'Query', 'icon' => 'b_sdb.png', 'href' => $baseUrl . '/database/query' . $qStr($dbParams)],
                            ['id' => 'export', 'label' => 'Export', 'icon' => 'b_export.png', 'href' => $baseUrl . '/export' . $qStr($dbParams)],
                            ['id' => 'import', 'label' => 'Import', 'icon' => 'b_import.png', 'href' => $baseUrl . '/import' . $qStr($dbParams)],
                            ['id' => 'operations', 'label' => 'Operations', 'icon' => 'b_tblops.png', 'href' => $baseUrl . '/database/operations' . $qStr($dbParams)],
                            ['id' => 'privileges', 'label' => 'Privileges', 'icon' => 's_rights.png', 'href' => $baseUrl . '/database/privileges' . $qStr($dbParams)],
                            ['id' => 'routines', 'label' => 'Routines', 'icon' => 'b_routines.png', 'href' => $baseUrl . '/database/routines' . $qStr($dbParams)],
                        ];
                        if ($driver !== 'pgsql') {
                            $tabs[] = ['id' => 'events', 'label' => 'Events', 'icon' => 'b_events.png', 'href' => $baseUrl . '/database/events' . $qStr($dbParams)];
                        }
                        $tabs[] = ['id' => 'triggers', 'label' => 'Triggers', 'icon' => 'b_triggers.png', 'href' => $baseUrl . '/database/triggers' . $qStr($dbParams)];
                        $tabs[] = ['id' => 'tracking', 'label' => 'Tracking', 'icon' => 'eye.png', 'href' => $baseUrl . '/database/tracking' . $qStr($dbParams)];
                        $tabs[] = ['id' => 'designer', 'label' => 'Designer', 'icon' => 'b_relations.png', 'href' => $baseUrl . '/database/designer' . $qStr($dbParams)];
                        $tabs[] = ['id' => 'central_columns', 'label' => 'Central columns', 'icon' => 'centralColumns.png', 'href' => $baseUrl . '/database/central-columns' . $qStr($dbParams)];
                        ?>
                    <?php else: ?>
                        <?php
                        $tabs = [
                            ['id' => 'databases', 'label' => 'Databases', 'icon' => 's_db.png', 'href' => $baseUrl . '/' . $qStr(['server' => $srvId])],
                            ['id' => 'sql', 'label' => 'SQL', 'icon' => 'b_sql.png', 'href' => $baseUrl . '/sql' . $qStr(['server' => $srvId])],
                            ['id' => 'status', 'label' => 'Status', 'icon' => 's_status.png', 'href' => $baseUrl . '/server/status' . $qStr(['server' => $srvId])],
                            ['id' => 'variables', 'label' => 'Variables', 'icon' => 's_vars.png', 'href' => $baseUrl . '/server/variables' . $qStr(['server' => $srvId])],
                            ['id' => 'processes', 'label' => 'Processes', 'icon' => 's_process.png', 'href' => $baseUrl . '/server/processes' . $qStr(['server' => $srvId])],
                            ['id' => 'users', 'label' => 'User accounts', 'icon' => 's_rights.png', 'href' => $baseUrl . '/users' . $qStr(['server' => $srvId])],
                            ['id' => 'app_users', 'label' => 'App access', 'icon' => 'b_group.png', 'href' => $baseUrl . '/app-users' . $qStr(['server' => $srvId])],
                            ['id' => 'connections', 'label' => 'Connections', 'icon' => 's_cog.png', 'href' => $baseUrl . '/connections' . $qStr(['server' => $srvId])],
                        ];
                        ?>
                    <?php endif; ?>

                    <?php foreach ($tabs as $tab): ?>
                        <li class="nav-item<?= $activeTab === $tab['id'] ? ' active' : '' ?>">
                            <a class="nav-link text-nowrap" href="<?= $e($tab['href']) ?>">
                                <img src="<?= $e($baseUrl) ?>/assets/img/<?= $e($tab['icon']) ?>" alt="" class="icon">
                                <?= $e($tab['label']) ?>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </nav>
    </div>
</div>

<!-- Main Workspace (#page_content) -->
<div id="page_content">
    <?php foreach ($flashes as $flash): ?>
        <?php $alertCls = $flash['type'] === 'danger' ? 'alert-danger' : ($flash['type'] === 'success' ? 'alert-success' : 'alert-primary'); ?>
        <div class="alert <?= $e($alertCls) ?>" role="alert">
            <img src="<?= $e($baseUrl) ?>/assets/img/<?= $e($flash['type'] === 'danger' ? 's_error.png' : ($flash['type'] === 'success' ? 's_success.png' : 's_notice.png')) ?>" alt="" class="icon">
            <?= $e($flash['message']) ?>
        </div>
    <?php endforeach; ?>

    <?= $content ?>
</div>

<script src="<?= $e($baseUrl) ?>/assets/js/vendor/jquery/jquery.min.js"></script>
<script src="<?= $e($baseUrl) ?>/assets/js/vendor/bootstrap/bootstrap.bundle.min.js"></script>
<script src="<?= $e($baseUrl) ?>/assets/js/vendor/codemirror/lib/codemirror.js"></script>
<script src="<?= $e($baseUrl) ?>/assets/js/vendor/codemirror/mode/sql/sql.js"></script>
<script src="<?= $e($baseUrl) ?>/assets/js/vendor/codemirror/addon/hint/show-hint.js"></script>
<script src="<?= $e($baseUrl) ?>/assets/js/vendor/codemirror/addon/hint/sql-hint.js"></script>
<script src="<?= $e($baseUrl) ?>/assets/js/app.js?v=<?= @filemtime(__DIR__ . '/../../../public/assets/js/app.js') ?: 1 ?>"></script>
</body>
</html>
