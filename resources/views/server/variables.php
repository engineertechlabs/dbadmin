<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var array $ctx */
/** @var array $variables */
/** @var string $filter */
/** @var string|null $error */
?>
<div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
    <h2 class="h5 mb-0"><img src="<?= $e($baseUrl) ?>/assets/img/s_vars.png" alt="" class="icon"> Server Variables (Read-only)</h2>
    <form method="get" action="<?= $e($baseUrl) ?>/server/variables" class="d-flex gap-1">
        <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
        <input type="search" name="filter" class="form-control form-control-sm" value="<?= $e($filter) ?>" placeholder="Filter variables...">
        <button type="submit" class="btn btn-sm btn-secondary">Filter</button>
    </form>
</div>

<?php if ($error !== null): ?>
    <div class="alert alert-danger"><?= $e($error) ?></div>
<?php else: ?>
    <div class="table-responsive">
        <table class="table table-striped table-sm w-100 data">
            <thead><tr><th>Variable</th><th>Value</th><th>Description</th></tr></thead>
            <tbody>
            <?php foreach (array_slice($variables, 0, 500) as $var): ?>
                <tr>
                    <th class="text-nowrap"><?= $e($var['name']) ?></th>
                    <td style="max-width:340px;word-break:break-all;"><?= $e($var['value']) ?></td>
                    <td class="small text-muted"><?= $e($var['description'] ?? '') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
