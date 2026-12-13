<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var string $csrfToken */
/** @var array $servers */
/** @var array $ctx */
?>
<h2 class="h5 mb-3"><img src="<?= $e($baseUrl) ?>/assets/img/s_cog.png" alt=""> Database Server Connections</h2>

<div class="table-responsive mb-4">
    <table class="table table-sm table-bordered bg-white align-middle">
        <thead class="table-light">
        <tr>
            <th>Name</th>
            <th>Engine</th>
            <th>Host : Port</th>
            <th>Default DB</th>
            <th>Status</th>
            <th>Actions</th>
        </tr>
        </thead>
        <tbody>
        <?php if (empty($servers)): ?>
            <tr>
                <td colspan="6" class="text-center text-muted py-3">
                    No database servers configured yet. Add your first server below.
                </td>
            </tr>
        <?php else: ?>
        <?php foreach ($servers as $id => $srv): ?>
            <tr>
                <td class="fw-bold"><?= $e($srv['name']) ?></td>
                <td><span class="uda-engine-badge uda-engine-<?= $e($srv['driver']) ?>"><?= $e($srv['driver']) ?></span></td>
                <td><code><?= $e($srv['host'] . ':' . $srv['port']) ?></code></td>
                <td><?= $e($srv['default_database'] ?: '—') ?></td>
                <td>
                    <?php if (!empty($srv['connected'])): ?>
                        <span class="badge bg-success">Connected (<?= $e($srv['active_username'] ?? '') ?>)</span>
                    <?php else: ?>
                        <span class="badge bg-secondary">Disconnected</span>
                    <?php endif; ?>
                </td>
                <td class="d-flex gap-1">
                    <a class="btn btn-sm btn-primary py-0" href="<?= $e($baseUrl . '/login?server=' . urlencode($id)) ?>">Connect / Login</a>
                    <button type="button" class="btn btn-sm btn-outline-secondary py-0 uda-conn-edit"
                            data-id="<?= $e($id) ?>"
                            data-name="<?= $e($srv['name']) ?>"
                            data-driver="<?= $e($srv['driver']) ?>"
                            data-host="<?= $e($srv['host']) ?>"
                            data-port="<?= $e($srv['port']) ?>"
                            data-db="<?= $e($srv['default_database'] ?? '') ?>"
                            data-user="<?= $e($srv['saved_username'] ?? '') ?>">Edit</button>
                    <?php if (!empty($srv['custom'])): ?>
                        <form method="post" action="<?= $e($baseUrl) ?>/connections/remove" class="d-inline"
                              data-confirm="Remove saved connection '<?= $e($srv['name']) ?>'?">
                            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                            <input type="hidden" name="id" value="<?= $e($id) ?>">
                            <button type="submit" class="btn btn-sm btn-outline-danger py-0">Remove</button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<div id="add-server" class="card<?= !empty($focusNew) ? ' border-primary' : '' ?>">
    <div class="card-header py-2 fw-bold d-flex justify-content-between align-items-center">
        <span id="uda_conn_form_title">Add / Edit Connection Profile</span>
        <button type="button" id="btn_cancel_conn_edit" class="btn btn-sm btn-outline-secondary py-0" style="display:none;">Cancel Edit</button>
    </div>
    <div class="card-body">
        <form id="uda_conn_form" method="post" action="<?= $e($baseUrl) ?>/connections/save" class="row g-3">
            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="id" id="conn_id" value="">
            <div class="col-md-4">
                <label class="form-label">Connection Name</label>
                <input type="text" name="name" id="conn_name" class="form-control form-control-sm" required placeholder="e.g. Local Analytics PG"<?= !empty($focusNew) ? ' autofocus' : '' ?>>
            </div>
            <div class="col-md-2">
                <label class="form-label">Engine</label>
                <select name="driver" id="conn_driver" class="form-select form-select-sm">
                    <option value="mariadb">MariaDB / MySQL</option>
                    <option value="pgsql">PostgreSQL</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label">Host</label>
                <input type="text" name="host" id="conn_host" class="form-control form-control-sm" value="127.0.0.1" required>
            </div>
            <div class="col-md-2">
                <label class="form-label">Port</label>
                <input type="number" name="port" id="conn_port" class="form-control form-control-sm" value="3306" required>
            </div>
            <div class="col-md-4">
                <label class="form-label">Default Database <small class="text-muted">(optional)</small></label>
                <input type="text" name="default_database" id="conn_default_db" class="form-control form-control-sm" placeholder="Optional">
            </div>
            <div class="col-md-4">
                <label class="form-label">Username</label>
                <input type="text" name="username" id="conn_username" class="form-control form-control-sm" value="root" required>
            </div>
            <div class="col-md-4">
                <label class="form-label">Password <small class="text-muted">(encrypted at rest)</small></label>
                <input type="password" name="password" id="conn_password" class="form-control form-control-sm" placeholder="Empty if no password" autocomplete="new-password">
            </div>
            <div class="col-12 d-flex gap-2 align-items-center">
                <button type="submit" class="btn btn-sm btn-primary">Save Connection</button>
                <button type="submit" name="connect_now" value="1" class="btn btn-sm btn-success">Save &amp; Connect</button>
                <button type="button" id="btn_test_conn" class="btn btn-sm btn-outline-secondary">Test Connection</button>
                <span id="test_conn_result" class="small"></span>
            </div>
        </form>
    </div>
</div>

<script>
document.querySelectorAll('.uda-conn-edit').forEach(function (btn) {
    btn.addEventListener('click', function () {
        document.getElementById('conn_id').value = this.dataset.id || '';
        document.getElementById('conn_name').value = this.dataset.name || '';
        document.getElementById('conn_driver').value = this.dataset.driver || 'mariadb';
        document.getElementById('conn_host').value = this.dataset.host || '127.0.0.1';
        document.getElementById('conn_port').value = this.dataset.port || '3306';
        document.getElementById('conn_default_db').value = this.dataset.db || '';
        document.getElementById('conn_username').value = this.dataset.user || (this.dataset.driver === 'pgsql' ? 'postgres' : 'root');
        var passEl = document.getElementById('conn_password');
        passEl.value = '';
        passEl.placeholder = 'Leave blank to keep saved password';
        document.getElementById('uda_conn_form_title').textContent = 'Edit Connection: ' + (this.dataset.name || '');
        document.getElementById('btn_cancel_conn_edit').style.display = 'inline-block';
        document.getElementById('add-server').scrollIntoView({ behavior: 'smooth', block: 'start' });
        document.getElementById('conn_name').focus();
    });
});
document.getElementById('btn_cancel_conn_edit').addEventListener('click', function () {
    document.getElementById('uda_conn_form').reset();
    document.getElementById('conn_id').value = '';
    document.getElementById('conn_password').placeholder = 'Empty if no password';
    document.getElementById('uda_conn_form_title').textContent = 'Add / Edit Connection Profile';
    this.style.display = 'none';
});
document.getElementById('conn_driver').addEventListener('change', function () {
    var isPg = this.value === 'pgsql';
    document.getElementById('conn_port').value = isPg ? '5432' : '3306';
    var userInput = document.getElementById('conn_username');
    if (userInput.value === '' || userInput.value === 'root' || userInput.value === 'postgres') {
        userInput.value = isPg ? 'postgres' : 'root';
    }
    var dbInput = document.getElementById('conn_default_db');
    if (isPg && dbInput.value === '') {
        dbInput.value = 'postgres';
    } else if (!isPg && dbInput.value === 'postgres') {
        dbInput.value = '';
    }
});
document.getElementById('btn_test_conn').addEventListener('click', function () {
    var form = document.getElementById('uda_conn_form');
    var data = new FormData(form);
    data.append('database', form.querySelector('[name=default_database]').value);
    var out = document.getElementById('test_conn_result');
    out.textContent = 'Testing...';
    fetch('<?= $e($baseUrl) ?>/connections/test', {
        method: 'POST',
        body: data,
        headers: {'X-Requested-With': 'XMLHttpRequest'}
    }).then(r => r.json()).then(res => {
        if (res.ok) {
            out.className = 'small text-success fw-bold';
            out.textContent = 'Connected! Version: ' + res.version + ' (' + res.latency_ms + ' ms)';
        } else {
            out.className = 'small text-danger';
            out.textContent = 'Failed: ' + (res.error || 'Unknown error');
        }
    }).catch(err => {
        out.className = 'small text-danger';
        out.textContent = 'Error: ' + err;
    });
});
</script>
