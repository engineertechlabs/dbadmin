<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var string $csrfToken */
/** @var array $ctx */
/** @var array $structure */
/** @var array $row */
/** @var string $pkJson */
?>
<fieldset class="pma-fieldset">
    <legend><img src="<?= $e($baseUrl) ?>/assets/img/b_edit.png" alt="" class="icon"> Edit row in <?= $e($ctx['table']) ?></legend>
    <form method="post" action="<?= $e($baseUrl) ?>/table/edit" class="p-2">
        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
        <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
        <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
        <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
        <input type="hidden" name="table" value="<?= $e($ctx['table']) ?>">
        <input type="hidden" name="pk" value="<?= $e($pkJson) ?>">

        <table class="table table-striped table-sm w-auto align-middle mb-2">
            <thead>
            <tr><th>Column</th><th>Type</th><th>Null</th><th>Value</th></tr>
            </thead>
            <tbody>
            <?php foreach ($structure as $col): ?>
                <?php
                $cn = (string) $col['name'];
                $val = $row[$cn] ?? null;
                $generated = !empty($col['generated_mode']);
                $dataType = strtolower((string) ($col['data_type'] ?? ''));
                ?>
                <tr>
                    <th><?= $e($cn) ?></th>
                    <td class="text-nowrap"><code><?= $e($col['full_type']) ?></code></td>
                    <td class="text-center">
                        <?php if (!empty($col['is_nullable']) && !$generated): ?>
                            <input type="checkbox" name="is_null[<?= $e($cn) ?>]" value="1" <?= $val === null ? 'checked' : '' ?>>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($generated): ?>
                            <input type="text" class="form-control form-control-sm" disabled value="<?= $e($val ?? '(generated)') ?>">
                        <?php elseif (str_contains($dataType, 'text') || str_contains($dataType, 'json')): ?>
                            <textarea name="fields[<?= $e($cn) ?>]" rows="2" class="form-control form-control-sm"><?= $e($val ?? '') ?></textarea>
                        <?php else: ?>
                            <input type="text" name="fields[<?= $e($cn) ?>]" class="form-control form-control-sm" value="<?= $e($val ?? '') ?>">
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-sm btn-primary">Go</button>
            <button type="reset" class="btn btn-sm btn-secondary">Reset</button>
            <a class="btn btn-sm btn-secondary" href="<?= $e($baseUrl . '/table/browse?' . http_build_query([
                'server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema'], 'table' => $ctx['table'],
            ])) ?>">Cancel</a>
        </div>
    </form>
</fieldset>
