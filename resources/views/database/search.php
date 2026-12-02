<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var array $ctx */
/** @var array $tables */
/** @var string $term */
/** @var array $selectedTables */
/** @var string $mode */
/** @var bool $caseSensitive */
/** @var array|null $results */
?>
<fieldset class="pma-fieldset mb-3">
    <legend><img src="<?= $e($baseUrl) ?>/assets/img/b_search.png" alt="" class="icon"> Search in database <?= $e($ctx['database']) ?></legend>
    <form method="get" action="<?= $e($baseUrl) ?>/database/search" class="p-2">
        <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
        <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
        <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">

        <div class="row g-2 mb-2" style="max-width:720px;">
            <div class="col-md-6">
                <label class="form-label fw-bold small">Words or values to search for</label>
                <input type="text" name="q" class="form-control form-control-sm" value="<?= $e($term) ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-bold small">Match mode</label>
                <select name="mode" class="form-select form-select-sm">
                    <option value="partial" <?= $mode === 'partial' ? 'selected' : '' ?>>Partial (LIKE %...%)</option>
                    <option value="exact" <?= $mode === 'exact' ? 'selected' : '' ?>>Exact (=)</option>
                </select>
            </div>
            <div class="col-md-3 d-flex align-items-end">
                <label class="small mb-1"><input type="checkbox" name="case_sensitive" value="1" <?= $caseSensitive ? 'checked' : '' ?>> Case-sensitive</label>
            </div>
        </div>

        <div class="mb-2">
            <label class="form-label fw-bold small">Inside tables (leave unchecked for all)</label>
            <select name="tables[]" class="form-select form-select-sm" multiple size="5" style="max-width:420px;">
                <?php foreach ($tables as $t): ?>
                    <option value="<?= $e($t['name']) ?>" <?= in_array($t['name'], $selectedTables, true) ? 'selected' : '' ?>><?= $e($t['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <button type="submit" class="btn btn-sm btn-primary">Go</button>
    </form>
</fieldset>

<?php if ($results !== null): ?>
    <fieldset class="pma-fieldset">
        <legend>Search results for "<?= $e($term) ?>"</legend>
        <div class="p-2">
            <?php if (empty($results)): ?>
                <p class="text-muted mb-0">No matching records found.</p>
            <?php else: ?>
                <table class="table table-striped table-sm w-100 data mb-0">
                    <thead><tr><th>Table</th><th>Matches</th><th>Action</th></tr></thead>
                    <tbody>
                    <?php foreach ($results as $r): ?>
                        <?php
                        $bUrl = $baseUrl . '/table/browse?' . http_build_query([
                            'server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema'], 'table' => $r['table'],
                        ]);
                        ?>
                        <tr>
                            <th><?= $e($r['table']) ?></th>
                            <td><?= $e($r['matches']) ?> match(es)</td>
                            <td><a href="<?= $e($bUrl) ?>"><img src="<?= $e($baseUrl) ?>/assets/img/b_browse.png" alt="" class="icon"> Browse</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </fieldset>
<?php endif; ?>
