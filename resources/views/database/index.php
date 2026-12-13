<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var string $csrfToken */
/** @var array $ctx */
/** @var array $dbInfo */
/** @var array $schemas */
/** @var array $tables */
/** @var array $views */
/** @var array $matviews */
/** @var array $sequences */
/** @var array $functions */
/** @var bool $supportsSchemas */
/** @var string $driverName */

$srvId = $ctx['serverId'];
$db = $ctx['database'];
$schema = $ctx['schema'];
$qBase = ['server' => $srvId, 'db' => $db];
if ($schema !== '') {
    $qBase['schema'] = $schema;
}
$dbSizeBytes = (int) ($dbInfo['size_bytes'] ?? 0);
$dbSizeStr = $dbSizeBytes >= 1048576
    ? number_format($dbSizeBytes / 1048576, 2) . ' MiB'
    : number_format($dbSizeBytes / 1024, 1) . ' KiB';
?>
<div class="alert alert-primary py-1 px-2 mb-2 d-flex flex-wrap gap-3 align-items-center">
    <span><strong><?= $e($db) ?></strong> (<?= $e($driverName === 'pgsql' ? 'PostgreSQL' : 'MariaDB/MySQL') ?>)</span>
    <?php if (!empty($dbInfo['encoding'])): ?>
        <span>Charset: <strong><?= $e($dbInfo['encoding']) ?></strong><?= !empty($dbInfo['collation']) ? ' / ' . $e($dbInfo['collation']) : '' ?></span>
    <?php endif; ?>
    <span>Tables: <strong><?= count($tables) ?></strong></span>
    <span>Views: <strong><?= count($views) ?></strong></span>
    <?php if ($supportsSchemas): ?>
        <span>MatViews: <strong><?= count($matviews ?? []) ?></strong></span>
        <span>Sequences: <strong><?= count($sequences ?? []) ?></strong></span>
    <?php endif; ?>
    <span>Routines: <strong><?= count($functions ?? []) ?></strong></span>
    <span>Size: <strong><?= $e($dbSizeStr) ?></strong></span>
</div>
<?php if ($supportsSchemas): ?>
<fieldset class="pma-fieldset mb-3">
    <legend>PostgreSQL Schemas</legend>
    <div class="p-2 d-flex flex-wrap gap-3 align-items-center">
        <form method="get" action="<?= $e($baseUrl) ?>/database" class="d-flex gap-2 align-items-center">
            <input type="hidden" name="server" value="<?= $e($srvId) ?>">
            <input type="hidden" name="db" value="<?= $e($db) ?>">
            <label class="mb-0">Active schema:</label>
            <select name="schema" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                <?php foreach ($schemas as $sch): ?>
                    <option value="<?= $e($sch['name']) ?>" <?= $sch['name'] === $schema ? 'selected' : '' ?>>
                        <?= $e($sch['name']) ?> (<?= $e($sch['owner']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
        <form method="post" action="<?= $e($baseUrl) ?>/schema/create" class="d-flex gap-2 align-items-center">
            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="server" value="<?= $e($srvId) ?>">
            <input type="hidden" name="db" value="<?= $e($db) ?>">
            <input type="text" name="schema_name" class="form-control form-control-sm" style="width:160px;" placeholder="New schema" required>
            <input type="submit" value="Create schema" class="btn btn-primary btn-sm">
        </form>
        <?php if ($schema !== '' && $schema !== 'public'): ?>
            <form method="post" action="<?= $e($baseUrl) ?>/schema/rename" class="d-flex gap-2 align-items-center">
                <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                <input type="hidden" name="server" value="<?= $e($srvId) ?>">
                <input type="hidden" name="db" value="<?= $e($db) ?>">
                <input type="hidden" name="old_schema" value="<?= $e($schema) ?>">
                <input type="text" name="new_schema" class="form-control form-control-sm" style="width:150px;" placeholder="Rename to..." required>
                <input type="submit" value="Rename" class="btn btn-secondary btn-sm">
            </form>
            <form method="post" action="<?= $e($baseUrl) ?>/schema/drop" class="d-inline"
                  data-confirm="Drop schema '<?= $e($schema) ?>'?">
                <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                <input type="hidden" name="server" value="<?= $e($srvId) ?>">
                <input type="hidden" name="db" value="<?= $e($db) ?>">
                <input type="hidden" name="schema_name" value="<?= $e($schema) ?>">
                <button type="submit" class="btn btn-link btn-sm p-0 text-danger">
                    <img src="<?= $e($baseUrl) ?>/assets/img/b_drop.png" alt="" class="icon"> Drop '<?= $e($schema) ?>'
                </button>
            </form>
        <?php endif; ?>
    </div>
</fieldset>
<?php endif; ?>

<div id="tableslistcontainer" class="table-responsive">
    <table class="table table-striped table-hover table-sm w-100 data">
        <thead>
        <tr>
            <th>Table</th>
            <th colspan="6">Action</th>
            <th class="text-end">Rows</th>
            <th><?= $driverName === 'pgsql' ? 'Owner' : 'Type / Collation' ?></th>
            <th class="text-end">Size</th>
        </tr>
        </thead>
        <tbody>
        <?php if (empty($tables)): ?>
            <tr><td colspan="10" class="text-muted text-center">No tables found in database.</td></tr>
        <?php else: ?>
            <?php foreach ($tables as $tbl): ?>
                <?php
                $tName = (string) $tbl['name'];
                $tParams = array_merge($qBase, ['table' => $tName]);
                $tQ = '?' . http_build_query($tParams);
                $sizeBytes = (int) ($tbl['size_bytes'] ?? 0);
                $sizeStr = $sizeBytes >= 1048576
                    ? number_format($sizeBytes / 1048576, 1) . ' MiB'
                    : number_format($sizeBytes / 1024, 1) . ' KiB';
                ?>
                <tr>
                    <th><a href="<?= $e($baseUrl . '/table/browse' . $tQ) ?>"><?= $e($tName) ?></a></th>
                    <td><a href="<?= $e($baseUrl . '/table/browse' . $tQ) ?>"><img src="<?= $e($baseUrl) ?>/assets/img/b_browse.png" alt="" class="icon"> Browse</a></td>
                    <td><a href="<?= $e($baseUrl . '/table/structure' . $tQ) ?>"><img src="<?= $e($baseUrl) ?>/assets/img/b_props.png" alt="" class="icon"> Structure</a></td>
                    <td><a href="<?= $e($baseUrl . '/table/search' . $tQ) ?>"><img src="<?= $e($baseUrl) ?>/assets/img/b_search.png" alt="" class="icon"> Search</a></td>
                    <td><a href="<?= $e($baseUrl . '/table/insert' . $tQ) ?>"><img src="<?= $e($baseUrl) ?>/assets/img/b_insrow.png" alt="" class="icon"> Insert</a></td>
                    <td>
                        <form method="post" action="<?= $e($baseUrl) ?>/table/operations" class="d-inline"
                              data-confirm="Truncate table '<?= $e($tName) ?>'?">
                            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                            <input type="hidden" name="server" value="<?= $e($srvId) ?>">
                            <input type="hidden" name="db" value="<?= $e($db) ?>">
                            <input type="hidden" name="schema" value="<?= $e($schema) ?>">
                            <input type="hidden" name="table" value="<?= $e($tName) ?>">
                            <input type="hidden" name="operation" value="truncate">
                            <button type="submit" class="btn btn-link btn-sm p-0">
                                <img src="<?= $e($baseUrl) ?>/assets/img/b_empty.png" alt="" class="icon"> Empty
                            </button>
                        </form>
                    </td>
                    <td>
                        <form method="post" action="<?= $e($baseUrl) ?>/table/operations" class="d-inline"
                              data-confirm="DROP table '<?= $e($tName) ?>'?">
                            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                            <input type="hidden" name="server" value="<?= $e($srvId) ?>">
                            <input type="hidden" name="db" value="<?= $e($db) ?>">
                            <input type="hidden" name="schema" value="<?= $e($schema) ?>">
                            <input type="hidden" name="table" value="<?= $e($tName) ?>">
                            <input type="hidden" name="operation" value="drop">
                            <button type="submit" class="btn btn-link btn-sm p-0 text-danger">
                                <img src="<?= $e($baseUrl) ?>/assets/img/b_drop.png" alt="" class="icon"> Drop
                            </button>
                        </form>
                    </td>
                    <td class="text-end"><?= $e(number_format((int) ($tbl['row_count'] ?? 0))) ?></td>
                    <td><?= $e($driverName === 'pgsql' ? ($tbl['owner'] ?? '') : (($tbl['engine'] ?? '') . ' ' . ($tbl['collation'] ?? ''))) ?></td>
                    <td class="text-end"><?= $e($sizeStr) ?></td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<?php if (!empty($views)): ?>
<h3 class="h6 mt-3">Views (<?= count($views) ?>)</h3>
<ul class="list-unstyled ms-2">
    <?php foreach ($views as $vw): ?>
        <li>
            <img src="<?= $e($baseUrl) ?>/assets/img/s_views.png" alt="" class="icon">
            <a href="<?= $e($baseUrl . '/table/browse?' . http_build_query(array_merge($qBase, ['table' => $vw['name']]))) ?>"><?= $e($vw['name']) ?></a>
        </li>
    <?php endforeach; ?>
</ul>
<?php endif; ?>

<?php if (!empty($matviews)): ?>
<h3 class="h6 mt-3">Materialized Views (<?= count($matviews) ?>)</h3>
<ul class="list-unstyled ms-2">
    <?php foreach ($matviews as $mv): ?>
        <li>
            <img src="<?= $e($baseUrl) ?>/assets/img/b_views.png" alt="" class="icon">
            <a href="<?= $e($baseUrl . '/table/browse?' . http_build_query(array_merge($qBase, ['table' => $mv['name']]))) ?>"><?= $e($mv['name']) ?></a>
        </li>
    <?php endforeach; ?>
</ul>
<?php endif; ?>

<?php if (!empty($functions)): ?>
<h3 class="h6 mt-3">Functions / Routines (<?= count($functions) ?>)</h3>
<ul class="list-unstyled ms-2">
    <?php foreach (array_slice($functions, 0, 50) as $fn): ?>
        <li>
            <img src="<?= $e($baseUrl) ?>/assets/img/b_routines.png" alt="" class="icon">
            <?= $e($fn['name']) ?>(<?= $e($fn['arguments'] ?? '') ?>)
            <?php if (!empty($fn['return_type'])): ?>
                <span class="text-muted">→ <?= $e($fn['return_type']) ?></span>
            <?php endif; ?>
        </li>
    <?php endforeach; ?>
</ul>
<?php endif; ?>

<fieldset class="pma-fieldset mt-3">
    <legend><img src="<?= $e($baseUrl) ?>/assets/img/b_newtbl.png" alt="" class="icon"> Create new table</legend>
    <form method="post" action="<?= $e($baseUrl) ?>/table/create" class="p-2">
        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
        <input type="hidden" name="server" value="<?= $e($srvId) ?>">
        <input type="hidden" name="db" value="<?= $e($db) ?>">
        <input type="hidden" name="schema" value="<?= $e($schema) ?>">
        <div class="mb-2 d-flex align-items-center gap-2">
            <label class="fw-bold mb-0">Table name:</label>
            <input type="text" name="table_name" class="form-control form-control-sm" style="width:220px;" required>
        </div>
        <div class="table-responsive">
        <table class="table table-sm w-auto" id="uda_create_table_grid">
            <thead>
            <tr>
                <th>Name</th>
                <th>Type</th>
                <th>Default</th>
                <th>Null</th>
                <th>Primary</th>
                <th><?= $driverName === 'pgsql' ? 'Identity' : 'A_I' ?></th>
            </tr>
            </thead>
            <tbody>
            <?php for ($r = 0; $r < 3; $r++): ?>
                <tr>
                    <td><input type="text" name="col_name[]" class="form-control form-control-sm" style="min-width:110px;" placeholder="<?= $r === 0 ? 'id' : '' ?>"></td>
                    <td><input type="text" name="col_type[]" list="uda_type_list" class="form-control form-control-sm" style="min-width:120px;" value="<?= $r === 0 ? ($driverName === 'pgsql' ? 'BIGINT' : 'BIGINT UNSIGNED') : 'VARCHAR(255)' ?>"></td>
                    <td><input type="text" name="col_default[]" class="form-control form-control-sm" style="min-width:100px;"></td>
                    <td class="text-center"><input type="checkbox" name="col_nullable[<?= $r ?>]" value="1"></td>
                    <td class="text-center"><input type="checkbox" name="col_primary[<?= $r ?>]" value="1" <?= $r === 0 ? 'checked' : '' ?>></td>
                    <td class="text-center"><input type="checkbox" name="col_identity[<?= $r ?>]" value="1" <?= $r === 0 ? 'checked' : '' ?>></td>
                </tr>
            <?php endfor; ?>
            </tbody>
        </table>
        </div>
        <datalist id="uda_type_list">
            <?php
            $typeOpts = $driverName === 'pgsql'
                ? ['SMALLINT', 'INTEGER', 'BIGINT', 'NUMERIC(10,2)', 'REAL', 'DOUBLE PRECISION', 'BOOLEAN', 'CHAR(10)', 'VARCHAR(255)', 'TEXT', 'DATE', 'TIME', 'TIMESTAMP', 'TIMESTAMPTZ', 'UUID', 'JSON', 'JSONB', 'BYTEA']
                : ['TINYINT', 'SMALLINT', 'MEDIUMINT', 'INT', 'BIGINT', 'BIGINT UNSIGNED', 'DECIMAL(10,2)', 'FLOAT', 'DOUBLE', 'CHAR(10)', 'VARCHAR(255)', 'TEXT', 'LONGTEXT', 'DATE', 'TIME', 'DATETIME', 'TIMESTAMP', 'YEAR', 'JSON', 'BLOB'];
            foreach ($typeOpts as $to): ?>
                <option value="<?= $e($to) ?>">
            <?php endforeach; ?>
        </datalist>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-secondary btn-sm" onclick="var tb=document.querySelector('#uda_create_table_grid tbody');var idx=tb.rows.length;var tr=tb.rows[tb.rows.length-1].cloneNode(true);tr.querySelectorAll('input').forEach(function(i){if(i.type==='checkbox'){i.checked=false;i.name=i.name.replace(/\[\d+\]/,'['+idx+']');}else{i.value=i.name==='col_type[]'?'VARCHAR(255)':'';}});tb.appendChild(tr);">+ Add column</button>
            <input type="submit" value="Save" class="btn btn-primary btn-sm">
        </div>
    </form>
</fieldset>
