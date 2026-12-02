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
        </tbody>
    </table>
</div>

<div class="card">
    <div class="card-header py-2 fw-bold">Add / Save Connection Profile</div>
    <div class="card-body">
        <form id="uda_conn_form" method="post" action="<?= $e($baseUrl) ?>/connections/save" class="row g-3">
            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
            <div class="col-md-4">
                <label class="form-label">Connection Name</label>
                <input type="text" name="name" class="form-control form-control-sm" required placeholder="e.g. Local Analytics PG">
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
                <input type="text" name="host" class="form-control form-control-sm" value="127.0.0.1" required>
            </div>
            <div class="col-md-2">
                <label class="form-label">Port</label>
                <input type="number" name="port" id="conn_port" class="form-control form-control-sm" value="3306" required>
            </div>
            <div class="col-md-4">
                <label class="form-label">Default Database</label>
                <input type="text" name="default_database" class="form-control form-control-sm" placeholder="Optional">
            </div>
            <div class="col-md-4">
                <label class="form-label">Username (optional)</label>
                <input type="text" name="username" class="form-control form-control-sm">
            </div>
            <div class="col-md-4">
                <label class="form-label">Password (optional, encrypted)</label>
                <input type="password" name="password" class="form-control form-control-sm">
            </div>
            <div class="col-12 d-flex gap-2 align-items-center">
                <button type="submit" class="btn btn-sm btn-primary">Save Connection</button>
                <button type="button" id="btn_test_conn" class="btn btn-sm btn-outline-secondary">Test Connection</button>
                <span id="test_conn_result" class="small"></span>
            </div>
        </form>
    </div>
</div>

<script>
document.getElementById('conn_driver').addEventListener('change', function () {
    document.getElementById('conn_port').value = this.value === 'pgsql' ? '5432' : '3306';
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
