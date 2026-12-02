<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var string $serverId */
/** @var string $database */
/** @var array $children */
/** @var array $ctx */

$dbUrl = $baseUrl . '/database?server=' . urlencode($serverId) . '&db=' . urlencode($database);
$schema = (string) ($children['schema'] ?? '');
$schemaParam = $schema !== '' ? '&schema=' . urlencode($schema) : '';
?>
<ul>
    <?php if (!empty($children['supports_schemas']) && isset($children['schemas'])): ?>
        <?php foreach ($children['schemas'] as $sch): ?>
            <?php $schUrl = $dbUrl . '&schema=' . urlencode($sch['name']); ?>
            <li class="navGroup">
                <div class="block">
                    <i></i>
                    <a class="uda-tree-toggle" href="<?= $e($schUrl) ?>"
                       data-server="<?= $e($serverId) ?>" data-db="<?= $e($database) ?>" data-schema="<?= $e($sch['name']) ?>">
                        <img src="<?= $e($baseUrl) ?>/assets/img/b_plus.png" alt="+" class="icon">
                    </a>
                </div>
                <div class="block second">
                    <u><img src="<?= $e($baseUrl) ?>/assets/img/b_browse.png" alt="Schema" class="icon"></u>
                </div>
                <a class="hover_show_full" href="<?= $e($schUrl) ?>"><?= $e($sch['name']) ?></a>
                <div class="clearfloat"></div>
            </li>
        <?php endforeach; ?>
    <?php else: ?>
        <?php foreach ($children['tables'] ?? [] as $tbl): ?>
            <?php
            $tUrl = $baseUrl . '/table/browse?server=' . urlencode($serverId) . '&db=' . urlencode($database) . $schemaParam . '&table=' . urlencode($tbl['name']);
            $sUrl = $baseUrl . '/table/structure?server=' . urlencode($serverId) . '&db=' . urlencode($database) . $schemaParam . '&table=' . urlencode($tbl['name']);
            $tCtx = json_encode([
                ['label' => 'Browse', 'href' => $tUrl],
                ['label' => 'Structure', 'href' => $sUrl],
                ['label' => 'SQL', 'href' => $baseUrl . '/sql?server=' . urlencode($serverId) . '&db=' . urlencode($database) . $schemaParam . '&table=' . urlencode($tbl['name'])],
                ['label' => 'Export', 'href' => $baseUrl . '/export?server=' . urlencode($serverId) . '&db=' . urlencode($database) . $schemaParam . '&table=' . urlencode($tbl['name'])],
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

        <?php foreach ($children['views'] ?? [] as $vw): ?>
            <?php $vUrl = $baseUrl . '/table/browse?server=' . urlencode($serverId) . '&db=' . urlencode($database) . $schemaParam . '&table=' . urlencode($vw['name']); ?>
            <li class="view uda-leaf">
                <div class="block"><i></i></div>
                <div class="block second"><a href="<?= $e($vUrl) ?>"><img src="<?= $e($baseUrl) ?>/assets/img/s_views.png" alt="View" class="icon"></a></div>
                <a class="hover_show_full" href="<?= $e($vUrl) ?>"><?= $e($vw['name']) ?></a>
                <div class="clearfloat"></div>
            </li>
        <?php endforeach; ?>

        <?php foreach ($children['matviews'] ?? [] as $mv): ?>
            <?php $mvUrl = $baseUrl . '/table/browse?server=' . urlencode($serverId) . '&db=' . urlencode($database) . $schemaParam . '&table=' . urlencode($mv['name']); ?>
            <li class="view uda-leaf">
                <div class="block"><i></i></div>
                <div class="block second"><a href="<?= $e($mvUrl) ?>"><img src="<?= $e($baseUrl) ?>/assets/img/b_views.png" alt="MatView" class="icon"></a></div>
                <a class="hover_show_full" href="<?= $e($mvUrl) ?>"><?= $e($mv['name']) ?> (matview)</a>
                <div class="clearfloat"></div>
            </li>
        <?php endforeach; ?>

        <?php foreach ($children['sequences'] ?? [] as $seq): ?>
            <li class="uda-leaf">
                <div class="block"><i></i></div>
                <div class="block second"><img src="<?= $e($baseUrl) ?>/assets/img/s_asci.png" alt="Seq" class="icon"></div>
                <span class="text-muted"><?= $e($seq['name']) ?></span>
                <div class="clearfloat"></div>
            </li>
        <?php endforeach; ?>

        <?php foreach ($children['functions'] ?? [] as $fn): ?>
            <li class="uda-leaf">
                <div class="block"><i></i></div>
                <div class="block second"><img src="<?= $e($baseUrl) ?>/assets/img/b_routines.png" alt="Fn" class="icon"></div>
                <span class="text-muted"><?= $e($fn['name']) ?>()</span>
                <div class="clearfloat"></div>
            </li>
        <?php endforeach; ?>
    <?php endif; ?>
</ul>
