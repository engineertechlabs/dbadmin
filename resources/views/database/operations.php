<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var string $csrfToken */
/** @var array $ctx */
/** @var array $dbInfo */
/** @var string $driverName */
/** @var array $capabilities */
?>
<div class="row g-3">
    <div class="col-md-6">
        <fieldset class="pma-fieldset">
            <legend>Database Properties</legend>
            <table class="table table-sm mb-0">
                <tr><th>Database</th><td><?= $e($ctx['database']) ?></td></tr>
                <tr><th>Engine</th><td><?= $e($driverName === 'pgsql' ? 'PostgreSQL' : 'MariaDB/MySQL') ?></td></tr>
                <tr><th>Encoding / Charset</th><td><?= $e($dbInfo['encoding'] ?? '—') ?></td></tr>
                <tr><th>Collation</th><td><?= $e($dbInfo['collation'] ?? '—') ?></td></tr>
            </table>
        </fieldset>
    </div>

    <div class="col-md-6">
        <fieldset class="pma-fieldset">
            <legend>Rename database</legend>
            <div class="p-2">
                <?php if (!empty($capabilities['rename_database'])): ?>
                    <form method="post" action="<?= $e($baseUrl) ?>/database/rename" class="d-flex gap-2"
                          data-confirm="Rename database '<?= $e($ctx['database']) ?>'?">
                        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                        <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
                        <input type="hidden" name="old_name" value="<?= $e($ctx['database']) ?>">
                        <input type="text" name="new_name" class="form-control form-control-sm" placeholder="New database name" required>
                        <button type="submit" class="btn btn-sm btn-warning">Go</button>
                    </form>
                <?php else: ?>
                    <p class="small text-muted mb-0">MariaDB/MySQL does not support direct <code>RENAME DATABASE</code>. Export and import into a new database instead.</p>
                <?php endif; ?>
            </div>
        </fieldset>
    </div>

    <div class="col-md-12">
        <fieldset class="pma-fieldset">
            <legend class="text-danger">Remove database</legend>
            <div class="p-2">
                <form method="post" action="<?= $e($baseUrl) ?>/database/drop"
                      data-confirm="DROP database '<?= $e($ctx['database']) ?>'? All tables and data will be permanently lost.">
                    <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                    <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
                    <input type="hidden" name="db_name" value="<?= $e($ctx['database']) ?>">
                    <button type="submit" class="btn btn-sm btn-danger">
                        <img src="<?= $e($baseUrl) ?>/assets/img/b_drop.png" alt="" class="icon"> Drop the database (DROP)
                    </button>
                </form>
            </div>
        </fieldset>
    </div>
</div>
