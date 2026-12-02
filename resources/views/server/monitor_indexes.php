<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var array $ctx */
/** @var array $indexes */
/** @var string|null $error */
/** @var string $driverName */
/** @var string $updatedAt */
/** @var string $subTab */

echo $view->render('partials/monitor_nav', ['baseUrl' => $baseUrl, 'ctx' => $ctx, 'subTab' => $subTab, 'updatedAt' => $updatedAt]);
?>
<h2 class="h5 mb-2"><img src="<?= $e($baseUrl) ?>/assets/img/b_index.png" alt="" class="icon"> Index Diagnostics (Read-only)</h2>

<?php if ($error !== null): ?>
    <div class="alert alert-danger"><?= $e($error) ?></div>
<?php else: ?>
    <div class="alert alert-primary py-1 px-2 mb-2 small"><?= $e($indexes['note'] ?? '') ?></div>
    <table class="table table-striped table-sm w-100 data">
        <thead>
        <?php if ($driverName === 'pgsql'): ?>
            <tr><th>Schema</th><th>Table</th><th>Index</th><th>Type</th><th class="text-end">Scans</th><th class="text-end">Tup Read</th><th class="text-end">Size (bytes)</th></tr>
        <?php else: ?>
            <tr><th>DB</th><th>Table</th><th>Index</th><th>Type</th><th>Columns</th><th>Unique</th><th class="text-end">Cardinality</th></tr>
        <?php endif; ?>
        </thead>
        <tbody>
        <?php foreach ($indexes['rows'] as $r): ?>
            <tr>
                <?php if ($driverName === 'pgsql'): ?>
                    <td><?= $e($r['db']) ?></td>
                    <td><?= $e($r['table_name']) ?></td>
                    <th><?= $e($r['index_name']) ?></th>
                    <td><?= $e($r['index_type']) ?></td>
                    <td class="text-end"><?= $e($r['scans']) ?></td>
                    <td class="text-end"><?= $e($r['tup_read']) ?></td>
                    <td class="text-end"><?= $e(number_format((int) $r['size_bytes'])) ?></td>
                <?php else: ?>
                    <td><?= $e($r['db']) ?></td>
                    <td><?= $e($r['table_name']) ?></td>
                    <th><?= $e($r['index_name']) ?></th>
                    <td><?= $e($r['index_type']) ?></td>
                    <td><?= $e($r['columns']) ?></td>
                    <td><?= $e($r['is_unique']) ?></td>
                    <td class="text-end"><?= $e($r['cardinality'] ?? '—') ?></td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
