<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var string $csrfToken */
/** @var array $ctx */
/** @var array $users */
/** @var string $search */
/** @var string|null $error */
/** @var string $driverName */

$srvId = $ctx['serverId'];
?>
<div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
    <h2 class="h5 mb-0">
        <img src="<?= $e($baseUrl) ?>/assets/img/s_rights.png" alt="" class="icon">
        <?= $driverName === 'pgsql' ? 'PostgreSQL Roles' : 'MariaDB/MySQL User Accounts' ?>
    </h2>
    <form method="get" action="<?= $e($baseUrl) ?>/users" class="d-flex gap-1">
        <input type="hidden" name="server" value="<?= $e($srvId) ?>">
        <input type="search" name="search" class="form-control form-control-sm" value="<?= $e($search) ?>" placeholder="Filter users...">
        <button type="submit" class="btn btn-sm btn-secondary">Filter</button>
    </form>
</div>

<?php if ($error !== null): ?>
    <div class="alert alert-danger"><?= $e($error) ?></div>
<?php endif; ?>

<div class="table-responsive mb-3">
    <table class="table table-striped table-hover table-sm w-100 data">
        <thead>
        <?php if ($driverName === 'pgsql'): ?>
            <tr>
                <th>Role name</th>
                <th>Login</th>
                <th>Superuser</th>
                <th>Create DB</th>
                <th>Create Role</th>
                <th>Inherit</th>
                <th>Conn Limit</th>
                <th>Member of</th>
                <th>Action</th>
            </tr>
        <?php else: ?>
            <tr>
                <th>User name</th>
                <th>Host name</th>
                <th>Auth plugin</th>
                <th>Locked</th>
                <th>Action</th>
            </tr>
        <?php endif; ?>
        </thead>
        <tbody>
        <?php foreach ($users as $u): ?>
            <?php $acctId = $driverName === 'pgsql' ? (string) $u['username'] : ($u['username'] . '@' . $u['host']); ?>
            <tr>
                <?php if ($driverName === 'pgsql'): ?>
                    <th><?= $e($u['username']) ?></th>
                    <td><?= !empty($u['rolcanlogin']) ? 'Yes' : 'No' ?></td>
                    <td><?= !empty($u['rolsuper']) ? 'Yes' : 'No' ?></td>
                    <td><?= !empty($u['rolcreatedb']) ? 'Yes' : 'No' ?></td>
                    <td><?= !empty($u['rolcreaterole']) ? 'Yes' : 'No' ?></td>
                    <td><?= !empty($u['rolinherit']) ? 'Yes' : 'No' ?></td>
                    <td><?= $e($u['rolconnlimit']) ?></td>
                    <td><?= $e(implode(', ', $u['member_of'] ?? [])) ?></td>
                <?php else: ?>
                    <th><?= $e($u['username']) ?></th>
                    <td><?= $e($u['host']) ?></td>
                    <td><?= $e($u['plugin'] ?? '') ?></td>
                    <td><?= ($u['account_locked'] ?? 'N') === 'Y' ? 'Yes' : 'No' ?></td>
                <?php endif; ?>
                <td class="text-nowrap">
                    <a class="me-2" href="<?= $e($baseUrl . '/users/edit?' . http_build_query(['server' => $srvId, 'account' => $acctId])) ?>">
                        <img src="<?= $e($baseUrl) ?>/assets/img/b_usredit.png" alt="" class="icon"> Edit privileges
                    </a>
                    <form method="post" action="<?= $e($baseUrl) ?>/users/drop" class="d-inline"
                          data-confirm="Drop account '<?= $e($acctId) ?>'?">
                        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                        <input type="hidden" name="server" value="<?= $e($srvId) ?>">
                        <input type="hidden" name="account" value="<?= $e($acctId) ?>">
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

<fieldset class="pma-fieldset">
    <legend><img src="<?= $e($baseUrl) ?>/assets/img/b_usradd.png" alt="" class="icon"> <?= $driverName === 'pgsql' ? 'Add role' : 'Add user account' ?></legend>
    <form method="post" action="<?= $e($baseUrl) ?>/users/create" class="p-2"
          onsubmit="var su=this.querySelector('[name=superuser]'); if(su && su.checked){return confirm('Warning: Granting SUPERUSER gives unrestricted access on <?= $e($srvId) ?>. Proceed?');} return true;">
        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
        <input type="hidden" name="server" value="<?= $e($srvId) ?>">

        <div class="row g-2 mb-2" style="max-width:720px;">
            <div class="col-md-4">
                <label class="form-label fw-bold small"><?= $driverName === 'pgsql' ? 'Role name' : 'User name' ?></label>
                <input type="text" name="username" class="form-control form-control-sm" required>
            </div>
            <?php if ($driverName !== 'pgsql'): ?>
                <div class="col-md-4">
                    <label class="form-label fw-bold small">Host name</label>
                    <input type="text" name="host" class="form-control form-control-sm" value="localhost" required>
                </div>
            <?php else: ?>
                <div class="col-md-4">
                    <label class="form-label fw-bold small">Connection limit (-1 = unlimited)</label>
                    <input type="number" name="conn_limit" class="form-control form-control-sm" value="-1">
                </div>
            <?php endif; ?>
        </div>

        <div class="row g-2 mb-2" style="max-width:720px;">
            <div class="col-md-4">
                <label class="form-label fw-bold small">Password (min 8 chars)</label>
                <input type="password" name="password" class="form-control form-control-sm" autocomplete="new-password">
            </div>
            <div class="col-md-4">
                <label class="form-label fw-bold small">Re-type password</label>
                <input type="password" name="password_confirm" class="form-control form-control-sm" autocomplete="new-password">
            </div>
        </div>

        <div class="mb-3 d-flex flex-wrap gap-3">
            <?php if ($driverName === 'pgsql'): ?>
                <label class="mb-0"><input type="checkbox" name="login" value="1" checked> LOGIN</label>
                <label class="mb-0"><input type="checkbox" name="inherit" value="1" checked> INHERIT</label>
                <label class="mb-0"><input type="checkbox" name="createdb" value="1"> CREATEDB</label>
                <label class="mb-0"><input type="checkbox" name="createrole" value="1"> CREATEROLE</label>
                <label class="mb-0"><input type="checkbox" name="replication" value="1"> REPLICATION</label>
                <label class="mb-0 text-danger"><input type="checkbox" name="superuser" value="1"> SUPERUSER</label>
            <?php else: ?>
                <label class="mb-0"><input type="checkbox" name="locked" value="1"> Lock account</label>
            <?php endif; ?>
        </div>

        <button type="submit" class="btn btn-sm btn-primary">Go</button>
    </form>
</fieldset>
