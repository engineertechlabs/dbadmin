<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var string $csrfToken */
/** @var array $flashes */
/** @var array $servers */
/** @var string $selectedServer */
?>
<!doctype html>
<html lang="en" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <link rel="icon" href="<?= $e($baseUrl) ?>/assets/img/uda-favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" type="text/css" href="<?= $e($baseUrl) ?>/assets/css/theme.css">
    <title>Log in - Unified DB Admin</title>
</head>
<body id="loginform" style="background:#f3f3f3;">
<div class="container" style="max-width:480px;margin:60px auto;">
    <div class="card shadow-sm">
        <div class="card-header text-center bg-white py-3">
            <img src="<?= $e($baseUrl) ?>/assets/img/uda-logo.svg" alt="Unified DB Admin" style="max-height:48px;">
            <h1 class="h5 mt-2 mb-0">Unified DB Admin</h1>
            <small class="text-muted">PostgreSQL &amp; MariaDB/MySQL Administration</small>
        </div>
        <div class="card-body">
            <?php foreach ($flashes as $flash): ?>
                <div class="alert alert-<?= $e($flash['type'] === 'danger' ? 'danger' : ($flash['type'] === 'success' ? 'success' : 'info')) ?> py-2">
                    <?= $e($flash['message']) ?>
                </div>
            <?php endforeach; ?>

            <form method="post" action="<?= $e($baseUrl) ?>/login">
                <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">

                <div class="mb-3">
                    <label for="server_id" class="form-label fw-bold">Server Choice</label>
                    <select id="server_id" name="server_id" class="form-select" required>
                        <?php if (empty($servers)): ?>
                            <option value="" selected disabled>Select an option...</option>
                        <?php else: ?>
                            <?php foreach ($servers as $id => $srv): ?>
                                <option value="<?= $e($id) ?>"
                                        data-user="<?= $e($srv['saved_username'] ?? '') ?>"
                                        data-db="<?= $e($srv['default_database'] ?? '') ?>"
                                    <?= $id === $selectedServer ? 'selected' : '' ?>>
                                    <?= $e($srv['name']) ?> — <?= $e(strtoupper($srv['driver'])) ?> (<?= $e($srv['host'] . ':' . $srv['port']) ?>)
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        <option value="__new__">+ Add New Server...</option>
                    </select>
                    <?php if (empty($servers)): ?>
                        <div class="form-text">No servers configured yet. Choose <strong>+ Add New Server...</strong> to add your first database server.</div>
                    <?php endif; ?>
                </div>

                <div class="mb-3">
                    <label for="username" class="form-label fw-bold">Username</label>
                    <input type="text" id="username" name="username" class="form-control" required
                           value="<?= $e($servers[$selectedServer]['saved_username'] ?? '') ?>" autocomplete="username">
                </div>

                <div class="mb-3">
                    <label for="password" class="form-label fw-bold">Password</label>
                    <input type="password" id="password" name="password" class="form-control" autocomplete="current-password">
                </div>

                <div class="mb-3">
                    <label for="database" class="form-label">Initial Database <small class="text-muted">(optional)</small></label>
                    <input type="text" id="database" name="database" class="form-control"
                           value="<?= $e($servers[$selectedServer]['default_database'] ?? '') ?>">
                </div>

                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" id="save_credentials" name="save_credentials" value="1">
                    <label class="form-check-label" for="save_credentials">
                        Save credentials securely (AES-256-GCM encrypted on localhost)
                    </label>
                </div>

                <div class="d-grid">
                    <button type="submit" class="btn btn-primary">Go</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
document.getElementById('server_id').addEventListener('change', function () {
    if (this.value === '__new__') {
        window.location.href = '<?= $e($baseUrl) ?>/connections?new=1#add-server';
        return;
    }
    var opt = this.options[this.selectedIndex];
    document.getElementById('username').value = opt.getAttribute('data-user') || '';
    document.getElementById('database').value = opt.getAttribute('data-db') || '';
});
</script>
</body>
</html>
