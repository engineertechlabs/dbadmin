<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var string $csrfToken */
/** @var array $ctx */
/** @var array $triggers */
/** @var string $driverName */
?>
<div class="d-flex justify-content-between align-items-center mb-2">
    <h2 class="h6 fw-bold mb-0"><img src="<?= $e($baseUrl) ?>/assets/img/b_triggers.png" alt="" class="icon"> Triggers on <?= $e($ctx['table']) ?></h2>
    <a class="btn btn-sm btn-secondary py-0" href="<?= $e($baseUrl . '/sql?' . http_build_query([
        'server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema'], 'table' => $ctx['table'],
        'sql' => $driverName === 'pgsql'
            ? "-- Create trigger function first if needed, then:\nCREATE TRIGGER trg_name AFTER INSERT ON \"" . ($ctx['schema'] ?: 'public') . '"."' . $ctx['table'] . "\" FOR EACH ROW EXECUTE FUNCTION fn_name();"
            : "CREATE TRIGGER trg_name AFTER INSERT ON `" . $ctx['table'] . "` FOR EACH ROW\nBEGIN\n  -- SQL\nEND;",
    ])) ?>">Create Trigger (SQL)</a>
</div>

<div class="table-responsive">
    <table class="table table-striped table-sm w-100 data">
        <thead>
        <tr><th>Name</th><th>Timing</th><th>Event</th><th>Orientation</th><th>Statement</th><th>Action</th></tr>
        </thead>
        <tbody>
        <?php if (empty($triggers)): ?>
            <tr><td colspan="6" class="text-muted text-center py-3">No triggers defined on this table.</td></tr>
        <?php else: ?>
            <?php foreach ($triggers as $trg): ?>
                <tr>
                    <th><?= $e($trg['name']) ?></th>
                    <td><?= $e($trg['timing']) ?></td>
                    <td><?= $e($trg['event']) ?></td>
                    <td><?= $e($trg['orientation']) ?></td>
                    <td><code><?= $e($trg['statement']) ?></code></td>
                    <td>
                        <form method="post" action="<?= $e($baseUrl) ?>/table/triggers/drop" class="d-inline" data-confirm="Drop trigger '<?= $e($trg['name']) ?>'?">
                            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                            <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
                            <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
                            <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
                            <input type="hidden" name="table" value="<?= $e($ctx['table']) ?>">
                            <input type="hidden" name="name" value="<?= $e($trg['name']) ?>">
                            <button type="submit" class="btn btn-link btn-sm p-0 text-danger">
                                <img src="<?= $e($baseUrl) ?>/assets/img/b_drop.png" alt="" class="icon"> Drop
                            </button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</div>
