<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var string $csrfToken */
/** @var array $ctx */
/** @var string $driverName */
/** @var array|null $maintResult */
?>
<?php if (!empty($maintResult)): ?>
    <fieldset class="pma-fieldset mb-3">
        <legend>Maintenance Output</legend>
        <div class="p-2">
            <table class="table table-striped table-sm w-auto mb-0">
                <thead>
                <tr>
                    <?php foreach (array_keys($maintResult[0]) as $col): ?>
                        <th><?= $e($col) ?></th>
                    <?php endforeach; ?>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($maintResult as $r): ?>
                    <tr>
                        <?php foreach ($r as $v): ?>
                            <td><?= $e($v ?? '') ?></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </fieldset>
<?php endif; ?>

<div class="row g-3">
    <div class="col-md-6">
        <fieldset class="pma-fieldset">
            <legend>Rename table</legend>
            <form method="post" action="<?= $e($baseUrl) ?>/table/operations" class="d-flex gap-2 p-2">
                <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
                <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
                <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
                <input type="hidden" name="table" value="<?= $e($ctx['table']) ?>">
                <input type="hidden" name="operation" value="rename">
                <input type="text" name="new_name" class="form-control form-control-sm" value="<?= $e($ctx['table']) ?>" required>
                <button type="submit" class="btn btn-sm btn-primary">Go</button>
            </form>
        </fieldset>
    </div>

    <div class="col-md-6">
        <fieldset class="pma-fieldset">
            <legend>Copy table to</legend>
            <form method="post" action="<?= $e($baseUrl) ?>/table/operations" class="d-flex gap-2 align-items-center flex-wrap p-2">
                <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
                <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
                <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
                <input type="hidden" name="table" value="<?= $e($ctx['table']) ?>">
                <input type="hidden" name="operation" value="duplicate">
                <input type="text" name="target_name" class="form-control form-control-sm" style="width:180px;" placeholder="New table name" required>
                <label class="small mb-0">
                    <input type="checkbox" name="with_data" value="1" checked> Structure and data
                </label>
                <button type="submit" class="btn btn-sm btn-primary">Go</button>
            </form>
        </fieldset>
    </div>

    <div class="col-md-6">
        <fieldset class="pma-fieldset">
            <legend>Table comment</legend>
            <form method="post" action="<?= $e($baseUrl) ?>/table/operations" class="d-flex gap-2 p-2">
                <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
                <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
                <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
                <input type="hidden" name="table" value="<?= $e($ctx['table']) ?>">
                <input type="hidden" name="operation" value="comment">
                <input type="text" name="table_comment" class="form-control form-control-sm" placeholder="Table comment">
                <button type="submit" class="btn btn-sm btn-secondary">Save</button>
            </form>
        </fieldset>
    </div>

    <div class="col-md-6">
        <fieldset class="pma-fieldset">
            <legend>Table maintenance (<?= $e($driverName === 'pgsql' ? 'PostgreSQL' : 'MariaDB/MySQL') ?>)</legend>
            <div class="d-flex flex-wrap gap-2 p-2">
                <?php
                $maintOps = $driverName === 'pgsql'
                    ? ['ANALYZE' => 'Analyze table', 'VACUUM' => 'Vacuum table', 'REINDEX' => 'Reindex table']
                    : ['ANALYZE' => 'Analyze table', 'OPTIMIZE' => 'Optimize table', 'CHECK' => 'Check table', 'REPAIR' => 'Repair table'];
                ?>
                <?php foreach ($maintOps as $opKey => $opLabel): ?>
                    <form method="post" action="<?= $e($baseUrl) ?>/table/operations" class="d-inline">
                        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                        <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
                        <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
                        <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
                        <input type="hidden" name="table" value="<?= $e($ctx['table']) ?>">
                        <input type="hidden" name="operation" value="maintenance">
                        <input type="hidden" name="maint_op" value="<?= $e($opKey) ?>">
                        <button type="submit" class="btn btn-sm btn-secondary"><?= $e($opLabel) ?></button>
                    </form>
                <?php endforeach; ?>
                <form method="post" action="<?= $e($baseUrl) ?>/table/operations" class="d-inline" data-confirm="Reset auto-increment / identity sequence for '<?= $e($ctx['table']) ?>'?">
                    <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                    <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
                    <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
                    <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
                    <input type="hidden" name="table" value="<?= $e($ctx['table']) ?>">
                    <input type="hidden" name="operation" value="reset_autoinc">
                    <button type="submit" class="btn btn-sm btn-secondary">Reset Auto-Increment</button>
                </form>
            </div>
        </fieldset>
    </div>

    <div class="col-md-12">
        <fieldset class="pma-fieldset">
            <legend class="text-danger">Delete data or table</legend>
            <div class="p-2 d-flex gap-3">
                <form method="post" action="<?= $e($baseUrl) ?>/table/operations"
                      data-confirm="Truncate table '<?= $e($ctx['table']) ?>'? All rows will be deleted.">
                    <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                    <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
                    <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
                    <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
                    <input type="hidden" name="table" value="<?= $e($ctx['table']) ?>">
                    <input type="hidden" name="operation" value="truncate">
                    <button type="submit" class="btn btn-sm btn-warning">
                        <img src="<?= $e($baseUrl) ?>/assets/img/b_empty.png" alt="" class="icon"> Empty the table (TRUNCATE)
                    </button>
                </form>

                <form method="post" action="<?= $e($baseUrl) ?>/table/operations"
                      data-confirm="DROP table '<?= $e($ctx['table']) ?>'? This cannot be undone.">
                    <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                    <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
                    <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
                    <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
                    <input type="hidden" name="table" value="<?= $e($ctx['table']) ?>">
                    <input type="hidden" name="operation" value="drop">
                    <button type="submit" class="btn btn-sm btn-danger">
                        <img src="<?= $e($baseUrl) ?>/assets/img/b_drop.png" alt="" class="icon"> Delete the table (DROP)
                    </button>
                </form>
            </div>
        </fieldset>
    </div>
</div>
