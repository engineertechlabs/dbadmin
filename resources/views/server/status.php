<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var array $ctx */
/** @var array $status */
/** @var string|null $error */
/** @var int $refresh */
/** @var string $updatedAt */
/** @var string $subTab */

echo $view->render('partials/monitor_nav', ['baseUrl' => $baseUrl, 'ctx' => $ctx, 'subTab' => $subTab, 'updatedAt' => $updatedAt]);
?>
<div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
    <h2 class="h5 mb-0"><img src="<?= $e($baseUrl) ?>/assets/img/s_status.png" alt="" class="icon"> Server Performance Overview (Read-only)</h2>
    <form method="get" action="<?= $e($baseUrl) ?>/server/status" class="d-flex gap-1 align-items-center">
        <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
        <label class="small mb-0">Auto-refresh:</label>
        <select name="refresh" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
            <?php foreach ([0 => 'Off', 5 => '5s', 15 => '15s', 30 => '30s', 60 => '60s'] as $sec => $lbl): ?>
                <option value="<?= $sec ?>" <?= ($refresh ?? 0) === $sec ? 'selected' : '' ?>><?= $e($lbl) ?></option>
            <?php endforeach; ?>
        </select>
    </form>
</div>

<?php if ($error !== null): ?>
    <div class="alert alert-danger"><?= $e($error) ?></div>
<?php else: ?>
    <?php
    $totalBytes = (int) ($status['total_storage_bytes'] ?? 0);
    $status['total_storage_formatted'] = $totalBytes >= 1048576
        ? number_format($totalBytes / 1048576, 2) . ' MiB'
        : number_format($totalBytes / 1024, 1) . ' KiB';
    ?>
    <table class="table table-striped table-sm w-100 data">
        <thead><tr><th>Metric</th><th>Value</th></tr></thead>
        <tbody>
        <?php foreach ($status as $k => $v): ?>
            <tr>
                <th><?= $e(ucwords(str_replace('_', ' ', (string) $k))) ?></th>
                <td><?= $e($v) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

<?php if (($refresh ?? 0) > 0): ?>
<script>
setTimeout(function () { window.location.reload(); }, <?= (int) $refresh * 1000 ?>);
</script>
<?php endif; ?>
