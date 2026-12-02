<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var array $ctx */
/** @var array $storage */
/** @var string|null $error */
/** @var string $updatedAt */
/** @var string $subTab */

echo $view->render('partials/monitor_nav', ['baseUrl' => $baseUrl, 'ctx' => $ctx, 'subTab' => $subTab, 'updatedAt' => $updatedAt]);
$fmt = static fn (int|string $b): string => ((int) $b >= 1048576)
    ? number_format((int) $b / 1048576, 2) . ' MiB'
    : number_format((int) $b / 1024, 1) . ' KiB';
?>
<h2 class="h5 mb-2"><img src="<?= $e($baseUrl) ?>/assets/img/s_db.png" alt="" class="icon"> Database &amp; Table Storage Analysis</h2>

<?php if ($error !== null): ?>
    <div class="alert alert-danger"><?= $e($error) ?></div>
<?php else: ?>
    <div class="alert alert-primary py-1 px-2 mb-2 small"><?= $e($storage['note'] ?? '') ?></div>

    <h3 class="h6 fw-bold">Databases by Size</h3>
    <table class="table table-striped table-sm w-100 data mb-3">
        <thead><tr><th>Database</th><th class="text-end">Total Size</th></tr></thead>
        <tbody>
        <?php foreach ($storage['databases'] as $d): ?>
            <tr><th><?= $e($d['name']) ?></th><td class="text-end"><?= $e($fmt($d['total_bytes'])) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <h3 class="h6 fw-bold">Largest Tables (<?= $e($storage['total_tables'] ?? 0) ?> total)</h3>
    <table class="table table-striped table-sm w-100 data">
        <thead><tr><th>Namespace / DB</th><th>Table</th><th class="text-end">Rows (est.)</th><th class="text-end">Table Size</th><th class="text-end">Index Size</th><th class="text-end">Total Size</th></tr></thead>
        <tbody>
        <?php foreach ($storage['tables'] as $t): ?>
            <tr>
                <td><?= $e($t['db']) ?></td>
                <th><?= $e($t['name']) ?></th>
                <td class="text-end"><?= $e(number_format((int) ($t['row_estimate'] ?? 0))) ?></td>
                <td class="text-end"><?= $e($fmt($t['data_bytes'])) ?></td>
                <td class="text-end"><?= $e($fmt($t['index_bytes'])) ?></td>
                <td class="text-end"><?= $e($fmt($t['total_bytes'])) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
