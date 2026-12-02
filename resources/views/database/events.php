<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var string $csrfToken */
/** @var array $ctx */
/** @var array $events */
/** @var string $driverName */
?>
<h2 class="h6 fw-bold mb-2"><img src="<?= $e($baseUrl) ?>/assets/img/b_events.png" alt="" class="icon"> Events in <?= $e($ctx['database']) ?></h2>

<?php if ($driverName === 'pgsql'): ?>
    <div class="alert alert-primary">PostgreSQL does not provide a native MariaDB-style Event Scheduler.</div>
<?php else: ?>
    <table class="table table-striped table-sm w-100 data">
        <thead><tr><th>Name</th><th>Type</th><th>Schedule</th><th>Status</th><th>Definition</th><th>Action</th></tr></thead>
        <tbody>
        <?php if (empty($events)): ?>
            <tr><td colspan="6" class="text-muted">No events found.</td></tr>
        <?php else: ?>
            <?php foreach ($events as $ev): ?>
                <?php $isEnabled = strtoupper((string) ($ev['status'] ?? '')) === 'ENABLED'; ?>
                <tr>
                    <th><?= $e($ev['name']) ?></th>
                    <td><?= $e($ev['event_type']) ?></td>
                    <td><?= $e($ev['execute_at'] ?: ($ev['interval_value'] . ' ' . $ev['interval_field'])) ?></td>
                    <td><?= $e($ev['status']) ?></td>
                    <td><code><?= $e($ev['definition'] ?? '') ?></code></td>
                    <td class="d-flex gap-2">
                        <form method="post" action="<?= $e($baseUrl) ?>/database/events/toggle" class="d-inline">
                            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                            <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
                            <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
                            <input type="hidden" name="name" value="<?= $e($ev['name']) ?>">
                            <input type="hidden" name="enable" value="<?= $isEnabled ? '0' : '1' ?>">
                            <button type="submit" class="btn btn-link btn-sm p-0"><?= $isEnabled ? 'Disable' : 'Enable' ?></button>
                        </form>
                        <form method="post" action="<?= $e($baseUrl) ?>/database/events/drop" class="d-inline" data-confirm="Drop event '<?= $e($ev['name']) ?>'?">
                            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                            <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
                            <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
                            <input type="hidden" name="name" value="<?= $e($ev['name']) ?>">
                            <button type="submit" class="btn btn-link btn-sm p-0 text-danger">Drop</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
<?php endif; ?>
