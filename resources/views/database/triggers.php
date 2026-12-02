<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var string $csrfToken */
/** @var array $ctx */
/** @var array $triggers */
?>
<h2 class="h6 fw-bold mb-2"><img src="<?= $e($baseUrl) ?>/assets/img/b_triggers.png" alt="" class="icon"> Triggers in <?= $e($ctx['database']) ?></h2>

<table class="table table-striped table-sm w-100 data">
    <thead><tr><th>Name</th><th>Table</th><th>Timing</th><th>Event</th><th>Statement</th><th>Action</th></tr></thead>
    <tbody>
    <?php if (empty($triggers)): ?>
        <tr><td colspan="6" class="text-muted">No triggers found.</td></tr>
    <?php else: ?>
        <?php foreach ($triggers as $trg): ?>
            <tr>
                <th><?= $e($trg['name']) ?></th>
                <td><?= $e($trg['table_name']) ?></td>
                <td><?= $e($trg['timing']) ?></td>
                <td><?= $e($trg['event']) ?></td>
                <td><code><?= $e($trg['statement']) ?></code></td>
                <td>
                    <form method="post" action="<?= $e($baseUrl) ?>/database/triggers/drop" class="d-inline" data-confirm="Drop trigger '<?= $e($trg['name']) ?>'?">
                        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                        <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
                        <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
                        <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
                        <input type="hidden" name="table_name" value="<?= $e($trg['table_name']) ?>">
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
