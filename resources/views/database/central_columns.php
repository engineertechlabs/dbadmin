<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var string $csrfToken */
/** @var array $ctx */
/** @var array $columns */
/** @var string $driverName */
?>
<h2 class="h6 fw-bold mb-2"><img src="<?= $e($baseUrl) ?>/assets/img/centralColumns.png" alt="" class="icon"> Central Columns — <?= $e($ctx['database']) ?></h2>

<div class="alert alert-primary py-1 px-2 mb-2 small">
    Application-level reusable column definitions (stored in Unified DB Admin configuration rather than phpMyAdmin's <code>pma__central_columns</code>).
</div>

<table class="table table-striped table-sm w-100 data mb-3">
    <thead><tr><th>Name</th><th>Type</th><th>Nullable</th><th>Default</th><th>Comment</th><th>Action</th></tr></thead>
    <tbody>
    <?php if (empty($columns)): ?>
        <tr><td colspan="6" class="text-muted">No central columns defined for this database.</td></tr>
    <?php else: ?>
        <?php foreach ($columns as $col): ?>
            <tr>
                <th><?= $e($col['name']) ?></th>
                <td><code><?= $e($col['type']) ?></code></td>
                <td><?= !empty($col['nullable']) ? 'Yes' : 'No' ?></td>
                <td><?= $e($col['default'] ?? '') ?></td>
                <td><?= $e($col['comment'] ?? '') ?></td>
                <td>
                    <form method="post" action="<?= $e($baseUrl) ?>/database/central-columns/delete" class="d-inline">
                        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                        <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
                        <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
                        <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
                        <input type="hidden" name="col_name" value="<?= $e($col['name']) ?>">
                        <button type="submit" class="btn btn-link btn-sm p-0 text-danger">Delete</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
    <?php endif; ?>
    </tbody>
</table>

<fieldset class="pma-fieldset">
    <legend>Add central column</legend>
    <form method="post" action="<?= $e($baseUrl) ?>/database/central-columns/save" class="d-flex flex-wrap gap-2 align-items-center p-2">
        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
        <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
        <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
        <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
        <input type="text" name="col_name" class="form-control form-control-sm" style="width:150px;" placeholder="Column name" required>
        <input type="text" name="col_type" class="form-control form-control-sm" style="width:150px;" value="VARCHAR(255)" required>
        <input type="text" name="col_default" class="form-control form-control-sm" style="width:120px;" placeholder="Default">
        <input type="text" name="col_comment" class="form-control form-control-sm" style="width:160px;" placeholder="Comment">
        <label class="small mb-0"><input type="checkbox" name="col_nullable" value="1" checked> Nullable</label>
        <button type="submit" class="btn btn-sm btn-primary">Save</button>
    </form>
</fieldset>
