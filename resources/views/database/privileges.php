<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var array $ctx */
/** @var array $privileges */
/** @var string|null $privilegeError */
/** @var string $driverName */
$privilegeError = $privilegeError ?? null;
?>
<div class="d-flex justify-content-between align-items-center mb-2">
    <h2 class="h6 fw-bold mb-0"><img src="<?= $e($baseUrl) ?>/assets/img/s_rights.png" alt="" class="icon"> Users having access to "<?= $e($ctx['database']) ?>"</h2>
    <a class="btn btn-sm btn-primary py-0" href="<?= $e($baseUrl . '/users?server=' . urlencode($ctx['serverId'])) ?>">Manage User Accounts &amp; Grants</a>
</div>

<?php if ($privilegeError !== null && $privilegeError !== ''): ?>
    <div class="alert alert-danger py-2 px-3 small" role="alert">
        <strong>Permission error:</strong> <?= $e($privilegeError) ?>
    </div>
<?php endif; ?>

<table class="table table-striped table-sm w-100 data">
    <thead>
    <?php if ($driverName === 'pgsql'): ?>
        <tr><th>Role</th><th>Access Origin</th><th>CONNECT</th><th>CREATE</th><th>TEMP</th><th>Grant Option</th><th>Action</th></tr>
    <?php else: ?>
        <tr><th>User</th><th>Host</th><th>Access Origin</th><th>Select</th><th>Insert</th><th>Update</th><th>Delete</th><th>Create</th><th>Drop</th><th>Alter</th><th>Grant</th><th>Action</th></tr>
    <?php endif; ?>
    </thead>
    <tbody>
    <?php if (empty($privileges)): ?>
        <?php if ($privilegeError === null || $privilegeError === ''): ?>
            <tr><td colspan="<?= $driverName === 'pgsql' ? 7 : 12 ?>" class="text-muted">No user accounts with privileges on this database were found.</td></tr>
        <?php endif; ?>
    <?php else: ?>
        <?php foreach ($privileges as $p): ?>
            <?php $acct = $driverName === 'pgsql' ? $p['grantee'] : ($p['grantee'] . '@' . $p['host']); ?>
            <tr>
                <th><?= $e($p['grantee']) ?></th>
                <?php if ($driverName === 'pgsql'): ?>
                    <td>
                        <?php if (!empty($p['is_owner'])): ?>
                            <span class="badge bg-primary">Owner</span>
                        <?php endif; ?>
                        <?php if (!empty($p['is_superuser'])): ?>
                            <span class="badge bg-danger">Superuser</span>
                        <?php endif; ?>
                        <?php if (!empty($p['has_direct_acl'])): ?>
                            <span class="badge bg-success">Direct DB ACL</span>
                        <?php endif; ?>
                        <?php if (!empty($p['member_of'])): ?>
                            <span class="badge bg-info text-dark" title="<?= $e('Member of: ' . implode(', ', (array) $p['member_of'])) ?>">Inherited (<?= $e(implode(', ', (array) $p['member_of'])) ?>)</span>
                        <?php endif; ?>
                        <?php if (!empty($p['has_schema_acl'])): ?>
                            <span class="badge bg-secondary">Schema ACL</span>
                        <?php endif; ?>
                        <?php if (!empty($p['has_table_acl'])): ?>
                            <span class="badge bg-secondary">Table ACL</span>
                        <?php endif; ?>
                        <?php if (empty($p['is_owner']) && empty($p['is_superuser']) && empty($p['has_direct_acl']) && empty($p['member_of']) && empty($p['has_schema_acl']) && empty($p['has_table_acl'])): ?>
                            <span class="badge bg-light text-dark border">PUBLIC default</span>
                        <?php endif; ?>
                    </td>
                    <td><?= !empty($p['can_connect']) ? 'Yes' : 'No' ?></td>
                    <td><?= !empty($p['can_create']) ? 'Yes' : 'No' ?></td>
                    <td><?= !empty($p['can_temp']) ? 'Yes' : 'No' ?></td>
                    <td><?= !empty($p['has_grant_option']) ? 'Yes' : 'No' ?></td>
                <?php else: ?>
                    <td><?= $e($p['host']) ?></td>
                    <td>
                        <?php if (!empty($p['has_global'])): ?>
                            <span class="badge bg-info text-dark" title="<?= $e('Inherited from global privileges: ' . implode(', ', (array) ($p['global_privs'] ?? []))) ?>">Global (inherited)</span>
                        <?php endif; ?>
                        <?php if (!empty($p['has_db'])): ?>
                            <?php $pat = !empty($p['db_patterns']) ? implode(', ', (array) $p['db_patterns']) : $ctx['database']; ?>
                            <span class="badge bg-success" title="<?= $e('Direct database grant on: ' . $pat) ?>">Database (direct)</span>
                        <?php endif; ?>
                        <?php if (!empty($p['has_table'])): ?>
                            <?php
                            $tblSummary = array_map(static fn (array $t): string => $t['table'] . ': ' . $t['privs'], (array) ($p['table_privs'] ?? []));
                            ?>
                            <span class="badge bg-secondary" title="<?= $e(implode('; ', $tblSummary)) ?>">Table-level (<?= count((array) ($p['table_privs'] ?? [])) ?>)</span>
                        <?php endif; ?>
                        <?php if (!empty($p['has_column'])): ?>
                            <?php
                            $colSummary = array_map(static fn (array $c): string => $c['table'] . '.' . $c['column'] . ': ' . $c['privs'], (array) ($p['column_privs'] ?? []));
                            ?>
                            <span class="badge bg-warning text-dark" title="<?= $e(implode('; ', $colSummary)) ?>">Column-level (<?= count((array) ($p['column_privs'] ?? [])) ?>)</span>
                        <?php endif; ?>
                        <?php if (!empty($p['has_routine'])): ?>
                            <?php
                            $procSummary = array_map(static fn (array $r): string => $r['type'] . ' ' . $r['routine'] . ': ' . $r['privs'], (array) ($p['routine_privs'] ?? []));
                            ?>
                            <span class="badge bg-dark" title="<?= $e(implode('; ', $procSummary)) ?>">Routine-level (<?= count((array) ($p['routine_privs'] ?? [])) ?>)</span>
                        <?php endif; ?>
                    </td>
                    <?php
                    $privCols = ['Select_priv', 'Insert_priv', 'Update_priv', 'Delete_priv', 'Create_priv', 'Drop_priv', 'Alter_priv', 'Grant_priv'];
                    $sources = (array) ($p['priv_sources'] ?? []);
                    foreach ($privCols as $col):
                        $val = ($p[$col] ?? 'N') === 'Y' ? 'Yes' : 'No';
                        $src = (string) ($sources[$col] ?? 'none');
                        $title = match ($src) {
                            'global' => 'Inherited from global privileges (mysql.user)',
                            'direct' => 'Direct database-level privilege (mysql.db)',
                            'both' => 'Granted both globally and directly at database level',
                            default => '',
                        };
                    ?>
                        <td title="<?= $e($title) ?>">
                            <?= $val ?>
                            <?php if ($val === 'Yes' && $src === 'global'): ?>
                                <small class="text-muted">(G)</small>
                            <?php elseif ($val === 'Yes' && $src === 'both'): ?>
                                <small class="text-muted">(G+D)</small>
                            <?php endif; ?>
                        </td>
                    <?php endforeach; ?>
                <?php endif; ?>
                <td><a href="<?= $e($baseUrl . '/users/edit?' . http_build_query(array_filter(['server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema'], 'account' => $acct], static fn ($v) => $v !== ''))) ?>">Edit privileges</a></td>
            </tr>
        <?php endforeach; ?>
    <?php endif; ?>
    </tbody>
</table>
