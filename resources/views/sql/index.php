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
/** @var array $tableColumns */
/** @var array $tableNames */
/** @var int $historyTotal */
/** @var int $historyPage */
/** @var int $historyTotalPages */
/** @var int $savedTotal */
/** @var int $savedPage */
/** @var int $savedTotalPages */

use App\Services\SqlResultFormatter;

$tableColumns = $tableColumns ?? [];
$tableNames = $tableNames ?? [];
$historyTotal = $historyTotal ?? count($history ?? []);
$historyPage = $historyPage ?? 1;
$historyTotalPages = max(1, $historyTotalPages ?? 1);
$savedTotal = $savedTotal ?? count($savedQueries ?? []);
$savedPage = $savedPage ?? 1;
$savedTotalPages = max(1, $savedTotalPages ?? 1);
$contextLabel = $ctx['database'] !== ''
    ? $ctx['database'] . ($driverName === 'pgsql' && $ctx['schema'] !== '' ? '.' . $ctx['schema'] : '')
    : ($ctx['serverConfig']['name'] ?? $ctx['serverId']);
$engineLabel = $driverName === 'pgsql' ? 'PostgreSQL' : 'MariaDB / MySQL';
$hasQueryOutput = ($results !== null || $error !== null);

$buildSqlPageUrl = static function (array $overrides) use ($baseUrl, $ctx, $histQ, $savedQ, $historyPage, $savedPage): string {
    $params = array_filter([
        'server' => $ctx['serverId'],
        'db' => $ctx['database'],
        'schema' => $ctx['schema'],
        'table' => $ctx['table'],
        'history_q' => $histQ,
        'saved_q' => $savedQ,
        'history_page' => $historyPage > 1 ? $historyPage : null,
        'saved_page' => $savedPage > 1 ? $savedPage : null,
    ], static fn ($v) => $v !== '' && $v !== null);
    foreach ($overrides as $k => $v) {
        if ($v === null || $v === '') {
            unset($params[$k]);
        } else {
            $params[$k] = $v;
        }
    }
    return $baseUrl . '/sql?' . http_build_query($params);
};

$renderPager = static function (int $currentPage, int $totalPages, int $totalRows, string $pageParam) use ($e, $buildSqlPageUrl): void {
    ?>
    <div class="uda-sql-panel-footer">
        <span class="small text-muted">
            Page <?= $e($currentPage) ?> of <?= $e($totalPages) ?> (<?= $e($totalRows) ?> total)
        </span>
        <nav aria-label="Pagination">
            <ul class="pagination pagination-sm mb-0">
                <li class="page-item<?= $currentPage <= 1 ? ' disabled' : '' ?>">
                    <?php if ($currentPage <= 1): ?>
                        <span class="page-link">&lsaquo;</span>
                    <?php else: ?>
                        <a class="page-link" href="<?= $e($buildSqlPageUrl([$pageParam => $currentPage - 1])) ?>">&lsaquo;</a>
                    <?php endif; ?>
                </li>
                <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                    <li class="page-item<?= $p === $currentPage ? ' active' : '' ?>">
                        <?php if ($p === $currentPage): ?>
                            <span class="page-link"><?= $e($p) ?></span>
                        <?php else: ?>
                            <a class="page-link" href="<?= $e($buildSqlPageUrl([$pageParam => $p])) ?>"><?= $e($p) ?></a>
                        <?php endif; ?>
                    </li>
                <?php endfor; ?>
                <li class="page-item<?= $currentPage >= $totalPages ? ' disabled' : '' ?>">
                    <?php if ($currentPage >= $totalPages): ?>
                        <span class="page-link">&rsaquo;</span>
                    <?php else: ?>
                        <a class="page-link" href="<?= $e($buildSqlPageUrl([$pageParam => $currentPage + 1])) ?>">&rsaquo;</a>
                    <?php endif; ?>
                </li>
            </ul>
        </nav>
    </div>
    <?php
};
?>

<div id="uda_sql_workspace_card" class="uda-sql-card" data-has-output="<?= $hasQueryOutput ? '1' : '0' ?>">
    <div class="uda-sql-header">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <img src="<?= $e($baseUrl) ?>/assets/img/b_sql.png" alt="" class="icon">
            <span class="fw-bold">SQL Workspace</span>
            <span class="uda-engine-badge uda-engine-<?= $e($driverName) ?>"><?= $e($engineLabel) ?></span>
            <span class="text-muted small">Target: <strong><?= $e($contextLabel) ?></strong></span>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <span class="text-muted small">Ctrl+Space: Autocomplete &bull; Ctrl+Enter: Run</span>
            <label class="small mb-0" for="uda_sql_height">Height:</label>
            <select id="uda_sql_height" class="form-select form-select-sm" style="width:auto;">
                <option value="220">220px</option>
                <option value="300">300px</option>
                <option value="380" selected>380px</option>
                <option value="460">460px</option>
                <option value="600">600px</option>
                <option value="custom">Custom...</option>
            </select>
            <input type="number" id="uda_sql_height_custom" class="form-control form-control-sm"
                   min="120" max="1200" step="10" value="380" placeholder="px"
                   aria-label="Custom SQL editor height in pixels"
                   style="width:78px;display:none;">
        </div>
    </div>

    <form id="sql_query_form" method="post" action="<?= $e($baseUrl) ?>/sql">
        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
        <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
        <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
        <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
        <input type="hidden" name="table" value="<?= $e($ctx['table']) ?>">

        <!-- Find & Replace Bar -->
        <div class="uda-sql-findbar">
            <div class="d-flex gap-2 align-items-center flex-wrap">
                <input type="text" id="uda_sql_find" class="form-control form-control-sm" style="width:160px;" placeholder="Find...">
                <input type="text" id="uda_sql_replace" class="form-control form-control-sm" style="width:160px;" placeholder="Replace...">
                <button type="button" id="btn_sql_replace_one" class="btn btn-sm btn-secondary">Replace</button>
                <button type="button" id="btn_sql_replace_all" class="btn btn-sm btn-secondary">Replace All</button>
            </div>
            <span class="text-muted small">Click any column on the right to insert at cursor</span>
        </div>

        <!-- Editor + phpMyAdmin-style Right Columns Panel -->
        <div class="uda-sql-editor-layout">
            <div class="uda-sql-editor-pane">
                <textarea id="sql_editor_textarea" name="sql"
                          data-driver="<?= $e($driverName) ?>"
                          data-server="<?= $e($ctx['serverId']) ?>"
                          data-db="<?= $e($ctx['database']) ?>"
                          data-schema="<?= $e($ctx['schema']) ?>"
                          data-table="<?= $e($ctx['table']) ?>"><?= $e($sql) ?></textarea>
            </div>

            <div class="uda-sql-columns-panel">
                <div class="uda-sql-columns-head">
                    <span>Columns</span>
                    <?php if (!empty($tableNames)): ?>
                        <select id="uda_sql_col_table" class="form-select form-select-sm py-0" style="width:140px;font-size:11px;" aria-label="Select table for columns">
                            <option value="">-- Table --</option>
                            <?php foreach ($tableNames as $tName): ?>
                                <option value="<?= $e($tName) ?>" <?= $tName === $ctx['table'] ? 'selected' : '' ?>><?= $e($tName) ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                </div>
                <div id="uda_sql_columns_list" class="uda-sql-columns-list">
                    <?php if (!empty($tableColumns)): ?>
                        <?php foreach ($tableColumns as $col): ?>
                            <button type="button" class="uda-sql-col-item"
                                    data-col="<?= $e($col['name']) ?>"
                                    title="Click to insert <?= $e($col['name']) ?> (<?= $e($col['full_type'] ?? $col['data_type'] ?? '') ?>)">
                                <span class="uda-sql-col-name">
                                    <?= !empty($col['is_primary']) ? '🔑 ' : '« ' ?><?= $e($col['name']) ?>
                                </span>
                                <span class="uda-sql-col-type"><?= $e($col['data_type'] ?? '') ?></span>
                            </button>
                        <?php endforeach; ?>
                    <?php elseif ($ctx['database'] === ''): ?>
                        <div class="p-2 text-muted small">Select a database to view tables and columns.</div>
                    <?php elseif (empty($tableNames)): ?>
                        <div class="p-2 text-muted small">No tables found in this database.</div>
                    <?php else: ?>
                        <div class="p-2 text-muted small">Choose a table above to list its columns.</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- phpMyAdmin-style SQL Query Template Buttons -->
        <div class="uda-sql-templatebar">
            <div class="d-flex gap-2 align-items-center flex-wrap">
                <span class="small fw-bold text-muted me-1">Templates:</span>
                <button type="button" class="btn btn-sm btn-secondary uda-sql-template-btn" data-template="select_star">SELECT *</button>
                <button type="button" class="btn btn-sm btn-secondary uda-sql-template-btn" data-template="select">SELECT</button>
                <button type="button" class="btn btn-sm btn-secondary uda-sql-template-btn" data-template="insert">INSERT</button>
                <button type="button" class="btn btn-sm btn-secondary uda-sql-template-btn" data-template="update">UPDATE</button>
                <button type="button" class="btn btn-sm btn-secondary uda-sql-template-btn" data-template="delete">DELETE</button>
                <button type="button" class="btn btn-sm btn-outline-secondary uda-sql-template-btn" data-template="count">COUNT(*)</button>
            </div>
            <span class="small text-muted" id="uda_sql_active_tbl_label">
                <?= $ctx['table'] !== '' ? 'Table: ' . $e($ctx['table']) : 'Generic / selected table' ?>
            </span>
        </div>
    </form>

    <!-- Save Query Bar + Query Output Mode Toggle -->
    <form id="uda_save_query_form" method="post" action="<?= $e($baseUrl) ?>/sql/saved/save" class="uda-sql-footerbar">
        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
        <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
        <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
        <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
        <input type="hidden" name="table" value="<?= $e($ctx['table']) ?>">
        <input type="hidden" name="sql" id="uda_save_sql_input" value="">
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <span class="small fw-bold">Save query:</span>
            <input type="text" name="title" class="form-control form-control-sm" style="width:190px;" placeholder="Query title" required>
            <input type="text" name="group" class="form-control form-control-sm" style="width:130px;" value="General" placeholder="Group / Folder">
            <button type="submit" class="btn btn-sm btn-secondary">Save</button>
        </div>
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <span class="small fw-bold text-muted">Query Output:</span>
            <div class="uda-output-toggle" role="group" aria-label="Query Output mode">
                <button type="button" class="uda-output-opt active" data-output-mode="full">Full page</button>
                <button type="button" class="uda-output-opt" data-output-mode="half">Half page</button>
            </div>
        </div>
    </form>

    <!-- Bottom Action Bar (Go placed last on the left side) -->
    <div class="uda-sql-toolbar uda-sql-toolbar-bottom">
        <div class="d-flex gap-2 align-items-center flex-wrap">
            <button type="button" id="btn_sql_autocorrect" class="btn btn-sm uda-btn-autocorrect uda-sql-autocorrect"
                    data-csrf="<?= $e($csrfToken) ?>"
                    title="Auto-correct dialect syntax, typos, quoting, and column/table names for <?= $e($engineLabel) ?>">
                ✦ Auto Correct
            </button>
            <button type="button" id="btn_sql_format" class="btn btn-sm btn-secondary uda-sql-format">Format</button>
            <button type="submit" form="sql_query_form" name="sql_action" value="explain" class="btn btn-sm btn-secondary">Explain</button>
            <?php if ($driverName === 'mariadb'): ?>
                <button type="submit" form="sql_query_form" name="sql_action" value="explain_json" class="btn btn-sm btn-secondary">Explain JSON</button>
            <?php endif; ?>
            <button type="submit" form="sql_query_form" name="sql_action" value="explain_analyze" class="btn btn-sm btn-warning"
                    onclick="return confirm('Warning: EXPLAIN ANALYZE actually executes the query! Proceed?');">Explain Analyze</button>
            <button type="submit" form="sql_query_form" name="sql_action" value="execute" class="btn btn-sm uda-btn-go" title="Run SQL query (Ctrl+Enter)">
                ▶ Go (Run)
            </button>
        </div>

        <div class="d-flex gap-2 align-items-center flex-wrap">
            <button type="button" id="btn_sql_copy" class="btn btn-sm btn-outline-secondary uda-sql-copy">Copy SQL</button>
            <button type="button" class="btn btn-sm btn-outline-secondary uda-sql-snippet" data-sql="">Clear</button>
        </div>
    </div>
</div>

<!-- Dynamic SQL Assistant Feedback Banner (for Auto Correct & Fix the Query) -->
<div id="uda_sql_assistant_banner" class="uda-sql-feedback uda-sql-feedback-info" style="display:none;" role="status" aria-live="polite">
    <div class="uda-sql-feedback-head">
        <span id="uda_sql_assistant_title">SQL Assistant</span>
        <div class="d-flex gap-2 align-items-center">
            <button type="button" id="btn_sql_undo_assist" class="btn btn-sm btn-outline-secondary py-0" style="display:none;">Undo</button>
            <button type="button" id="btn_sql_dismiss_assist" class="btn btn-sm btn-outline-secondary py-0" aria-label="Dismiss">Dismiss</button>
        </div>
    </div>
    <div class="uda-sql-feedback-body" id="uda_sql_assistant_body"></div>
</div>

<!-- Accessible Query Error Card with Fix the Query -->
<?php if ($error !== null): ?>
    <div id="uda_sql_error_card" class="uda-sql-feedback uda-sql-feedback-error" role="alert">
        <div class="uda-sql-feedback-head">
            <div class="d-flex align-items-center gap-2">
                <img src="<?= $e($baseUrl) ?>/assets/img/s_error.png" alt="" class="icon">
                <span>SQL Error (<?= $e($engineLabel) ?>)</span>
            </div>
            <div class="d-flex gap-2 align-items-center flex-wrap">
                <button type="button" class="btn btn-sm btn-outline-secondary uda-btn-show-querybox" style="display:none;">Show query box</button>
                <button type="button" id="btn_sql_fix_error" class="btn btn-sm btn-danger fw-bold"
                        data-csrf="<?= $e($csrfToken) ?>"
                        data-error="<?= $e($error) ?>"
                        title="Automatically repair this query using the error message and <?= $e($engineLabel) ?> schema">
                    Fix the Query
                </button>
                <button type="button" id="btn_sql_copy_error" class="btn btn-sm btn-outline-danger">Copy Error</button>
                <button type="button" class="uda-sql-close-btn" data-dismiss-target="#uda_sql_error_card" title="Close error" aria-label="Close error">&times;</button>
            </div>
        </div>
        <div class="uda-sql-feedback-body">
            <pre id="uda_sql_error_text" class="mb-0 small font-monospace" style="white-space:pre-wrap;"><?= $e($error) ?></pre>
        </div>
    </div>
<?php endif; ?>

<!-- Accessible Query Success Summary & Results -->
<?php if ($results !== null): ?>
    <div id="uda_sql_results_section">
    <div class="uda-sql-feedback uda-sql-feedback-success" role="status">
        <div class="uda-sql-feedback-head">
            <div class="d-flex align-items-center gap-2">
                <img src="<?= $e($baseUrl) ?>/assets/img/s_success.png" alt="" class="icon">
                <span>
                    Query executed successfully — <?= $e(count($results)) ?> statement(s) in <?= $e($totalDuration) ?> ms
                </span>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <button type="button" class="btn btn-sm btn-outline-secondary uda-btn-show-querybox" style="display:none;">Show query box</button>
                <span class="small fw-normal">Target: <?= $e($contextLabel) ?></span>
                <button type="button" class="uda-sql-close-btn" data-dismiss-target="#uda_sql_results_section" title="Close query results" aria-label="Close query results">&times;</button>
            </div>
        </div>
    </div>

    <?php foreach ($results as $entry): ?>
        <?php $res = $entry['result']; $tblId = 'sql_res_' . $entry['index']; $cardId = 'uda_sql_result_' . $entry['index']; ?>
        <div id="<?= $e($cardId) ?>" class="result_query mb-3">
            <div class="alert alert-success py-1 px-2 d-flex justify-content-between align-items-center flex-wrap gap-2 mb-1">
                <span>
                    <img src="<?= $e($baseUrl) ?>/assets/img/s_success.png" alt="" class="icon">
                    <strong>Statement #<?= $e($entry['index']) ?></strong> —
                    <?= $e($res['row_count']) ?> row(s)
                    (Query took <?= $e($res['duration_ms']) ?> ms)
                    <?php if (!empty($res['truncated'])): ?>
                        <span class="text-danger fw-bold">[Display capped at <?= $e(count($res['rows'])) ?> rows]</span>
                    <?php endif; ?>
                </span>
                <div class="d-flex gap-2 align-items-center">
                    <?php if ($res['has_result_set']): ?>
                        <button type="button" class="btn btn-sm btn-secondary uda-copy-results" data-target="<?= $e($tblId) ?>">Copy TSV</button>
                        <form method="post" action="<?= $e($baseUrl) ?>/sql/export" class="d-inline">
                            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                            <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
                            <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
                            <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
                            <input type="hidden" name="format" value="csv">
                            <button type="submit" class="btn btn-sm btn-secondary">CSV</button>
                        </form>
                        <form method="post" action="<?= $e($baseUrl) ?>/sql/export" class="d-inline">
                            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                            <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
                            <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
                            <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
                            <input type="hidden" name="format" value="json">
                            <button type="submit" class="btn btn-sm btn-secondary">JSON</button>
                        </form>
                    <?php endif; ?>
                    <button type="button" class="uda-sql-close-btn" data-dismiss-target="#<?= $e($cardId) ?>" title="Close statement result" aria-label="Close statement result">&times;</button>
                </div>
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
    </div>
<?php endif; ?>

<div class="row g-3 mt-1 align-items-stretch">
    <div class="col-md-6 d-flex">
        <fieldset class="pma-fieldset uda-sql-panel w-100">
            <legend>Saved Queries</legend>
            <div class="uda-sql-panel-inner">
                <div class="d-flex justify-content-between align-items-center mb-2 gap-1 flex-wrap">
                    <form method="get" action="<?= $e($baseUrl) ?>/sql" class="d-flex gap-1">
                        <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
                        <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
                        <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
                        <input type="hidden" name="table" value="<?= $e($ctx['table']) ?>">
                        <?php if ($histQ !== ''): ?><input type="hidden" name="history_q" value="<?= $e($histQ) ?>"><?php endif; ?>
                        <?php if ($historyPage > 1): ?><input type="hidden" name="history_page" value="<?= $e($historyPage) ?>"><?php endif; ?>
                        <input type="search" name="saved_q" class="form-control form-control-sm" style="width:150px;" value="<?= $e($savedQ ?? '') ?>" placeholder="Search saved...">
                        <button type="submit" class="btn btn-sm btn-secondary">Filter</button>
                    </form>
                    <span class="small text-muted">5 per page</span>
                </div>

                <div class="uda-sql-panel-tablewrap">
                    <?php if (empty($savedQueries)): ?>
                        <p class="text-muted small mb-0 py-2">No saved queries yet.</p>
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

                <?php $renderPager($savedPage, $savedTotalPages, $savedTotal, 'saved_page'); ?>
            </div>
        </fieldset>
    </div>

    <div class="col-md-6 d-flex">
        <fieldset class="pma-fieldset uda-sql-panel w-100">
            <legend>Query History (Session)</legend>
            <div class="uda-sql-panel-inner">
                <div class="d-flex justify-content-between align-items-center mb-2 gap-1 flex-wrap">
                    <form method="get" action="<?= $e($baseUrl) ?>/sql" class="d-flex gap-1">
                        <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
                        <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
                        <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
                        <input type="hidden" name="table" value="<?= $e($ctx['table']) ?>">
                        <?php if ($savedQ !== ''): ?><input type="hidden" name="saved_q" value="<?= $e($savedQ) ?>"><?php endif; ?>
                        <?php if ($savedPage > 1): ?><input type="hidden" name="saved_page" value="<?= $e($savedPage) ?>"><?php endif; ?>
                        <input type="search" name="history_q" class="form-control form-control-sm" style="width:150px;" value="<?= $e($histQ ?? '') ?>" placeholder="Search history...">
                        <button type="submit" class="btn btn-sm btn-secondary">Filter</button>
                    </form>
                    <?php if ($historyTotal > 0): ?>
                        <form method="post" action="<?= $e($baseUrl) ?>/sql/history/clear" class="d-inline"
                              data-confirm="Clear all session SQL query history?">
                            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                            <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
                            <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
                            <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
                            <input type="hidden" name="table" value="<?= $e($ctx['table']) ?>">
                            <button type="submit" class="btn btn-sm btn-secondary">Clear all</button>
                        </form>
                    <?php endif; ?>
                </div>

                <div class="uda-sql-panel-tablewrap">
                    <?php if (empty($history)): ?>
                        <p class="text-muted small mb-0 py-2">No query history entries.</p>
                    <?php else: ?>
                        <table class="table table-striped table-sm w-100 mb-0">
                            <thead><tr><th>Status</th><th>Duration</th><th>SQL</th><th>Action</th></tr></thead>
                            <tbody>
                            <?php foreach ($history as $h): ?>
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

                <?php $renderPager($historyPage, $historyTotalPages, $historyTotal, 'history_page'); ?>
            </div>
        </fieldset>
    </div>
</div>

<script>
(function () {
    var mode = 'full';
    try {
        var saved = window.localStorage.getItem('uda_sql_output_mode');
        if (saved === 'half' || saved === 'full') {
            mode = saved;
        }
    } catch (e) {}

    var opts = document.querySelectorAll('.uda-output-opt');
    for (var i = 0; i < opts.length; i++) {
        if (opts[i].getAttribute('data-output-mode') === mode) {
            opts[i].classList.add('active');
        } else {
            opts[i].classList.remove('active');
        }
    }

    var card = document.getElementById('uda_sql_workspace_card');
    if (card && card.getAttribute('data-has-output') === '1' && mode === 'full') {
        card.style.display = 'none';
        var showBtns = document.querySelectorAll('.uda-btn-show-querybox');
        for (var j = 0; j < showBtns.length; j++) {
            showBtns[j].style.display = 'inline-block';
            showBtns[j].textContent = 'Show query box';
        }
    }

    try {
        var hMode = window.localStorage.getItem('uda_sql_editor_height_mode');
        var hPx = parseInt(window.localStorage.getItem('uda_sql_editor_height_px') || '', 10);
        var hSel = document.getElementById('uda_sql_height');
        var hCustom = document.getElementById('uda_sql_height_custom');
        var colList = document.getElementById('uda_sql_columns_list');
        if (hSel && hMode) {
            var validModes = ['220', '300', '380', '460', '600', 'custom'];
            if (validModes.indexOf(hMode) !== -1) {
                hSel.value = hMode;
                if (hMode === 'custom' && hCustom) {
                    var clamped = (!isNaN(hPx) && hPx >= 120) ? Math.max(120, Math.min(1200, hPx)) : 380;
                    hCustom.value = String(clamped);
                    hCustom.style.display = 'inline-block';
                    if (colList) colList.style.maxHeight = clamped + 'px';
                } else {
                    var presetPx = parseInt(hMode, 10) || 380;
                    if (hCustom) hCustom.style.display = 'none';
                    if (colList) colList.style.maxHeight = presetPx + 'px';
                }
            }
        }
    } catch (e) {}
})();
</script>
