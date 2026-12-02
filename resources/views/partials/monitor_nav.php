<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var array $ctx */
/** @var string $subTab */
/** @var string $updatedAt */

$srvId = $ctx['serverId'];
$links = [
    'overview' => ['label' => 'Overview', 'href' => $baseUrl . '/server/status?server=' . urlencode($srvId)],
    'processes' => ['label' => 'Connections', 'href' => $baseUrl . '/server/processes?server=' . urlencode($srvId)],
    'queries' => ['label' => 'Query Stats', 'href' => $baseUrl . '/server/monitor/queries?server=' . urlencode($srvId)],
    'storage' => ['label' => 'Storage', 'href' => $baseUrl . '/server/monitor/storage?server=' . urlencode($srvId)],
    'indexes' => ['label' => 'Indexes', 'href' => $baseUrl . '/server/monitor/indexes?server=' . urlencode($srvId)],
    'locks' => ['label' => 'Locks & Transactions', 'href' => $baseUrl . '/server/monitor/locks?server=' . urlencode($srvId)],
];
?>
<div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2 border-bottom pb-1">
    <div class="d-flex gap-2 flex-wrap">
        <?php foreach ($links as $key => $item): ?>
            <a class="btn btn-sm py-0 <?= ($subTab ?? '') === $key ? 'btn-primary' : 'btn-secondary' ?>"
               href="<?= $e($item['href']) ?>"><?= $e($item['label']) ?></a>
        <?php endforeach; ?>
    </div>
    <div class="d-flex gap-2 align-items-center small text-muted">
        <span>Updated: <?= $e($updatedAt ?? date('Y-m-d H:i:s')) ?></span>
        <a class="btn btn-sm btn-secondary py-0" href="<?= $e($_SERVER['REQUEST_URI'] ?? $links[$subTab ?? 'overview']['href']) ?>">
            <img src="<?= $e($baseUrl) ?>/assets/img/s_reload.png" alt="" class="icon"> Refresh
        </a>
    </div>
</div>
