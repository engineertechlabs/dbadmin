<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var string $csrfToken */
/** @var array $ctx */
/** @var array $routines */
?>
<h2 class="h6 fw-bold mb-2"><img src="<?= $e($baseUrl) ?>/assets/img/b_routines.png" alt="" class="icon"> Routines in <?= $e($ctx['database']) ?></h2>

<table class="table table-striped table-sm w-100 data">
    <thead><tr><th>Name</th><th>Type</th><th>Return Type</th><th>Definer</th><th>Definition</th><th>Action</th></tr></thead>
    <tbody>
    <?php if (empty($routines)): ?>
        <tr><td colspan="6" class="text-muted">No routines found.</td></tr>
    <?php else: ?>
        <?php foreach ($routines as $rt): ?>
            <tr>
                <th><?= $e($rt['name']) ?></th>
                <td><?= $e($rt['type']) ?></td>
                <td><?= $e($rt['return_type'] ?? '—') ?></td>
                <td><?= $e($rt['definer'] ?? '—') ?></td>
                <td style="max-width:420px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><code><?= $e($rt['definition'] ?? '') ?></code></td>
                <td>
                    <form method="post" action="<?= $e($baseUrl) ?>/database/routines/drop" class="d-inline" data-confirm="Drop <?= $e($rt['type']) ?> '<?= $e($rt['name']) ?>'?">
                        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                        <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
                        <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
                        <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
                        <input type="hidden" name="name" value="<?= $e($rt['name']) ?>">
                        <input type="hidden" name="type" value="<?= $e($rt['type']) ?>">
                        <button type="submit" class="btn btn-link btn-sm p-0 text-danger"><img src="<?= $e($baseUrl) ?>/assets/img/b_drop.png" alt="" class="icon"> Drop</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
    <?php endif; ?>
    </tbody>
</table>
