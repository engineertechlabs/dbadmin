<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var string $csrfToken */
/** @var array $ctx */
/** @var array $dbInfo */
/** @var array $roles */
/** @var string $driverName */
/** @var array $capabilities */
$roles = $roles ?? [];
$currentOwner = (string) ($dbInfo['owner'] ?? '');
?>
<div class="row g-3">
    <div class="col-md-6">
        <fieldset class="pma-fieldset">
            <legend>Database Properties</legend>
            <table class="table table-sm mb-0">
                <tr><th>Database</th><td><?= $e($ctx['database']) ?></td></tr>
                <tr><th>Engine</th><td><?= $e($driverName === 'pgsql' ? 'PostgreSQL' : 'MariaDB/MySQL') ?></td></tr>
                <?php if ($driverName === 'pgsql'): ?>
                    <tr><th>Owner</th><td><strong><?= $e($currentOwner !== '' ? $currentOwner : '—') ?></strong></td></tr>
                <?php endif; ?>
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

    <?php if (!empty($capabilities['change_database_owner'])): ?>
    <div class="col-md-12">
        <fieldset class="pma-fieldset">
            <legend>Change Database Owner (PostgreSQL)</legend>
            <div class="p-2">
                <form method="post" action="<?= $e($baseUrl) ?>/database/owner" class="d-flex flex-wrap gap-3 align-items-center"
                      data-confirm="Change owner of database '<?= $e($ctx['database']) ?>'?">
                    <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                    <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
                    <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
                    <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
                    <input type="hidden" name="db_name" value="<?= $e($ctx['database']) ?>">

                    <div class="d-flex align-items-center gap-2">
                        <label for="uda_new_owner" class="small fw-bold mb-0">New owner:</label>
                        <?php if (!empty($roles)): ?>
                            <select id="uda_new_owner" name="new_owner" class="form-select form-select-sm" style="width:auto;" required>
                                <?php foreach ($roles as $r): ?>
                                    <?php $rName = (string) ($r['username'] ?? ''); ?>
                                    <option value="<?= $e($rName) ?>" <?= $rName === $currentOwner ? 'selected' : '' ?>>
                                        <?= $e($rName) ?><?= !empty($r['rolsuper']) ? ' (superuser)' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php else: ?>
                            <input type="text" id="uda_new_owner" name="new_owner" class="form-control form-control-sm" style="width:180px;" value="<?= $e($currentOwner) ?>" required>
                        <?php endif; ?>
                    </div>

                    <label class="small mb-0 d-flex align-items-center gap-1">
                        <input type="checkbox" name="reassign_objects" value="1">
                        Also transfer ownership of existing tables, views, sequences, and schemas owned by <?= $e($currentOwner ?: 'current owner') ?>
                    </label>

                    <button type="submit" class="btn btn-sm btn-primary">Change Owner</button>
                </form>
            </div>
        </fieldset>
    </div>
    <?php endif; ?>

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
