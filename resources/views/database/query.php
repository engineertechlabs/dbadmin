<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var string $csrfToken */
/** @var array $ctx */
/** @var array $tables */
/** @var string $targetTable */
/** @var array $columns */
/** @var array $selectedCols */
/** @var string $condCol */
/** @var string $condOp */
/** @var string $condVal */
/** @var string $sortCol */
/** @var string $sortDir */
/** @var int $limit */
/** @var string $generatedSql */
/** @var array|null $result */
/** @var string|null $error */
?>
<fieldset class="pma-fieldset mb-3">
    <legend><img src="<?= $e($baseUrl) ?>/assets/img/b_sdb.png" alt="" class="icon"> Query by example (<?= $e($ctx['database']) ?>)</legend>
    <form method="post" action="<?= $e($baseUrl) ?>/database/query" class="p-2">
        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
        <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
        <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
        <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">

        <div class="row g-2 mb-2">
            <div class="col-md-3">
                <label class="form-label fw-bold small">Table</label>
                <select name="qb_table" class="form-select form-select-sm" onchange="window.location='<?= $e($baseUrl) ?>/database/query?server=<?= $e(urlencode($ctx['serverId'])) ?>&db=<?= $e(urlencode($ctx['database'])) ?>&schema=<?= $e(urlencode($ctx['schema'])) ?>&qb_table='+encodeURIComponent(this.value)">
                    <?php foreach ($tables as $t): ?>
                        <option value="<?= $e($t['name']) ?>" <?= $t['name'] === $targetTable ? 'selected' : '' ?>><?= $e($t['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-bold small">Columns (blank = *)</label>
                <select name="qb_cols[]" class="form-select form-select-sm" multiple size="3">
                    <?php foreach ($columns as $c): ?>
                        <option value="<?= $e($c['name']) ?>" <?= in_array($c['name'], $selectedCols, true) ? 'selected' : '' ?>><?= $e($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label fw-bold small">Condition (WHERE)</label>
                <div class="d-flex gap-1">
                    <select name="qb_cond_col" class="form-select form-select-sm">
                        <option value="">-- None --</option>
                        <?php foreach ($columns as $c): ?>
                            <option value="<?= $e($c['name']) ?>" <?= $condCol === $c['name'] ? 'selected' : '' ?>><?= $e($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select name="qb_cond_op" class="form-select form-select-sm" style="width:auto;">
                        <?php foreach (['=', '!=', '<', '<=', '>', '>=', 'LIKE', 'IS NULL', 'IS NOT NULL'] as $op): ?>
                            <option value="<?= $e($op) ?>" <?= $condOp === $op ? 'selected' : '' ?>><?= $e($op) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="text" name="qb_cond_val" class="form-control form-control-sm" value="<?= $e($condVal) ?>" placeholder="Value">
                </div>
            </div>
            <div class="col-md-2">
                <label class="form-label fw-bold small">Sort &amp; Limit</label>
                <div class="d-flex gap-1">
                    <select name="qb_sort" class="form-select form-select-sm">
                        <option value="">--</option>
                        <?php foreach ($columns as $c): ?>
                            <option value="<?= $e($c['name']) ?>" <?= $sortCol === $c['name'] ? 'selected' : '' ?>><?= $e($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="number" name="qb_limit" class="form-control form-control-sm" style="width:65px;" value="<?= $e($limit) ?>" min="1" max="500">
                </div>
            </div>
        </div>

        <?php if ($generatedSql !== ''): ?>
            <div class="mb-2">
                <span class="small fw-bold">SQL Preview:</span>
                <code class="d-block bg-white border p-1 mt-1"><?= $e($generatedSql) ?></code>
            </div>
        <?php endif; ?>

        <button type="submit" class="btn btn-sm btn-primary">Submit Query</button>
    </form>
</fieldset>

<?php if ($error !== null): ?>
    <div class="alert alert-danger"><?= $e($error) ?></div>
<?php elseif ($result !== null): ?>
    <div class="alert alert-success py-1 px-2 mb-2"><?= $e($result['row_count']) ?> row(s) returned (<?= $e($result['duration_ms']) ?> ms)</div>
    <div class="uda-table-scroll">
        <table class="table table-striped table-sm w-100 data">
            <thead><tr><?php foreach ($result['columns'] as $c): ?><th><?= $e($c) ?></th><?php endforeach; ?></tr></thead>
            <tbody>
            <?php foreach ($result['rows'] as $row): ?>
                <tr><?php foreach ($result['columns'] as $c): ?><td><?= $row[$c] === null ? '<span class="uda-null">NULL</span>' : $e($row[$c]) ?></td><?php endforeach; ?></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
