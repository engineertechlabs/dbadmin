<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var array $ctx */
/** @var array $processes */
/** @var int $total */
/** @var int $limit */
/** @var int $offset */
/** @var string $filter */
/** @var string $sort */
/** @var string $dir */
/** @var string|null $error */
/** @var string $appRole */
/** @var string $updatedAt */
/** @var string $subTab */

echo $view->render('partials/monitor_nav', ['baseUrl' => $baseUrl, 'ctx' => $ctx, 'subTab' => $subTab, 'updatedAt' => $updatedAt]);
?>
<div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
    <h2 class="h5 mb-0"><img src="<?= $e($baseUrl) ?>/assets/img/s_process.png" alt="" class="icon"> Connections &amp; Processes (<?= $e($total ?? 0) ?>)</h2>
    <form method="get" action="<?= $e($baseUrl) ?>/server/processes" class="d-flex gap-1">
        <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
        <input type="search" name="filter" class="form-control form-control-sm" value="<?= $e($filter ?? '') ?>" placeholder="Filter user/db/state...">
        <button type="submit" class="btn btn-sm btn-secondary">Filter</button>
    </form>
</div>

<?php if ($error !== null): ?>
    <div class="alert alert-danger"><?= $e($error) ?></div>
<?php elseif (empty($processes)): ?>
    <div class="alert alert-primary">No matching connections found.</div>
<?php else: ?>
    <div class="uda-table-scroll">
        <table class="table table-striped table-sm w-100 data">
            <thead>
            <tr>
                <th>PID</th><th>User</th><th>Host</th><th>DB</th><th>Command / Wait</th><th>Duration (s)</th><th>State</th><th>Query</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($processes as $proc): ?>
                <tr>
                    <td><?= $e($proc['pid']) ?></td>
                    <th><?= $e($proc['username']) ?></th>
                    <td><?= $e($proc['host']) ?></td>
                    <td><?= $e($proc['db'] ?? '—') ?></td>
                    <td><?= $e($proc['command'] ?? '') ?></td>
                    <td class="text-end"><?= $e($proc['duration_sec']) ?></td>
                    <td><?= $e($proc['state'] ?? '') ?></td>
                    <td class="text-nowrap" style="max-width:340px;overflow:hidden;text-overflow:ellipsis;">
                        <?php if (($appRole ?? 'readonly') !== 'admin'): ?>
                            <span class="uda-null">[Hidden — admin role required]</span>
                        <?php else: ?>
                            <?= ($proc['query'] ?? null) === null ? '<span class="uda-null">NULL</span>' : $e($proc['query']) ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
