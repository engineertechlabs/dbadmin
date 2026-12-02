<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var string $csrfToken */
/** @var array $ctx */
/** @var string $sql */
/** @var array|null $results */
/** @var float $totalDuration */
/** @var string|null $error */
/** @var array $history */
/** @var string $histQ */
/** @var string $histServer */
/** @var array $savedQueries */
/** @var string $savedQ */
/** @var string $driverName */

use App\Services\SqlResultFormatter;

$contextLabel = $ctx['database'] !== ''
    ? $ctx['database'] . ($driverName === 'pgsql' && $ctx['schema'] !== '' ? '.' . $ctx['schema'] : '')
    : ($ctx['serverConfig']['name'] ?? $ctx['serverId']);
?>
<fieldset class="pma-fieldset mb-3">
    <legend>
        <img src="<?= $e($baseUrl) ?>/assets/img/b_sql.png" alt="" class="icon">
        Run SQL query/queries on <strong><?= $e($contextLabel) ?></strong>
        <span class="text-muted">(<?= $e($driverName === 'pgsql' ? 'PostgreSQL' : 'MariaDB/MySQL') ?>)</span>
    </legend>

    <div class="px-2 pt-2 d-flex flex-wrap gap-2 align-items-center justify-content-between">
        <div class="d-flex gap-1 align-items-center flex-wrap">
            <input type="text" id="uda_sql_find" class="form-control form-control-sm" style="width:140px;" placeholder="Find...">
            <input type="text" id="uda_sql_replace" class="form-control form-control-sm" style="width:140px;" placeholder="Replace...">
            <button type="button" id="btn_sql_replace_one" class="btn btn-sm btn-secondary py-0">Replace</button>
            <button type="button" id="btn_sql_replace_all" class="btn btn-sm btn-secondary py-0">Replace All</button>
        </div>
        <div class="d-flex gap-1 align-items-center">
            <label class="small mb-0">Height:</label>
            <select id="uda_sql_height" class="form-select form-select-sm" style="width:auto;">
                <option value="220">220px</option>
                <option value="340">340px</option>
                <option value="480">480px</option>
            </select>
        </div>
    </div>

    <form id="sql_query_form" method="post" action="<?= $e($baseUrl) ?>/sql" class="p-2">
        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
        <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
        <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
        <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
        <input type="hidden" name="table" value="<?= $e($ctx['table']) ?>">

        <textarea id="sql_editor_textarea" name="sql"
                  data-driver="<?= $e($driverName) ?>"
                  data-server="<?= $e($ctx['serverId']) ?>"
                  data-db="<?= $e($ctx['database']) ?>"
                  data-schema="<?= $e($ctx['schema']) ?>"><?= $e($sql) ?></textarea>

        <div class="d-flex justify-content-between align-items-center mt-2 flex-wrap gap-2">
            <div class="d-flex gap-1 flex-wrap">
                <?php if ($ctx['table'] !== ''): ?>
                    <?php
                    $qTbl = $driverName === 'pgsql'
                        ? '"' . ($ctx['schema'] ?: 'public') . '"."' . $ctx['table'] . '"'
                        : '`' . $ctx['table'] . '`';
                    ?>
                    <button type="button" class="btn btn-sm btn-secondary uda-sql-snippet"
                            data-sql="SELECT * FROM <?= $e($qTbl) ?> LIMIT 25;">SELECT *</button>
                    <button type="button" class="btn btn-sm btn-secondary uda-sql-snippet"
                            data-sql="SELECT COUNT(*) AS total FROM <?= $e($qTbl) ?>;">COUNT(*)</button>
                <?php endif; ?>
                <button type="button" id="btn_sql_format" class="btn btn-sm btn-secondary">Format</button>
                <button type="button" id="btn_sql_copy" class="btn btn-sm btn-secondary">Copy SQL</button>
                <button type="button" class="btn btn-sm btn-secondary uda-sql-snippet" data-sql="">Clear</button>
                <span class="text-muted small align-self-center ms-1">Ctrl+Space: Autocomplete | Ctrl+Enter: Run</span>
            </div>
            <div class="d-flex gap-1 flex-wrap">
                <button type="submit" name="sql_action" value="explain" class="btn btn-sm btn-secondary">Explain</button>
                <?php if ($driverName === 'mariadb'): ?>
                    <button type="submit" name="sql_action" value="explain_json" class="btn btn-sm btn-secondary">Explain JSON</button>
                <?php endif; ?>
                <button type="submit" name="sql_action" value="explain_analyze" class="btn btn-sm btn-warning"
                        onclick="return confirm('Warning: EXPLAIN ANALYZE actually executes the query! Proceed?');">Explain Analyze</button>
                <button type="submit" name="sql_action" value="execute" class="btn btn-sm btn-primary">Go</button>
            </div>
        </div>
    </form>

    <!-- Save Query Form -->
    <form id="uda_save_query_form" method="post" action="<?= $e($baseUrl) ?>/sql/saved/save" class="px-2 pb-2 d-flex flex-wrap gap-2 align-items-center border-top pt-2">
        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
        <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
        <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
        <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
        <input type="hidden" name="table" value="<?= $e($ctx['table']) ?>">
        <input type="hidden" name="sql" id="uda_save_sql_input" value="">
        <span class="small fw-bold">Save query:</span>
        <input type="text" name="title" class="form-control form-control-sm" style="width:180px;" placeholder="Query title" required>
        <input type="text" name="group" class="form-control form-control-sm" style="width:130px;" value="General" placeholder="Group / Folder">
        <button type="submit" class="btn btn-sm btn-secondary">Save</button>
    </form>
</fieldset>

<?php if ($error !== null): ?>
    <div class="alert alert-danger">
        <img src="<?= $e($baseUrl) ?>/assets/img/s_error.png" alt="" class="icon">
        <strong>SQL Error:</strong>
        <pre class="mb-0 mt-1 small"><?= $e($error) ?></pre>
    </div>
<?php endif; ?>

<?php if ($results !== null): ?>
    <?php foreach ($results as $entry): ?>
        <?php $res = $entry['result']; $tblId = 'sql_res_' . $entry['index']; ?>
        <div class="result_query mb-3">
            <div class="alert alert-success py-1 px-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
                <span>
                    <img src="<?= $e($baseUrl) ?>/assets/img/s_success.png" alt="" class="icon">
                    <strong>Statement #<?= $e($entry['index']) ?></strong> —
                    <?= $e($res['row_count']) ?> row(s)
                    (Query took <?= $e($res['duration_ms']) ?> ms)
                    <?php if (!empty($res['truncated'])): ?>
                        <span class="text-danger fw-bold">[Display capped at <?= $e(count($res['rows'])) ?> rows]</span>
                    <?php endif; ?>
                </span>
                <?php if ($res['has_result_set']): ?>
                    <div class="d-flex gap-1 align-items-center">
                        <button type="button" class="btn btn-sm btn-secondary py-0 uda-copy-results" data-target="<?= $e($tblId) ?>">Copy TSV</button>
                        <form method="post" action="<?= $e($baseUrl) ?>/sql/export" class="d-inline">
                            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                            <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
                            <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
                            <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
                            <input type="hidden" name="format" value="csv">
                            <button type="submit" class="btn btn-sm btn-secondary py-0">CSV</button>
                        </form>
                        <form method="post" action="<?= $e($baseUrl) ?>/sql/export" class="d-inline">
                            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                            <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
                            <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
                            <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
                            <input type="hidden" name="format" value="json">
                            <button type="submit" class="btn btn-sm btn-secondary py-0">JSON</button>
                        </form>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($res['has_result_set']): ?>
                <div class="uda-table-scroll">
                    <table id="<?= $e($tblId) ?>" class="table table-striped table-hover table-sm w-100 data mb-0">
                        <thead>
                        <tr>
                            <?php foreach ($res['columns'] as $col): ?>
                                <th><?= $e($col) ?></th>
                            <?php endforeach; ?>
                        </tr>
                        </thead>
                        <tbody>
                        <?php if (empty($res['rows'])): ?>
                            <tr><td colspan="<?= max(1, count($res['columns'])) ?>" class="text-muted text-center">Empty result set.</td></tr>
                        <?php else: ?>
                            <?php foreach ($res['rows'] as $row): ?>
                                <tr>
                                    <?php foreach ($res['columns'] as $col): ?>
                                        <?php $cell = SqlResultFormatter::formatCell($row[$col] ?? null); ?>
                                        <td class="text-nowrap" style="max-width:360px;overflow:hidden;text-overflow:ellipsis;">
                                            <?php if ($cell['is_null'] || $cell['is_binary']): ?>
                                                <span class="uda-null"><?= $e($cell['display']) ?></span>
                                            <?php else: ?>
                                                <?= $e($cell['display']) ?>
                                            <?php endif; ?>
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
<?php endif; ?>

<div class="row g-3 mt-1">
    <div class="col-md-6">
        <fieldset class="pma-fieldset">
            <legend>Saved Queries</legend>
            <div class="p-2">
                <?php if (empty($savedQueries)): ?>
                    <p class="text-muted small mb-0">No saved queries yet.</p>
                <?php else: ?>
                    <table class="table table-striped table-sm w-100 mb-0">
                        <thead><tr><th>Group</th><th>Title</th><th>Action</th></tr></thead>
                        <tbody>
                        <?php foreach ($savedQueries as $sq): ?>
                            <tr>
                                <td><?= $e($sq['group'] ?? 'General') ?></td>
                                <th title="<?= $e($sq['sql']) ?>"><?= $e($sq['title']) ?></th>
                                <td class="text-nowrap">
                                    <a href="#" class="uda-history-load me-2" data-sql="<?= $e($sq['sql']) ?>">Load</a>
                                    <a href="#" class="uda-history-run me-2" data-sql="<?= $e($sq['sql']) ?>">Run</a>
                                    <form method="post" action="<?= $e($baseUrl) ?>/sql/saved/delete" class="d-inline" data-confirm="Delete saved query '<?= $e($sq['title']) ?>'?">
                                        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                                        <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
                                        <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
                                        <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
                                        <input type="hidden" name="table" value="<?= $e($ctx['table']) ?>">
                                        <input type="hidden" name="id" value="<?= $e($sq['id']) ?>">
                                        <button type="submit" class="btn btn-link btn-sm p-0 text-danger">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </fieldset>
    </div>

    <div class="col-md-6">
        <fieldset class="pma-fieldset">
            <legend>Query History (Session)</legend>
            <div class="p-2">
                <div class="d-flex justify-content-between align-items-center mb-2 gap-1 flex-wrap">
                    <form method="get" action="<?= $e($baseUrl) ?>/sql" class="d-flex gap-1">
                        <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
                        <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
                        <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
                        <input type="hidden" name="table" value="<?= $e($ctx['table']) ?>">
                        <input type="search" name="history_q" class="form-control form-control-sm" style="width:140px;" value="<?= $e($histQ ?? '') ?>" placeholder="Search history...">
                        <button type="submit" class="btn btn-sm btn-secondary py-0">Filter</button>
                    </form>
                    <?php if (!empty($history)): ?>
                        <form method="post" action="<?= $e($baseUrl) ?>/sql/history/clear" class="d-inline"
                              data-confirm="Clear all session SQL query history?">
                            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                            <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
                            <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
                            <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
                            <input type="hidden" name="table" value="<?= $e($ctx['table']) ?>">
                            <button type="submit" class="btn btn-sm btn-secondary py-0">Clear all</button>
                        </form>
                    <?php endif; ?>
                </div>

                <?php if (empty($history)): ?>
                    <p class="text-muted small mb-0">No query history entries.</p>
                <?php else: ?>
                    <table class="table table-striped table-sm w-100 mb-0">
                        <thead><tr><th>Status</th><th>Duration</th><th>SQL</th><th>Action</th></tr></thead>
                        <tbody>
                        <?php foreach (array_slice($history, 0, 15) as $h): ?>
                            <tr>
                                <td>
                                    <?php if (($h['status'] ?? '') === 'error'): ?>
                                        <span class="text-danger fw-bold" title="<?= $e($h['error'] ?? '') ?>">Err</span>
                                    <?php else: ?>
                                        <span class="text-success fw-bold">OK</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-nowrap"><?= $e($h['duration_ms'] ?? 0) ?> ms</td>
                                <td class="font-monospace" style="max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="<?= $e($h['sql'] ?? '') ?>">
                                    <?= $e(mb_strimwidth((string) ($h['sql'] ?? ''), 0, 80, '…')) ?>
                                </td>
                                <td class="text-nowrap">
                                    <a href="#" class="uda-history-load me-1" data-sql="<?= $e($h['sql'] ?? '') ?>">Edit</a>
                                    <a href="#" class="uda-history-run me-1" data-sql="<?= $e($h['sql'] ?? '') ?>">Run</a>
                                    <?php if (!empty($h['id'])): ?>
                                        <form method="post" action="<?= $e($baseUrl) ?>/sql/history/delete" class="d-inline">
                                            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                                            <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
                                            <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
                                            <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
                                            <input type="hidden" name="table" value="<?= $e($ctx['table']) ?>">
                                            <input type="hidden" name="id" value="<?= $e($h['id']) ?>">
                                            <button type="submit" class="btn btn-link btn-sm p-0 text-danger">×</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </fieldset>
    </div>
</div>
