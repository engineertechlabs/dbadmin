<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var string $csrfToken */
/** @var array $ctx */
/** @var string $account */
/** @var array|null $accountInfo */
/** @var array $privs */
/** @var array $allUsers */
/** @var array $databases */
/** @var string $currentDb */
/** @var string $driverName */

$srvId = $ctx['serverId'];
$currentDb = (string) ($currentDb ?? $privs['current_database'] ?? $ctx['database'] ?? '');
?>
<h2 class="h5 mb-2">
    <img src="<?= $e($baseUrl) ?>/assets/img/b_usredit.png" alt="" class="icon">
    Edit privileges: <strong><?= $e($account) ?></strong>
    <a class="btn btn-sm btn-secondary ms-2 py-0" href="<?= $e($baseUrl . '/users?server=' . urlencode($srvId)) ?>">Back to User accounts</a>
</h2>

<div class="row g-3">
    <div class="col-md-6">
        <fieldset class="pma-fieldset">
            <legend>Account / Password</legend>
            <form method="post" action="<?= $e($baseUrl) ?>/users/modify" class="p-2">
                <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                <input type="hidden" name="server" value="<?= $e($srvId) ?>">
                <input type="hidden" name="db" value="<?= $e($currentDb) ?>">
                <input type="hidden" name="account" value="<?= $e($account) ?>">

                <div class="mb-2">
                    <label class="form-label small fw-bold">New password (leave blank to keep current)</label>
                    <input type="password" name="password" class="form-control form-control-sm" autocomplete="new-password">
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-bold">Confirm password</label>
                    <input type="password" name="password_confirm" class="form-control form-control-sm" autocomplete="new-password">
                </div>

                <?php if ($driverName === 'pgsql' && $accountInfo !== null): ?>
                    <div class="d-flex flex-wrap gap-3 mb-2">
                        <label class="mb-0"><input type="checkbox" name="login" value="1" <?= !empty($accountInfo['rolcanlogin']) ? 'checked' : '' ?>> LOGIN</label>
                        <label class="mb-0"><input type="checkbox" name="inherit" value="1" <?= !empty($accountInfo['rolinherit']) ? 'checked' : '' ?>> INHERIT</label>
                        <label class="mb-0"><input type="checkbox" name="createdb" value="1" <?= !empty($accountInfo['rolcreatedb']) ? 'checked' : '' ?>> CREATEDB</label>
                        <label class="mb-0"><input type="checkbox" name="createrole" value="1" <?= !empty($accountInfo['rolcreaterole']) ? 'checked' : '' ?>> CREATEROLE</label>
                        <label class="mb-0"><input type="checkbox" name="replication" value="1" <?= !empty($accountInfo['rolreplication']) ? 'checked' : '' ?>> REPLICATION</label>
                        <label class="mb-0 text-danger"><input type="checkbox" name="superuser" value="1" <?= !empty($accountInfo['rolsuper']) ? 'checked' : '' ?>> SUPERUSER</label>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small">Connection limit</label>
                        <input type="number" name="conn_limit" class="form-control form-control-sm" style="width:120px;" value="<?= $e($accountInfo['rolconnlimit'] ?? -1) ?>">
                    </div>
                <?php elseif ($accountInfo !== null): ?>
                    <div class="mb-2">
                        <label class="mb-0"><input type="checkbox" name="locked" value="1" <?= ($accountInfo['account_locked'] ?? 'N') === 'Y' ? 'checked' : '' ?>> Account locked</label>
                    </div>
                <?php endif; ?>

                <button type="submit" class="btn btn-sm btn-primary">Save</button>
            </form>
        </fieldset>
    </div>

    <div class="col-md-6">
        <fieldset class="pma-fieldset">
            <legend>Grant / Revoke Privileges</legend>
            <form id="uda_priv_form" method="post" action="<?= $e($baseUrl) ?>/users/privileges" class="p-2"
                  onsubmit="var hasElev=Array.from(this.querySelectorAll('input[name=\'privileges[]\']:checked')).some(c=>c.value==='GRANT OPTION')||this.querySelector('[name=scope]').value==='global'; if(hasElev){return confirm('Confirm granting/revoking elevated or global privileges on server <?= $e($srvId) ?> for <?= $e($account) ?>?');} return true;">
                <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                <input type="hidden" name="server" value="<?= $e($srvId) ?>">
                <input type="hidden" name="db" value="<?= $e($currentDb) ?>">
                <input type="hidden" name="account" value="<?= $e($account) ?>">

                <div class="row g-2 mb-2">
                    <div class="col-4">
                        <label class="form-label small fw-bold">Scope</label>
                        <select name="scope" class="form-select form-select-sm">
                            <?php if ($driverName !== 'pgsql'): ?><option value="global">Global (*.*)</option><?php endif; ?>
                            <option value="database">Database</option>
                            <option value="table">Table</option>
                        </select>
                    </div>
                    <div class="col-4">
                        <label class="form-label small fw-bold">Target DB</label>
                        <select name="target" class="form-select form-select-sm">
                            <?php if ($driverName !== 'pgsql'): ?><option value="*">*</option><?php endif; ?>
                            <?php foreach ($databases as $db): ?>
                                <option value="<?= $e($db['name']) ?>" <?= $db['name'] === $currentDb ? 'selected' : '' ?>><?= $e($db['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-4">
                        <label class="form-label small fw-bold">Table (if Table scope)</label>
                        <input type="text" name="table_name" class="form-control form-control-sm" placeholder="table_name">
                    </div>
                </div>

                <div class="mb-2 d-flex flex-wrap gap-2">
                    <?php
                    $privOpts = $driverName === 'pgsql'
                        ? ['SELECT', 'INSERT', 'UPDATE', 'DELETE', 'TRUNCATE', 'REFERENCES', 'TRIGGER', 'CREATE', 'CONNECT']
                        : ['SELECT', 'INSERT', 'UPDATE', 'DELETE', 'CREATE', 'DROP', 'ALTER', 'INDEX', 'EXECUTE', 'CREATE VIEW', 'SHOW VIEW', 'TRIGGER', 'GRANT OPTION'];
                    foreach ($privOpts as $p): ?>
                        <label class="small mb-0"><input type="checkbox" name="privileges[]" value="<?= $e($p) ?>"> <?= $e($p) ?></label>
                    <?php endforeach; ?>
                </div>

                <div class="d-flex gap-2">
                    <button type="submit" name="priv_action" value="grant" class="btn btn-sm btn-primary">Grant</button>
                    <button type="submit" name="priv_action" value="revoke" class="btn btn-sm btn-warning">Revoke</button>
                </div>
            </form>
        </fieldset>
    </div>
</div>

<?php if ($driverName === 'pgsql'): ?>
<fieldset class="pma-fieldset mt-3">
    <legend>Role Membership (PostgreSQL)</legend>
    <div class="p-2">
        <p class="small mb-2">Member of: <strong><?= $e(!empty($privs['memberships']) ? implode(', ', $privs['memberships']) : 'None') ?></strong></p>
        <form method="post" action="<?= $e($baseUrl) ?>/users/membership" class="d-flex gap-2 align-items-center">
            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="server" value="<?= $e($srvId) ?>">
            <input type="hidden" name="db" value="<?= $e($currentDb) ?>">
            <input type="hidden" name="account" value="<?= $e($account) ?>">
            <select name="target_role" class="form-select form-select-sm" style="width:auto;">
                <?php foreach ($allUsers as $u): ?>
                    <?php if ($u['username'] !== $account): ?>
                        <option value="<?= $e($u['username']) ?>"><?= $e($u['username']) ?></option>
                    <?php endif; ?>
                <?php endforeach; ?>
            </select>
            <button type="submit" name="mem_action" value="grant" class="btn btn-sm btn-secondary">Grant role</button>
            <button type="submit" name="mem_action" value="revoke" class="btn btn-sm btn-outline-danger">Revoke role</button>
        </form>
    </div>
</fieldset>
<?php endif; ?>

<fieldset class="pma-fieldset mt-3">
    <legend>Current Grants<?= $driverName === 'pgsql' ? ' — Database: ' . $e($privs['current_database'] ?? $currentDb) : '' ?></legend>
    <div class="p-2">
        <?php if ($driverName !== 'pgsql'): ?>
            <ul class="mb-0 font-monospace small">
                <?php foreach ($privs['grants'] ?? [] as $g): ?>
                    <li><?= $e($g) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <form method="get" action="<?= $e($baseUrl) ?>/users/edit" class="d-flex flex-wrap gap-2 align-items-center mb-3">
                <input type="hidden" name="server" value="<?= $e($srvId) ?>">
                <input type="hidden" name="account" value="<?= $e($account) ?>">
                <label for="uda_priv_db_ctx" class="small fw-bold mb-0">Inspect privileges in database:</label>
                <select id="uda_priv_db_ctx" name="db" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                    <?php foreach ($databases as $db): ?>
                        <?php $dbOpt = (string) $db['name']; ?>
                        <option value="<?= $e($dbOpt) ?>" <?= $dbOpt === ($privs['current_database'] ?? $currentDb) ? 'selected' : '' ?>><?= $e($dbOpt) ?></option>
                    <?php endforeach; ?>
                </select>
            </form>

            <h3 class="h6 fw-bold mb-1">Database-Level Ownership &amp; Privileges (Server-wide)</h3>
            <div class="table-responsive mb-3">
                <table class="table table-striped table-sm w-auto mb-0">
                    <thead><tr><th>Database</th><th>Owner</th><th>Role Access</th><th>CONNECT</th><th>CREATE</th><th>TEMP</th></tr></thead>
                    <tbody>
                    <?php foreach ($privs['database_grants'] ?? [] as $dg): ?>
                        <tr>
                            <th><?= $e($dg['database_name']) ?></th>
                            <td><?= $e($dg['owner']) ?></td>
                            <td>
                                <?php if (!empty($dg['is_owner'])): ?><span class="badge bg-primary">Owner (Full)</span><?php endif; ?>
                                <?php if (!empty($dg['has_direct_acl'])): ?><span class="badge bg-success">Direct DB ACL</span><?php endif; ?>
                                <?php if (empty($dg['is_owner']) && empty($dg['has_direct_acl'])): ?><span class="text-muted small">Default / Inherited</span><?php endif; ?>
                            </td>
                            <td><?= !empty($dg['can_connect']) ? 'Yes' : 'No' ?></td>
                            <td><?= !empty($dg['can_create']) ? 'Yes' : 'No' ?></td>
                            <td><?= !empty($dg['can_temp']) ? 'Yes' : 'No' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <h3 class="h6 fw-bold mb-1">Schema Privileges (in <code><?= $e($privs['current_database'] ?? $currentDb) ?></code>)</h3>
            <div class="table-responsive mb-3">
                <table class="table table-striped table-sm w-auto mb-0">
                    <thead><tr><th>Schema</th><th>Owner</th><th>Is Owner</th><th>USAGE</th><th>CREATE</th></tr></thead>
                    <tbody>
                    <?php if (empty($privs['schema_grants'])): ?>
                        <tr><td colspan="5" class="text-muted">No user schemas found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($privs['schema_grants'] as $sg): ?>
                            <tr>
                                <th><?= $e($sg['schema_name']) ?></th>
                                <td><?= $e($sg['owner']) ?></td>
                                <td><?= !empty($sg['is_owner']) ? '<span class="badge bg-primary">Owner</span>' : 'No' ?></td>
                                <td><?= !empty($sg['can_usage']) ? 'Yes' : 'No' ?></td>
                                <td><?= !empty($sg['can_create']) ? 'Yes' : 'No' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if (!empty($privs['owned_objects'])): ?>
                <h3 class="h6 fw-bold mb-1">Owned Objects (Full Owner Privileges in <code><?= $e($privs['current_database'] ?? $currentDb) ?></code>)</h3>
                <div class="table-responsive mb-3">
                    <table class="table table-striped table-sm w-auto mb-0">
                        <thead><tr><th>Schema</th><th>Object</th><th>Type</th></tr></thead>
                        <tbody>
                        <?php foreach ($privs['owned_objects'] as $oo): ?>
                            <tr>
                                <td><?= $e($oo['table_schema']) ?></td>
                                <th><?= $e($oo['table_name']) ?></th>
                                <td><?= $e($oo['object_type']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <h3 class="h6 fw-bold mb-1">Table Grants (in <code><?= $e($privs['current_database'] ?? $currentDb) ?></code>)</h3>
            <div class="table-responsive">
                <table class="table table-striped table-sm w-auto mb-0">
                    <thead><tr><th>Schema</th><th>Table</th><th>Privilege</th><th>Grantable</th></tr></thead>
                    <tbody>
                    <?php if (empty($privs['table_grants'])): ?>
                        <tr><td colspan="4" class="text-muted">No explicit table grants in <?= $e($privs['current_database'] ?? $currentDb) ?>.</td></tr>
                    <?php else: ?>
                        <?php foreach ($privs['table_grants'] as $tg): ?>
                            <tr>
                                <td><?= $e($tg['table_schema']) ?></td>
                                <td><?= $e($tg['table_name']) ?></td>
                                <td><?= $e($tg['privilege_type']) ?></td>
                                <td><?= $e($tg['is_grantable']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</fieldset>
