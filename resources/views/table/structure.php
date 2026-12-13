<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var string $csrfToken */
/** @var array $ctx */
/** @var array $structure */
/** @var array $indexes */
/** @var array $constraints */
/** @var array $foreignKeys */
/** @var string $createSql */
/** @var string $driverName */
?>
<div class="table-responsive mb-3">
<table id="tablestructure" class="table table-striped table-hover table-sm w-100 data">
    <thead>
    <tr>
        <th>#</th>
        <th>Name</th>
        <th>Type</th>
        <th>Null</th>
        <th>Default</th>
        <th>Extra</th>
        <th>Action</th>
    </tr>
    </thead>
    <tbody>
    <?php foreach ($structure as $col): ?>
        <tr>
            <td class="text-end"><?= $e($col['ordinal_position']) ?></td>
            <th class="text-nowrap">
                <?= $e($col['name']) ?>
                <?php if (!empty($col['is_primary'])): ?>
                    <img src="<?= $e($baseUrl) ?>/assets/img/b_primary.png" alt="PK" title="Primary" class="icon">
                <?php endif; ?>
            </th>
            <td class="text-nowrap"><?= $e($col['full_type']) ?></td>
            <td><?= !empty($col['is_nullable']) ? 'Yes' : 'No' ?></td>
            <td class="text-nowrap"><?= $col['column_default'] !== null ? $e($col['column_default']) : '<span class="uda-null">None</span>' ?></td>
            <td class="text-nowrap">
                <?php if (!empty($col['is_auto_increment'])): ?>
                    <?= $driverName === 'pgsql' ? 'IDENTITY / SERIAL' : 'AUTO_INCREMENT' ?>
                <?php endif; ?>
                <?php if (!empty($col['generated_mode'])): ?>
                    GENERATED
                <?php endif; ?>
            </td>
            <td class="text-nowrap">
                <button type="button" class="btn btn-link btn-sm p-0 me-2" onclick="var el=document.getElementById('mod_col_<?= $e($col['ordinal_position']) ?>');el.style.display=el.style.display==='none'?'table-row':'none';">
                    <img src="<?= $e($baseUrl) ?>/assets/img/b_edit.png" alt="" class="icon"> Change
                </button>
                <form method="post" action="<?= $e($baseUrl) ?>/table/column/drop" class="d-inline"
                      data-confirm="Drop column '<?= $e($col['name']) ?>'?">
                    <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                    <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
                    <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
                    <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
                    <input type="hidden" name="table" value="<?= $e($ctx['table']) ?>">
                    <input type="hidden" name="column_name" value="<?= $e($col['name']) ?>">
                    <button type="submit" class="btn btn-link btn-sm p-0 text-danger">
                        <img src="<?= $e($baseUrl) ?>/assets/img/b_drop.png" alt="" class="icon"> Drop
                    </button>
                </form>
            </td>
        </tr>
        <tr id="mod_col_<?= $e($col['ordinal_position']) ?>" style="display:none;background:#f8f9fa;">
            <td colspan="7">
                <form method="post" action="<?= $e($baseUrl) ?>/table/column/modify" class="d-flex flex-wrap gap-2 align-items-center p-1">
                    <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                    <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
                    <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
                    <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
                    <input type="hidden" name="table" value="<?= $e($ctx['table']) ?>">
                    <input type="hidden" name="old_name" value="<?= $e($col['name']) ?>">
                    <input type="text" name="col_name" class="form-control form-control-sm" style="width:140px;" value="<?= $e($col['name']) ?>" required>
                    <input type="text" name="col_type" class="form-control form-control-sm" style="width:160px;" value="<?= $e($col['full_type']) ?>" required>
                    <input type="text" name="col_default" class="form-control form-control-sm" style="width:130px;" value="<?= $e($col['column_default'] ?? '') ?>" placeholder="Default">
                    <label class="small mb-0"><input type="checkbox" name="col_nullable" value="1" <?= !empty($col['is_nullable']) ? 'checked' : '' ?>> Null</label>
                    <button type="submit" class="btn btn-sm btn-primary py-0">Save</button>
                </form>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>

<fieldset class="pma-fieldset mb-3">
    <legend><img src="<?= $e($baseUrl) ?>/assets/img/b_column_add.png" alt="" class="icon"> Add column</legend>
    <form method="post" action="<?= $e($baseUrl) ?>/table/column/add" class="d-flex flex-wrap gap-2 align-items-center p-2">
        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
        <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
        <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
        <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
        <input type="hidden" name="table" value="<?= $e($ctx['table']) ?>">
        <input type="text" name="col_name" class="form-control form-control-sm" style="width:160px;" placeholder="Column name" required>
        <input type="text" name="col_type" class="form-control form-control-sm" style="width:160px;" placeholder="<?= $driverName === 'pgsql' ? 'VARCHAR(255) / INTEGER' : 'VARCHAR(255) / INT' ?>" required>
        <input type="text" name="col_default" class="form-control form-control-sm" style="width:140px;" placeholder="Default (optional)">
        <div class="form-check">
            <input type="checkbox" name="col_nullable" value="1" class="form-check-input" id="add_col_null" checked>
            <label class="form-check-label" for="add_col_null">Null</label>
        </div>
        <input type="submit" value="Go" class="btn btn-primary btn-sm">
    </form>
</fieldset>

<fieldset class="pma-fieldset mb-3">
    <legend><img src="<?= $e($baseUrl) ?>/assets/img/b_index.png" alt="" class="icon"> Indexes</legend>
    <div class="p-2">
        <table class="table table-striped table-sm w-auto mb-2">
            <thead>
            <tr><th>Keyname</th><th>Type</th><th>Unique</th><th>Column</th><th>Action</th></tr>
            </thead>
            <tbody>
            <?php if (empty($indexes)): ?>
                <tr><td colspan="5" class="text-muted">No index defined!</td></tr>
            <?php else: ?>
                <?php foreach ($indexes as $idx): ?>
                    <tr>
                        <th><?= $e($idx['name']) ?></th>
                        <td><?= $e($idx['method']) ?></td>
                        <td><?= !empty($idx['is_unique']) ? 'Yes' : 'No' ?></td>
                        <td><?= $e($idx['columns']) ?></td>
                        <td>
                            <?php if (empty($idx['is_primary'])): ?>
                                <form method="post" action="<?= $e($baseUrl) ?>/table/index/drop" class="d-inline"
                                      data-confirm="Drop index '<?= $e($idx['name']) ?>'?">
                                    <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                                    <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
                                    <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
                                    <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
                                    <input type="hidden" name="table" value="<?= $e($ctx['table']) ?>">
                                    <input type="hidden" name="index_name" value="<?= $e($idx['name']) ?>">
                                    <button type="submit" class="btn btn-link btn-sm p-0 text-danger">
                                        <img src="<?= $e($baseUrl) ?>/assets/img/b_drop.png" alt="" class="icon"> Drop
                                    </button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>

        <form method="post" action="<?= $e($baseUrl) ?>/table/index/add" class="d-flex flex-wrap gap-2 align-items-center">
            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
            <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
            <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
            <input type="hidden" name="table" value="<?= $e($ctx['table']) ?>">
            <input type="text" name="index_name" class="form-control form-control-sm" style="width:160px;" placeholder="Index name" required>
            <select name="index_type" class="form-select form-select-sm" style="width:auto;">
                <?php if ($driverName === 'pgsql'): ?>
                    <option value="BTREE">BTREE</option>
                    <option value="UNIQUE">UNIQUE</option>
                    <option value="HASH">HASH</option>
                    <option value="GIN">GIN</option>
                    <option value="GIST">GIST</option>
                    <option value="BRIN">BRIN</option>
                <?php else: ?>
                    <option value="INDEX">INDEX (BTREE)</option>
                    <option value="UNIQUE">UNIQUE</option>
                    <option value="FULLTEXT">FULLTEXT</option>
                    <option value="SPATIAL">SPATIAL</option>
                <?php endif; ?>
            </select>
            <select name="index_columns[]" class="form-select form-select-sm" style="width:auto;" multiple size="2" required>
                <?php foreach ($structure as $col): ?>
                    <option value="<?= $e($col['name']) ?>"><?= $e($col['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="submit" value="Create index" class="btn btn-secondary btn-sm">
        </form>
    </div>
</fieldset>

<fieldset class="pma-fieldset mb-3">
    <legend><img src="<?= $e($baseUrl) ?>/assets/img/b_relations.png" alt="" class="icon"> Foreign Keys</legend>
    <div class="p-2">
        <?php if (!empty($foreignKeys)): ?>
            <table class="table table-striped table-sm w-auto mb-2">
                <thead><tr><th>Constraint</th><th>Column</th><th>References</th><th>On Update</th><th>On Delete</th><th>Action</th></tr></thead>
                <tbody>
                <?php foreach ($foreignKeys as $fk): ?>
                    <tr>
                        <td><?= $e($fk['name']) ?></td>
                        <td><?= $e($fk['column_name']) ?></td>
                        <td><?= $e(($fk['referenced_schema'] ? $fk['referenced_schema'] . '.' : '') . $fk['referenced_table'] . '.' . $fk['referenced_column']) ?></td>
                        <td><?= $e($fk['on_update']) ?></td>
                        <td><?= $e($fk['on_delete']) ?></td>
                        <td>
                            <form method="post" action="<?= $e($baseUrl) ?>/table/fk/drop" class="d-inline"
                                  data-confirm="Drop foreign key '<?= $e($fk['name']) ?>'?">
                                <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                                <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
                                <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
                                <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
                                <input type="hidden" name="table" value="<?= $e($ctx['table']) ?>">
                                <input type="hidden" name="fk_name" value="<?= $e($fk['name']) ?>">
                                <button type="submit" class="btn btn-link btn-sm p-0 text-danger">
                                    <img src="<?= $e($baseUrl) ?>/assets/img/b_drop.png" alt="" class="icon"> Drop
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p class="text-muted small mb-2">No foreign keys defined.</p>
        <?php endif; ?>

        <form method="post" action="<?= $e($baseUrl) ?>/table/fk/add" class="d-flex flex-wrap gap-2 align-items-center">
            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
            <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
            <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
            <input type="hidden" name="table" value="<?= $e($ctx['table']) ?>">
            <input type="text" name="fk_name" class="form-control form-control-sm" style="width:130px;" placeholder="Constraint name">
            <select name="fk_column" class="form-select form-select-sm" style="width:auto;" required>
                <?php foreach ($structure as $col): ?>
                    <option value="<?= $e($col['name']) ?>"><?= $e($col['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <span>→</span>
            <select name="ref_table" class="form-select form-select-sm" style="width:auto;" required>
                <?php foreach ($tables ?? [] as $t): ?>
                    <option value="<?= $e($t['name']) ?>"><?= $e($t['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="text" name="ref_column" class="form-control form-control-sm" style="width:120px;" placeholder="Ref column" required>
            <select name="on_update" class="form-select form-select-sm" style="width:auto;" title="ON UPDATE">
                <?php foreach (['NO ACTION', 'RESTRICT', 'CASCADE', 'SET NULL'] as $act): ?>
                    <option value="<?= $act ?>">ON UPDATE <?= $act ?></option>
                <?php endforeach; ?>
            </select>
            <select name="on_delete" class="form-select form-select-sm" style="width:auto;" title="ON DELETE">
                <?php foreach (['NO ACTION', 'RESTRICT', 'CASCADE', 'SET NULL'] as $act): ?>
                    <option value="<?= $act ?>">ON DELETE <?= $act ?></option>
                <?php endforeach; ?>
            </select>
            <input type="submit" value="Add FK" class="btn btn-secondary btn-sm">
        </form>
    </div>
</fieldset>

<?php if (!empty($constraints)): ?>
<fieldset class="pma-fieldset mb-3">
    <legend>Constraints</legend>
    <div class="p-2">
        <table class="table table-striped table-sm w-auto mb-0">
            <thead><tr><th>Name</th><th>Type</th><th>Definition</th></tr></thead>
            <tbody>
            <?php foreach ($constraints as $con): ?>
                <tr>
                    <td><?= $e($con['name']) ?></td>
                    <td><?= $e($con['type']) ?></td>
                    <td><code><?= $e($con['definition']) ?></code></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</fieldset>
<?php endif; ?>

<fieldset class="pma-fieldset">
    <legend>DDL</legend>
    <pre class="p-2 mb-0 small bg-white border"><?= $e($createSql) ?></pre>
</fieldset>
