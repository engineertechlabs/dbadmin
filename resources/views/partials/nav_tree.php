<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var array $navTree */
/** @var array $ctx */
?>
<ul>
    <?php foreach ($navTree as $srv): ?>
        <?php $hasDbs = !empty($srv['databases']); ?>
        <li class="database<?= $srv['active'] ? ' selected' : '' ?>">
            <div class="block">
                <i class="first"></i>
                <?php if ($hasDbs): ?>
                    <a class="uda-tree-toggle" href="#">
                        <img src="<?= $e($baseUrl) ?>/assets/img/<?= $srv['active'] ? 'b_minus.png' : 'b_plus.png' ?>" alt="<?= $srv['active'] ? '-' : '+' ?>" class="icon">
                    </a>
                <?php endif; ?>
            </div>
            <div class="block second">
                <a href="<?= $e($baseUrl . ($srv['connected'] ? '/?server=' : '/login?server=') . urlencode($srv['id'])) ?>">
                    <img src="<?= $e($baseUrl) ?>/assets/img/s_host.png" alt="Server" class="icon">
                </a>
            </div>
            <a class="hover_show_full" href="<?= $e($baseUrl . ($srv['connected'] ? '/?server=' : '/login?server=') . urlencode($srv['id'])) ?>">
                <?= $e($srv['name']) ?><?= !$srv['connected'] ? ' (login)' : '' ?>
            </a>
            <div class="clearfloat"></div>

            <?php if ($hasDbs): ?>
                <div class="list_container" style="<?= $srv['active'] ? '' : 'display:none;' ?>">
                    <ul>
                        <?php foreach ($srv['databases'] as $db): ?>
                            <?php
                            $dbUrl = $baseUrl . '/database?server=' . urlencode($srv['id']) . '&db=' . urlencode($db['name']);
                            $dbCtx = json_encode([
                                ['label' => 'Open Database', 'href' => $dbUrl],
                                ['label' => 'SQL Query', 'href' => $baseUrl . '/sql?server=' . urlencode($srv['id']) . '&db=' . urlencode($db['name'])],
                                ['label' => 'Export', 'href' => $baseUrl . '/export?server=' . urlencode($srv['id']) . '&db=' . urlencode($db['name'])],
                            ]);
                            $isExpanded = $db['active'] && (!empty($db['schemas']) || !empty($db['tables']) || !empty($db['views']));
                            ?>
                            <li class="database uda-leaf<?= $db['active'] ? ' selected' : '' ?>">
                                <div class="block">
                                    <i></i>
                                    <a class="uda-tree-toggle" href="<?= $e($dbUrl) ?>"
                                       data-server="<?= $e($srv['id']) ?>" data-db="<?= $e($db['name']) ?>">
                                        <img src="<?= $e($baseUrl) ?>/assets/img/<?= $isExpanded ? 'b_minus.png' : 'b_plus.png' ?>" alt="" class="icon">
                                    </a>
                                </div>
                                <div class="block second">
                                    <a href="<?= $e($dbUrl) ?>">
                                        <img src="<?= $e($baseUrl) ?>/assets/img/s_db.png" alt="Database" class="icon">
                                    </a>
                                </div>
                                <a class="hover_show_full uda-ctx-target" data-ctx-items='<?= $e($dbCtx) ?>' href="<?= $e($dbUrl) ?>">
                                    <?= $e($db['name']) ?>
                                </a>
                                <div class="clearfloat"></div>

                                <?php if ($isExpanded): ?>
                                    <div class="list_container">
                                        <ul>
                                            <?php if ($db['supports_schemas'] && !empty($db['schemas'])): ?>
                                                <?php foreach ($db['schemas'] as $sch): ?>
                                                    <?php $schUrl = $dbUrl . '&schema=' . urlencode($sch['name']); ?>
                                                    <li class="navGroup<?= $sch['active'] ? ' selected' : '' ?>">
                                                        <div class="block">
                                                            <i></i>
                                                            <a class="uda-tree-toggle" href="<?= $e($schUrl) ?>"
                                                               data-server="<?= $e($srv['id']) ?>" data-db="<?= $e($db['name']) ?>" data-schema="<?= $e($sch['name']) ?>">
                                                                <img src="<?= $e($baseUrl) ?>/assets/img/<?= $sch['active'] ? 'b_minus.png' : 'b_plus.png' ?>" alt="" class="icon">
                                                            </a>
                                                        </div>
                                                        <div class="block second">
                                                            <u><img src="<?= $e($baseUrl) ?>/assets/img/b_browse.png" alt="Schema" class="icon"></u>
                                                        </div>
                                                        <a class="hover_show_full" href="<?= $e($schUrl) ?>"><?= $e($sch['name']) ?></a>
                                                        <div class="clearfloat"></div>

                                                        <?php if ($sch['active']): ?>
                                                            <div class="list_container">
                                                                <ul>
                                                                    <?php foreach ($sch['tables'] as $tbl): ?>
                                                                        <?php
                                                                        $tUrl = $baseUrl . '/table/browse?server=' . urlencode($srv['id']) . '&db=' . urlencode($db['name']) . '&schema=' . urlencode($sch['name']) . '&table=' . urlencode($tbl['name']);
                                                                        $sUrl = $baseUrl . '/table/structure?server=' . urlencode($srv['id']) . '&db=' . urlencode($db['name']) . '&schema=' . urlencode($sch['name']) . '&table=' . urlencode($tbl['name']);
                                                                        $tCtx = json_encode([
                                                                            ['label' => 'Browse', 'href' => $tUrl],
                                                                            ['label' => 'Structure', 'href' => $sUrl],
                                                                            ['label' => 'SQL', 'href' => $baseUrl . '/sql?server=' . urlencode($srv['id']) . '&db=' . urlencode($db['name']) . '&schema=' . urlencode($sch['name']) . '&table=' . urlencode($tbl['name'])],
                                                                            ['label' => 'Export', 'href' => $baseUrl . '/export?server=' . urlencode($srv['id']) . '&db=' . urlencode($db['name']) . '&schema=' . urlencode($sch['name']) . '&table=' . urlencode($tbl['name'])],
                                                                        ]);
                                                                        ?>
                                                                        <li class="nav_node_table uda-leaf<?= ($ctx['table'] ?? '') === $tbl['name'] ? ' activePointer' : '' ?>">
                                                                            <div class="block"><i></i></div>
                                                                            <div class="block second">
                                                                                <a href="<?= $e($sUrl) ?>"><img src="<?= $e($baseUrl) ?>/assets/img/s_tbl.png" alt="Table" class="icon"></a>
                                                                            </div>
                                                                            <a class="hover_show_full uda-ctx-target" data-ctx-items='<?= $e($tCtx) ?>' href="<?= $e($tUrl) ?>"><?= $e($tbl['name']) ?></a>
                                                                            <div class="clearfloat"></div>
                                                                        </li>
                                                                    <?php endforeach; ?>
                                                                    <?php foreach ($sch['views'] as $vw): ?>
                                                                        <li class="view uda-leaf">
                                                                            <div class="block"><i></i></div>
                                                                            <div class="block second">
                                                                                <a href="<?= $e($baseUrl . '/table/browse?server=' . urlencode($srv['id']) . '&db=' . urlencode($db['name']) . '&schema=' . urlencode($sch['name']) . '&table=' . urlencode($vw['name'])) ?>">
                                                                                    <img src="<?= $e($baseUrl) ?>/assets/img/s_views.png" alt="View" class="icon">
                                                                                </a>
                                                                            </div>
                                                                            <a class="hover_show_full" href="<?= $e($baseUrl . '/table/browse?server=' . urlencode($srv['id']) . '&db=' . urlencode($db['name']) . '&schema=' . urlencode($sch['name']) . '&table=' . urlencode($vw['name'])) ?>"><?= $e($vw['name']) ?></a>
                                                                            <div class="clearfloat"></div>
                                                                        </li>
                                                                    <?php endforeach; ?>
                                                                </ul>
                                                            </div>
                                                        <?php endif; ?>
                                                    </li>
                                                <?php endforeach; ?>
                                            <?php else: ?>
                                                <?php foreach ($db['tables'] as $tbl): ?>
                                                    <?php
                                                    $tUrl = $baseUrl . '/table/browse?server=' . urlencode($srv['id']) . '&db=' . urlencode($db['name']) . '&table=' . urlencode($tbl['name']);
                                                    $sUrl = $baseUrl . '/table/structure?server=' . urlencode($srv['id']) . '&db=' . urlencode($db['name']) . '&table=' . urlencode($tbl['name']);
                                                    $tCtx = json_encode([
                                                        ['label' => 'Browse', 'href' => $tUrl],
                                                        ['label' => 'Structure', 'href' => $sUrl],
                                                        ['label' => 'SQL', 'href' => $baseUrl . '/sql?server=' . urlencode($srv['id']) . '&db=' . urlencode($db['name']) . '&table=' . urlencode($tbl['name'])],
                                                        ['label' => 'Export', 'href' => $baseUrl . '/export?server=' . urlencode($srv['id']) . '&db=' . urlencode($db['name']) . '&table=' . urlencode($tbl['name'])],
                                                    ]);
                                                    ?>
                                                    <li class="nav_node_table uda-leaf<?= ($ctx['table'] ?? '') === $tbl['name'] ? ' activePointer' : '' ?>">
                                                        <div class="block"><i></i></div>
                                                        <div class="block second">
                                                            <a href="<?= $e($sUrl) ?>"><img src="<?= $e($baseUrl) ?>/assets/img/s_tbl.png" alt="Table" class="icon"></a>
                                                        </div>
                                                        <a class="hover_show_full uda-ctx-target" data-ctx-items='<?= $e($tCtx) ?>' href="<?= $e($tUrl) ?>"><?= $e($tbl['name']) ?></a>
                                                        <div class="clearfloat"></div>
                                                    </li>
                                                <?php endforeach; ?>
                                                <?php foreach ($db['views'] as $vw): ?>
                                                    <li class="view uda-leaf">
                                                        <div class="block"><i></i></div>
                                                        <div class="block second">
                                                            <a href="<?= $e($baseUrl . '/table/browse?server=' . urlencode($srv['id']) . '&db=' . urlencode($db['name']) . '&table=' . urlencode($vw['name'])) ?>">
                                                                <img src="<?= $e($baseUrl) ?>/assets/img/s_views.png" alt="View" class="icon">
                                                            </a>
                                                        </div>
                                                        <a class="hover_show_full" href="<?= $e($baseUrl . '/table/browse?server=' . urlencode($srv['id']) . '&db=' . urlencode($db['name']) . '&table=' . urlencode($vw['name'])) ?>"><?= $e($vw['name']) ?></a>
                                                        <div class="clearfloat"></div>
                                                    </li>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </ul>
                                    </div>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
        </li>
    <?php endforeach; ?>
</ul>
