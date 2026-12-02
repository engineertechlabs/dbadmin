<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var array $ctx */
/** @var array $structure */
/** @var array $primaryKeys */
/** @var array|null $results */
/** @var string $glue */
/** @var string $driverName */
?>
<fieldset class="pma-fieldset mb-3">
    <legend><img src="<?= $e($baseUrl) ?>/assets/img/b_search.png" alt="" class="icon"> Search table: <?= $e($ctx['table']) ?></legend>
    <form method="get" action="<?= $e($baseUrl) ?>/table/search" class="p-2">
        <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
        <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
        <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
        <input type="hidden" name="table" value="<?= $e($ctx['table']) ?>">
        <input type="hidden" name="run" value="1">

        <div class="mb-2 d-flex gap-2 align-items-center">
            <label class="small fw-bold mb-0">Combine conditions with:</label>
            <select name="glue" class="form-select form-select-sm" style="width:auto;">
                <option value="AND" <?= ($glue ?? 'AND') === 'AND' ? 'selected' : '' ?>>AND (all match)</option>
                <option value="OR" <?= ($glue ?? 'AND') === 'OR' ? 'selected' : '' ?>>OR (any match)</option>
            </select>
        </div>

        <table class="table table-striped table-sm w-100 data mb-2">
            <thead><tr><th>Column</th><th>Type</th><th>Operator</th><th>Value</th></tr></thead>
            <tbody>
            <?php foreach ($structure as $i => $col): ?>
                <tr>
                    <th><?= $e($col['name']) ?><input type="hidden" name="col[<?= $i ?>]" value="<?= $e($col['name']) ?>"></th>
                    <td><code><?= $e($col['full_type']) ?></code></td>
                    <td>
                        <select name="op[<?= $i ?>]" class="form-select form-select-sm">
                            <option value="=">=</option>
                            <option value="!=">!=</option>
                            <option value="LIKE">LIKE</option>
                            <?php if ($driverName === 'pgsql'): ?><option value="ILIKE">ILIKE</option><?php endif; ?>
                            <option value=">">&gt;</option>
                            <option value=">=">&gt;=</option>
                            <option value="<">&lt;</option>
                            <option value="<=">&lt;=</option>
                            <option value="IS NULL">IS NULL</option>
                            <option value="IS NOT NULL">IS NOT NULL</option>
                        </select>
                    </td>
                    <td><input type="text" name="val[<?= $i ?>]" class="form-control form-control-sm"></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <button type="submit" class="btn btn-sm btn-primary">Go</button>
    </form>
</fieldset>

<?php if ($results !== null): ?>
    <div class="alert alert-success py-1 px-2 mb-2">
        Results: <?= $e(count($results['rows'])) ?> of <?= $e($results['total']) ?> (<?= $e($results['duration_ms'] ?? 0) ?> ms)
    </div>
    <div class="uda-table-scroll">
        <table class="table table-striped table-sm w-100 data">
            <thead>
            <tr>
                <?php if (!empty($primaryKeys)): ?><th>Action</th><?php endif; ?>
                <?php foreach ($structure as $col): ?><th><?= $e($col['name']) ?></th><?php endforeach; ?>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($results['rows'] as $row): ?>
                <tr>
                    <?php if (!empty($primaryKeys)): ?>
                        <?php
                        $pkMap = [];
                        foreach ($primaryKeys as $pkCol) {
                            $pkMap[$pkCol] = $row[$pkCol] ?? null;
                        }
                        $editUrl = $baseUrl . '/table/edit?' . http_build_query([
                            'server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema'], 'table' => $ctx['table'], 'pk' => json_encode($pkMap),
                        ]);
                        ?>
                        <td class="text-nowrap"><a href="<?= $e($editUrl) ?>"><img src="<?= $e($baseUrl) ?>/assets/img/b_edit.png" alt="" class="icon"> Edit</a></td>
                    <?php endif; ?>
                    <?php foreach ($structure as $col): ?>
                        <?php $v = $row[$col['name']] ?? null; ?>
                        <td><?= $v === null ? '<span class="uda-null">NULL</span>' : $e($v) ?></td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
