<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var string $csrfToken */
/** @var array $ctx */
/** @var array $databases */
/** @var string $serverVersion */
/** @var string $driverName */
/** @var bool $supportsSchemas */

$srvId = $ctx['serverId'];
?>
<h2 class="h4 mb-2">
    <img src="<?= $e($baseUrl) ?>/assets/img/s_db.png" alt="" class="icon"> Databases
    <small class="text-muted">(<?= $e($driverName === 'pgsql' ? 'PostgreSQL' : 'MariaDB/MySQL') ?> <?= $e($serverVersion) ?>)</small>
</h2>

<fieldset class="pma-fieldset mb-3">
    <legend><img src="<?= $e($baseUrl) ?>/assets/img/b_newdb.png" alt="" class="icon"> Create database</legend>
    <form method="post" action="<?= $e($baseUrl) ?>/database/create" class="d-flex flex-wrap gap-2 align-items-center p-2">
        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
        <input type="hidden" name="server" value="<?= $e($srvId) ?>">
        <input type="text" name="db_name" class="form-control form-control-sm" style="width:200px;" placeholder="Database name" required>
        <input type="text" name="encoding" class="form-control form-control-sm" style="width:160px;"
               placeholder="<?= $driverName === 'pgsql' ? 'Encoding (UTF8)' : 'Charset (utf8mb4)' ?>">
        <?php if ($driverName !== 'pgsql'): ?>
            <input type="text" name="collation" class="form-control form-control-sm" style="width:190px;" placeholder="Collation (utf8mb4_unicode_ci)">
        <?php endif; ?>
        <input type="submit" value="Create" class="btn btn-primary btn-sm">
    </form>
</fieldset>

<div class="table-responsive">
    <table class="table table-striped table-hover table-sm w-100 data">
        <thead>
        <tr>
            <th>Database</th>
            <th>Encoding / Charset</th>
            <th>Collation</th>
            <?php if ($driverName === 'pgsql'): ?>
                <th>Owner</th>
            <?php endif; ?>
            <th class="text-end">Size</th>
            <th>Action</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($databases as $db): ?>
            <?php
            $dbName = (string) $db['name'];
            $sizeBytes = (int) ($db['size_bytes'] ?? 0);
            $sizeFormatted = $sizeBytes >= 1048576
                ? number_format($sizeBytes / 1048576, 2) . ' MB'
                : number_format($sizeBytes / 1024, 1) . ' KB';
            ?>
            <tr>
                <td>
                    <a href="<?= $e($baseUrl . '/database?server=' . urlencode($srvId) . '&db=' . urlencode($dbName)) ?>">
                        <?= $e($dbName) ?>
                    </a>
                </td>
                <td><?= $e($db['encoding'] ?? '') ?></td>
                <td><?= $e($db['collation'] ?? '') ?></td>
                <?php if ($driverName === 'pgsql'): ?>
                    <td><?= $e($db['owner'] ?? '') ?></td>
                <?php endif; ?>
                <td class="text-end"><?= $e($sizeFormatted) ?></td>
                <td class="text-nowrap">
                    <a class="me-2" href="<?= $e($baseUrl . '/database?server=' . urlencode($srvId) . '&db=' . urlencode($dbName)) ?>">
                        <img src="<?= $e($baseUrl) ?>/assets/img/b_props.png" alt="" class="icon"> Structure
                    </a>
                    <a class="me-2" href="<?= $e($baseUrl . '/sql?server=' . urlencode($srvId) . '&db=' . urlencode($dbName)) ?>">
                        <img src="<?= $e($baseUrl) ?>/assets/img/b_sql.png" alt="" class="icon"> SQL
                    </a>
                    <form method="post" action="<?= $e($baseUrl) ?>/database/drop" class="d-inline"
                          data-confirm="Drop database '<?= $e($dbName) ?>'? This cannot be undone.">
                        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                        <input type="hidden" name="server" value="<?= $e($srvId) ?>">
                        <input type="hidden" name="db_name" value="<?= $e($dbName) ?>">
                        <button type="submit" class="btn btn-link btn-sm p-0 text-danger">
                            <img src="<?= $e($baseUrl) ?>/assets/img/b_drop.png" alt="" class="icon"> Drop
                        </button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php if ($driverName === 'pgsql'): ?>
<fieldset class="pma-fieldset mt-3">
    <legend>Rename database (PostgreSQL)</legend>
    <form method="post" action="<?= $e($baseUrl) ?>/database/rename" class="d-flex flex-wrap gap-2 align-items-center p-2">
        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
        <input type="hidden" name="server" value="<?= $e($srvId) ?>">
        <select name="old_name" class="form-select form-select-sm" style="width:auto;" required>
            <?php foreach ($databases as $db): ?>
                <option value="<?= $e($db['name']) ?>"><?= $e($db['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <span>to</span>
        <input type="text" name="new_name" class="form-control form-control-sm" style="width:200px;" placeholder="New database name" required>
        <input type="submit" value="Rename" class="btn btn-secondary btn-sm">
    </form>
</fieldset>
<?php endif; ?>
