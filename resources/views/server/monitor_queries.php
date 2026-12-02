<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var array $ctx */
/** @var array $stats */
/** @var string $appRole */
/** @var string $updatedAt */
/** @var string $subTab */

echo $view->render('partials/monitor_nav', ['baseUrl' => $baseUrl, 'ctx' => $ctx, 'subTab' => $subTab, 'updatedAt' => $updatedAt]);
?>
<h2 class="h5 mb-2"><img src="<?= $e($baseUrl) ?>/assets/img/b_sql.png" alt="" class="icon"> Cumulative Query Performance Statistics</h2>

<?php if (empty($stats['available'])): ?>
    <div class="alert alert-primary"><?= $e($stats['reason'] ?? 'Unavailable') ?></div>
<?php else: ?>
    <div class="alert alert-primary py-1 px-2 mb-2 small"><?= $e($stats['note'] ?? '') ?></div>
    <div class="uda-table-scroll">
        <table class="table table-striped table-sm w-100 data">
            <thead>
            <tr><th>DB</th><th class="text-end">Calls</th><th class="text-end">Total (ms)</th><th class="text-end">Avg (ms)</th><th class="text-end">Min (ms)</th><th class="text-end">Max (ms)</th><th class="text-end">Rows</th><th>Query Pattern</th></tr>
            </thead>
            <tbody>
            <?php foreach ($stats['rows'] as $r): ?>
                <tr>
                    <td><?= $e($r['db'] ?? '—') ?></td>
                    <td class="text-end"><?= $e($r['calls']) ?></td>
                    <td class="text-end"><?= $e($r['total_ms']) ?></td>
                    <td class="text-end"><?= $e($r['avg_ms']) ?></td>
                    <td class="text-end"><?= $e($r['min_ms']) ?></td>
                    <td class="text-end"><?= $e($r['max_ms']) ?></td>
                    <td class="text-end"><?= $e($r['rows_sent'] ?? 0) ?></td>
                    <td class="font-monospace small" style="max-width:420px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
                        <?= ($appRole ?? 'readonly') !== 'admin' ? '<span class="uda-null">[Hidden]</span>' : $e($r['query_pattern']) ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
