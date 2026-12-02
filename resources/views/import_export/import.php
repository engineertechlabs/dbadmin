<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var string $csrfToken */
/** @var array $ctx */
/** @var array $tables */
/** @var string $driverName */
/** @var array $utilities */
/** @var string $uploadMax */
/** @var string $postMax */
?>
<fieldset class="pma-fieldset">
    <legend><img src="<?= $e($baseUrl) ?>/assets/img/b_import.png" alt="" class="icon"> Import into <?= $e($ctx['database']) ?></legend>
    <form method="post" action="<?= $e($baseUrl) ?>/import" enctype="multipart/form-data" class="p-2"
          data-confirm="Import into server '<?= $e($ctx['serverConfig']['name'] ?? $ctx['serverId']) ?>' database '<?= $e($ctx['database']) ?>'? Proceed?">
        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
        <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
        <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
        <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
        <input type="hidden" name="table" value="<?= $e($ctx['table']) ?>">

        <div class="mb-3">
            <label class="form-label fw-bold">File to import (.sql, .csv, .json, .xml, .gz, .dump)</label>
            <input type="file" name="import_file" class="form-control form-control-sm"
                   accept=".sql,.csv,.json,.xml,.gz,.dump,.backup" required style="max-width:440px;">
            <div class="form-text">
                Limits: max 32 MiB (PHP upload_max_filesize: <?= $e($uploadMax) ?>, post_max_size: <?= $e($postMax) ?>).
            </div>
        </div>

        <div class="row g-3 mb-3" style="max-width:640px;">
            <div class="col-md-6">
                <label class="form-label fw-bold">Format</label>
                <select name="format" class="form-select form-select-sm">
                    <option value="auto">Auto-detect from extension</option>
                    <option value="sql">SQL</option>
                    <option value="csv">CSV</option>
                    <option value="json">JSON</option>
                    <option value="xml">XML</option>
                    <?php if ($driverName === 'pgsql' && (!empty($utilities['psql']) || !empty($utilities['pg_restore']))): ?>
                        <option value="native">Native psql (Plain SQL)</option>
                        <option value="native_custom">Native pg_restore (Custom .dump)</option>
                    <?php elseif ($driverName !== 'pgsql' && (!empty($utilities['mariadb']) || !empty($utilities['mysql']))): ?>
                        <option value="native">Native mariadb / mysql restore</option>
                    <?php endif; ?>
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label fw-bold">Target table (CSV / JSON / XML)</label>
                <select name="target_table" class="form-select form-select-sm">
                    <option value="">-- Select table --</option>
                    <?php foreach ($tables as $t): ?>
                        <option value="<?= $e($t['name']) ?>" <?= $ctx['table'] === $t['name'] ? 'selected' : '' ?>><?= $e($t['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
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

        <div class="mb-3 d-flex flex-wrap gap-3">
            <label class="mb-0"><input type="checkbox" name="csv_has_header" value="1" checked> First row of CSV contains column names</label>
            <label class="mb-0"><input type="checkbox" name="use_transaction" value="1" checked> Execute SQL import in a transaction (rollback on error)</label>
        </div>

        <button type="submit" class="btn btn-sm btn-primary">Go</button>
    </form>
</fieldset>
