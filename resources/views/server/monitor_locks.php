<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var array $ctx */
/** @var array $data */
/** @var string|null $error */
/** @var string $appRole */
/** @var string $updatedAt */
/** @var string $subTab */

echo $view->render('partials/monitor_nav', ['baseUrl' => $baseUrl, 'ctx' => $ctx, 'subTab' => $subTab, 'updatedAt' => $updatedAt]);
?>
<h2 class="h5 mb-2"><img src="<?= $e($baseUrl) ?>/assets/img/s_lock.png" alt="" class="icon"> Locks &amp; Active Transactions (Read-only)</h2>

<?php if ($error !== null): ?>
    <div class="alert alert-danger"><?= $e($error) ?></div>
<?php else: ?>
    <?php if (!empty($data['note'])): ?>
        <div class="alert alert-primary py-1 px-2 mb-2 small"><?= $e($data['note']) ?></div>
    <?php endif; ?>

    <h3 class="h6 fw-bold">Active Transactions (<?= count($data['transactions'] ?? []) ?>)</h3>
    <table class="table table-striped table-sm w-100 data mb-3">
        <thead><tr><th>Trx / PID</th><th>State</th><th>Started</th><th>Isolation / Wait</th><th>Blocking PIDs</th><th>Query</th></tr></thead>
        <tbody>
        <?php if (empty($data['transactions'])): ?>
            <tr><td colspan="6" class="text-muted">No active transactions.</td></tr>
        <?php else: ?>
            <?php foreach ($data['transactions'] as $t): ?>
                <tr>
                    <td><?= $e($t['trx_id']) ?></td>
                    <td><?= $e($t['trx_state']) ?></td>
                    <td><?= $e($t['trx_started']) ?></td>
                    <td><?= $e($t['trx_isolation_level'] ?? '—') ?></td>
                    <td><?= $e($t['blocking_pids'] ?? '—') ?></td>
                    <td class="font-monospace small" style="max-width:300px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
                        <?= ($appRole ?? 'readonly') !== 'admin' ? '<span class="uda-null">[Hidden]</span>' : $e($t['trx_query'] ?? '') ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>

    <h3 class="h6 fw-bold">Lock Activity (<?= count($data['locks'] ?? []) ?>)</h3>
    <?php if (empty($data['locks'])): ?>
        <p class="text-muted small">No lock wait entries reported.</p>
    <?php else: ?>
        <table class="table table-striped table-sm w-100 data">
            <thead>
            <tr>
                <?php foreach (array_keys($data['locks'][0]) as $col): ?><th><?= $e($col) ?></th><?php endforeach; ?>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($data['locks'] as $l): ?>
                <tr><?php foreach ($l as $v): ?><td><?= is_bool($v) ? ($v ? 'Yes' : 'No') : $e($v ?? '—') ?></td><?php endforeach; ?></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
<?php endif; ?>
