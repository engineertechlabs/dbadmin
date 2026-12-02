<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var string $csrfToken */
/** @var array $ctx */
/** @var array $appUsers */
/** @var string $currentRole */

$srvId = $ctx['serverId'];
?>
<h2 class="h5 mb-2"><img src="<?= $e($baseUrl) ?>/assets/img/b_group.png" alt="" class="icon"> Application Access Control (Separate from DB Users)</h2>

<fieldset class="pma-fieldset mb-3">
    <legend>Active Session Role</legend>
    <form method="post" action="<?= $e($baseUrl) ?>/app-users/role" class="d-flex gap-2 align-items-center p-2">
        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
        <input type="hidden" name="server" value="<?= $e($srvId) ?>">
        <label class="small mb-0">Current application role:</label>
        <select name="role" class="form-select form-select-sm" style="width:auto;">
            <option value="admin" <?= $currentRole === 'admin' ? 'selected' : '' ?>>admin (Full access)</option>
            <option value="operator" <?= $currentRole === 'operator' ? 'selected' : '' ?>>operator (SQL, CRUD, DDL, Import/Export)</option>
            <option value="readonly" <?= $currentRole === 'readonly' ? 'selected' : '' ?>>readonly (Browse, Structure, Export only)</option>
        </select>
        <button type="submit" class="btn btn-sm btn-primary">Apply</button>
    </form>
</fieldset>

<div class="table-responsive mb-3">
    <table class="table table-striped table-sm w-100 data">
        <thead><tr><th>Username</th><th>Role</th><th>Active</th><th>Updated</th><th>Action</th></tr></thead>
        <tbody>
        <?php if (empty($appUsers)): ?>
            <tr><td colspan="5" class="text-muted">No application user accounts configured yet.</td></tr>
        <?php else: ?>
            <?php foreach ($appUsers as $u): ?>
                <tr>
                    <th><?= $e($u['username']) ?></th>
                    <td><?= $e($u['role']) ?></td>
                    <td><?= !empty($u['active']) ? 'Yes' : 'No' ?></td>
                    <td><?= $e($u['updated_at'] ?? '') ?></td>
                    <td class="d-flex gap-2">
                        <form method="post" action="<?= $e($baseUrl) ?>/app-users/toggle" class="d-inline">
                            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                            <input type="hidden" name="server" value="<?= $e($srvId) ?>">
                            <input type="hidden" name="username" value="<?= $e($u['username']) ?>">
                            <button type="submit" class="btn btn-link btn-sm p-0"><?= !empty($u['active']) ? 'Deactivate' : 'Activate' ?></button>
                        </form>
                        <form method="post" action="<?= $e($baseUrl) ?>/app-users/delete" class="d-inline" data-confirm="Remove app user '<?= $e($u['username']) ?>'?">
                            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                            <input type="hidden" name="server" value="<?= $e($srvId) ?>">
                            <input type="hidden" name="username" value="<?= $e($u['username']) ?>">
                            <button type="submit" class="btn btn-link btn-sm p-0 text-danger">Delete</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<fieldset class="pma-fieldset">
    <legend>Create / Update Application User</legend>
    <form method="post" action="<?= $e($baseUrl) ?>/app-users/save" class="d-flex flex-wrap gap-2 align-items-center p-2">
        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
        <input type="hidden" name="server" value="<?= $e($srvId) ?>">
        <input type="text" name="username" class="form-control form-control-sm" style="width:160px;" placeholder="App username" required>
        <select name="role" class="form-select form-select-sm" style="width:auto;">
            <option value="readonly">readonly</option>
            <option value="operator">operator</option>
            <option value="admin">admin</option>
        </select>
        <input type="password" name="password" class="form-control form-control-sm" style="width:180px;" placeholder="Password (min 8 chars)" autocomplete="new-password">
        <button type="submit" class="btn btn-sm btn-primary">Save</button>
    </form>
</fieldset>
