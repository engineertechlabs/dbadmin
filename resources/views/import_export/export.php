<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var string $csrfToken */
/** @var array $ctx */
/** @var array $tables */
/** @var string $driverName */
/** @var array $utilities */
?>
<fieldset class="pma-fieldset">
    <legend><img src="<?= $e($baseUrl) ?>/assets/img/b_export.png" alt="" class="icon"> Export from <?= $e($ctx['database']) ?></legend>
    <form method="post" action="<?= $e($baseUrl) ?>/export" class="p-2">
        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
        <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
        <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
        <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
        <input type="hidden" name="table" value="<?= $e($ctx['table']) ?>">

        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <label class="form-label fw-bold">Format</label>
                <select name="format" id="uda_export_format" class="form-select form-select-sm">
                    <option value="sql">SQL (<?= $e($driverName === 'pgsql' ? 'PostgreSQL' : 'MariaDB/MySQL') ?>)</option>
                    <option value="csv">CSV</option>
                    <option value="json">JSON</option>
                    <option value="xml">XML</option>
                    <?php if ($driverName === 'pgsql' && !empty($utilities['pg_dump'])): ?>
                        <option value="native">Native pg_dump (Plain SQL)</option>
                        <option value="native_custom">Native pg_dump (Custom -Fc)</option>
                    <?php elseif ($driverName !== 'pgsql' && (!empty($utilities['mariadb-dump']) || !empty($utilities['mysqldump']))): ?>
                        <option value="native">Native mariadb-dump / mysqldump</option>
                    <?php endif; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-bold">Compression</label>
                <select name="compression" class="form-select form-select-sm">
                    <option value="none">None</option>
                    <option value="gzip">gzip (.gz)</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-bold">Row limit (0 = all)</label>
                <input type="number" name="row_limit" class="form-control form-control-sm" value="0" min="0">
            </div>
        </div>

        <div class="mb-3">
            <label class="form-label fw-bold">Tables</label>
            <div class="border rounded p-2 bg-white" style="max-height:200px;overflow-y:auto;max-width:420px;">
                <?php foreach ($tables as $t): ?>
                    <?php $checked = ($ctx['table'] === '' || $ctx['table'] === $t['name']) ? 'checked' : ''; ?>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="tables[]" value="<?= $e($t['name']) ?>" id="exp_<?= $e($t['name']) ?>" <?= $checked ?>>
                        <label class="form-check-label" for="exp_<?= $e($t['name']) ?>"><?= $e($t['name']) ?></label>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="mb-3 d-flex flex-wrap gap-3">
            <label class="mb-0"><input type="checkbox" name="include_structure" value="1" checked> Structure (CREATE TABLE)</label>
            <label class="mb-0"><input type="checkbox" name="include_data" value="1" checked> Data (INSERT INTO)</label>
            <label class="mb-0"><input type="checkbox" name="csv_header" value="1" checked> CSV Header Row</label>
        </div>

        <div class="row g-2 mb-3" style="max-width:420px;">
            <div class="col-6">
                <label class="form-label small mb-1">CSV Delimiter</label>
                <input type="text" name="csv_delimiter" class="form-control form-control-sm" value=",">
            </div>
            <div class="col-6">
                <label class="form-label small mb-1">CSV Enclosure</label>
                <input type="text" name="csv_enclosure" class="form-control form-control-sm" value="&quot;">
            </div>
        </div>

        <button type="submit" class="btn btn-sm btn-primary">Go</button>
    </form>
</fieldset>
