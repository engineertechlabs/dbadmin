<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var array $ctx */
/** @var array $entries */
?>
<h2 class="h6 fw-bold mb-2"><img src="<?= $e($baseUrl) ?>/assets/img/eye.png" alt="" class="icon"> Structure &amp; Change Tracking (<?= $e($ctx['database']) ?>)</h2>

<div class="alert alert-primary py-1 px-2 mb-2 small">
    Note: Unified DB Admin does not require phpMyAdmin's <code>pma__tracking</code> configuration storage tables. Below are structural/DDL and import/export audit events recorded by the application for this database.
</div>

<table class="table table-striped table-sm w-100 data">
    <thead><tr><th>Audit Log Entry</th></tr></thead>
    <tbody>
    <?php if (empty($entries)): ?>
        <tr><td class="text-muted">No tracked structural changes recorded yet for this database.</td></tr>
    <?php else: ?>
        <?php foreach ($entries as $line): ?>
            <tr><td class="font-monospace small"><?= $e($line) ?></td></tr>
        <?php endforeach; ?>
    <?php endif; ?>
    </tbody>
</table>
