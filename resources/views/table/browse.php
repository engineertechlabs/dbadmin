<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var string $csrfToken */
/** @var array $ctx */
/** @var array $structure */
/** @var array $primaryKeys */
/** @var array $rows */
/** @var int $total */
/** @var int $limit */
/** @var int $offset */
/** @var string $sort */
/** @var string $dir */
/** @var string $filterCol */
/** @var string $filterOp */
/** @var string $filterVal */

$baseParams = [
    'server' => $ctx['serverId'],
    'db' => $ctx['database'],
    'schema' => $ctx['schema'],
    'table' => $ctx['table'],
];
$stateParams = $baseParams;
if ($filterCol !== '') {
    $stateParams['filter_col'] = $filterCol;
    $stateParams['filter_op'] = $filterOp;
    $stateParams['filter_val'] = $filterVal;
}
$buildUrl = static function (array $extra) use ($baseUrl, $stateParams): string {
    return $baseUrl . '/table/browse?' . http_build_query(array_merge($stateParams, $extra));
};
$colNames = array_column($structure, 'name');
$currentPage = (int) floor($offset / $limit) + 1;
$totalPages = max(1, (int) ceil($total / $limit));
?>
<div class="alert alert-primary py-1 px-2 mb-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
        Showing rows <?= $e($total === 0 ? 0 : $offset + 1) ?> - <?= $e(min($offset + $limit, $total)) ?>
        (<?= $e(number_format($total)) ?> total, Query took <?= $e($durationMs ?? 0) ?> ms)
    </div>
    <div class="d-flex gap-2 align-items-center flex-wrap">
        <input type="search" id="uda_browse_quick_filter" class="form-control form-control-sm" style="width:145px;" placeholder="Filter this page..." onkeyup="var q=this.value.toLowerCase();document.querySelectorAll('#uda_browse_tbody tr').forEach(function(tr){tr.style.display=tr.textContent.toLowerCase().indexOf(q)!==-1?'':'none';});">
    <form method="get" action="<?= $e($baseUrl) ?>/table/browse" class="d-flex gap-1 align-items-center flex-wrap">
        <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
        <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
        <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
        <input type="hidden" name="table" value="<?= $e($ctx['table']) ?>">
        <select name="filter_col" class="form-select form-select-sm" style="width:auto;">
            <option value="">Filter column...</option>
            <?php foreach ($colNames as $cn): ?>
                <option value="<?= $e($cn) ?>" <?= $filterCol === $cn ? 'selected' : '' ?>><?= $e($cn) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="filter_op" class="form-select form-select-sm" style="width:auto;">
            <?php foreach (['=', '!=', '<', '<=', '>', '>=', 'LIKE', 'IS NULL', 'IS NOT NULL'] as $op): ?>
                <option value="<?= $e($op) ?>" <?= $filterOp === $op ? 'selected' : '' ?>><?= $e($op) ?></option>
            <?php endforeach; ?>
        </select>
        <input type="text" name="filter_val" class="form-control form-control-sm" style="width:130px;" value="<?= $e($filterVal) ?>" placeholder="Value">
        <select name="limit" class="form-select form-select-sm" style="width:auto;">
            <?php foreach ([25, 50, 100, 250] as $l): ?>
                <option value="<?= $l ?>" <?= $limit === $l ? 'selected' : '' ?>><?= $l ?></option>
            <?php endforeach; ?>
        </select>
        <input type="submit" value="Go" class="btn btn-secondary btn-sm">
        <?php if ($filterCol !== ''): ?>
            <a class="btn btn-link btn-sm p-0" href="<?= $e($baseUrl . '/table/browse?' . http_build_query(array_merge($baseParams, ['limit' => $limit]))) ?>">Clear</a>
        <?php endif; ?>
    </form>
    </div>
</div>

<?php if (empty($primaryKeys)): ?>
    <div class="alert alert-primary py-1 px-2 mb-2 small">
        <img src="<?= $e($baseUrl) ?>/assets/img/s_notice.png" alt="" class="icon">
        This table does not contain a primary key. Row edit, copy, delete, and bulk selection are disabled for safety.
    </div>
<?php endif; ?>

<form id="uda_bulk_form" method="post" action="<?= $e($baseUrl) ?>/table/bulk">
    <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
    <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
    <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
    <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
    <input type="hidden" name="table" value="<?= $e($ctx['table']) ?>">

    <div class="uda-table-scroll">
        <table class="table table-striped table-hover table-sm w-100 data">
            <thead>
            <tr>
                <th>#</th>
                <?php if (!empty($primaryKeys)): ?>
                    <th><input type="checkbox" id="uda_check_all" title="Check all"></th>
                    <th colspan="3"></th>
                <?php endif; ?>
                <?php foreach ($colNames as $cn): ?>
                    <?php
                    $nextDir = ($sort === $cn && $dir === 'ASC') ? 'DESC' : 'ASC';
                    $sortUrl = $buildUrl(['sort' => $cn, 'dir' => $nextDir, 'limit' => $limit, 'offset' => 0]);
                    ?>
                    <th>
                        <a href="<?= $e($sortUrl) ?>" class="text-nowrap">
                            <?= $e($cn) ?>
                            <?php if ($sort === $cn): ?>
                                <img src="<?= $e($baseUrl) ?>/assets/img/<?= $dir === 'ASC' ? 's_asc.png' : 's_desc.png' ?>" alt="" class="icon">
                            <?php endif; ?>
                        </a>
                    </th>
                <?php endforeach; ?>
            </tr>
            </thead>
            <tbody id="uda_browse_tbody">
            <?php if (empty($rows)): ?>
                <tr><td colspan="<?= count($colNames) + (!empty($primaryKeys) ? 5 : 1) ?>" class="text-center text-muted">Empty result set.</td></tr>
            <?php else: ?>
                <?php foreach ($rows as $rIdx => $row): ?>
                    <?php
                    $pkMap = [];
                    foreach ($primaryKeys as $pkCol) {
                        if (array_key_exists($pkCol, $row)) {
                            $pkMap[$pkCol] = $row[$pkCol];
                        }
                    }
                    $pkJson = json_encode($pkMap);
                    ?>
                    <tr>
                        <td class="text-muted text-end"><?= $e($offset + $rIdx + 1) ?></td>
                        <?php if (!empty($primaryKeys)): ?>
                            <td><input type="checkbox" class="uda-row-cb" name="selected_pks[]" value="<?= $e($pkJson) ?>"></td>
                            <td class="text-nowrap">
                                <a href="<?= $e($baseUrl . '/table/edit?' . http_build_query(array_merge($baseParams, ['pk' => $pkJson]))) ?>">
                                    <img src="<?= $e($baseUrl) ?>/assets/img/b_edit.png" alt="" class="icon"> Edit
                                </a>
                            </td>
                            <td class="text-nowrap">
                                <a href="<?= $e($baseUrl . '/table/insert?' . http_build_query(array_merge($baseParams, ['copy_pk' => $pkJson]))) ?>">
                                    <img src="<?= $e($baseUrl) ?>/assets/img/b_insrow.png" alt="" class="icon"> Copy
                                </a>
                            </td>
                            <td class="text-nowrap">
                                <button type="button" class="btn btn-link btn-sm p-0 text-danger uda-single-delete" data-pk="<?= $e($pkJson) ?>">
                                    <img src="<?= $e($baseUrl) ?>/assets/img/b_drop.png" alt="" class="icon"> Delete
                                </button>
                            </td>
                        <?php endif; ?>
                        <?php foreach ($colNames as $cn): ?>
                            <?php $val = $row[$cn] ?? null; ?>
                            <td class="text-nowrap" style="max-width:320px;overflow:hidden;text-overflow:ellipsis;">
                                <?php if ($val === null): ?>
                                    <span class="uda-null">NULL</span>
                                <?php else: ?>
                                    <?php
                                    $strVal = (string) $val;
                                    $isBinary = !mb_check_encoding($strVal, 'UTF-8') || str_contains($strVal, "\0");
                                    ?>
                                    <?php if ($isBinary): ?>
                                        <span class="uda-null">[BLOB - <?= $e(strlen($strVal)) ?> B]</span>
                                    <?php else: ?>
                                        <?= $e(mb_strimwidth($strVal, 0, 120, '…')) ?>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if (!empty($primaryKeys) && !empty($rows)): ?>
        <div class="d-flex flex-wrap align-items-center gap-2 mt-2 py-1 px-2 bg-light border">
            <span class="small">With selected (<span id="uda_selected_count">0</span>):</span>
            <button type="submit" name="bulk_action" value="export_csv" class="btn btn-sm btn-secondary py-0">
                <img src="<?= $e($baseUrl) ?>/assets/img/b_export.png" alt="" class="icon"> Export CSV
            </button>
            <button type="submit" name="bulk_action" value="delete" id="uda_bulk_delete_btn" class="btn btn-sm btn-danger py-0">
                <img src="<?= $e($baseUrl) ?>/assets/img/b_drop.png" alt="" class="icon"> Delete
            </button>
        </div>
    <?php endif; ?>
</form>

<!-- Hidden single-row delete form -->
<form id="uda_single_delete_form" method="post" action="<?= $e($baseUrl) ?>/table/delete" style="display:none;">
    <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
    <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
    <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
    <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
    <input type="hidden" name="table" value="<?= $e($ctx['table']) ?>">
    <input type="hidden" name="pk" id="uda_single_delete_pk" value="">
</form>

<div class="d-flex align-items-center gap-2 mt-2">
    <ul class="pagination pagination-sm mb-0">
        <?php if ($offset > 0): ?>
            <li class="page-item"><a class="page-link" href="<?= $e($buildUrl(['offset' => 0, 'limit' => $limit, 'sort' => $sort, 'dir' => $dir])) ?>">&lt;&lt;</a></li>
            <li class="page-item"><a class="page-link" href="<?= $e($buildUrl(['offset' => max(0, $offset - $limit), 'limit' => $limit, 'sort' => $sort, 'dir' => $dir])) ?>">&lt;</a></li>
        <?php endif; ?>
        <li class="page-item active"><span class="page-link">Page <?= $e($currentPage) ?> / <?= $e($totalPages) ?></span></li>
        <?php if ($offset + $limit < $total): ?>
            <li class="page-item"><a class="page-link" href="<?= $e($buildUrl(['offset' => $offset + $limit, 'limit' => $limit, 'sort' => $sort, 'dir' => $dir])) ?>">&gt;</a></li>
            <li class="page-item"><a class="page-link" href="<?= $e($buildUrl(['offset' => ($totalPages - 1) * $limit, 'limit' => $limit, 'sort' => $sort, 'dir' => $dir])) ?>">&gt;&gt;</a></li>
        <?php endif; ?>
    </ul>
</div>
