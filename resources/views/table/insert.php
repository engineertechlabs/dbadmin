<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var string $csrfToken */
/** @var array $ctx */
/** @var array $structure */
/** @var array|null $copyRow */
/** @var int $rowCount */
/** @var string $driverName */

$qBase = [
    'server' => $ctx['serverId'],
    'db' => $ctx['database'],
    'schema' => $ctx['schema'],
    'table' => $ctx['table'],
];
?>
<div class="d-flex justify-content-between align-items-center mb-2">
    <span class="fw-bold"><?= $copyRow !== null ? 'Copy row into ' : 'Insert into ' ?><?= $e($ctx['table']) ?></span>
    <?php if ($copyRow === null): ?>
        <form method="get" action="<?= $e($baseUrl) ?>/table/insert" class="d-flex gap-1 align-items-center">
            <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
            <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
            <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
            <input type="hidden" name="table" value="<?= $e($ctx['table']) ?>">
            <label class="small mb-0">Rows:</label>
            <select name="rows" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                <?php foreach ([1, 2, 3, 5] as $rc): ?>
                    <option value="<?= $rc ?>" <?= $rowCount === $rc ? 'selected' : '' ?>><?= $rc ?></option>
                <?php endforeach; ?>
            </select>
        </form>
    <?php endif; ?>
</div>

<form method="post" action="<?= $e($baseUrl) ?>/table/insert">
    <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
    <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
    <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
    <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
    <input type="hidden" name="table" value="<?= $e($ctx['table']) ?>">

    <?php for ($r = 0; $r < $rowCount; $r++): ?>
        <fieldset class="pma-fieldset mb-3">
            <legend>
                <label class="mb-0">
                    <input type="checkbox" name="rows[<?= $r ?>][enabled]" value="1" <?= $r === 0 ? 'checked' : '' ?>>
                    Row #<?= $r + 1 ?>
                </label>
            </legend>
            <div class="p-2">
                <table class="table table-striped table-sm w-auto mb-0 align-middle">
                    <thead>
                    <tr>
                        <th>Column</th>
                        <th>Type</th>
                        <th>Function</th>
                        <th>Null</th>
                        <th>Ignore / Default</th>
                        <th>Value</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($structure as $col): ?>
                        <?php
                        $cn = (string) $col['name'];
                        $fullType = strtolower((string) ($col['full_type'] ?? ''));
                        $dataType = strtolower((string) ($col['data_type'] ?? ''));
                        $auto = !empty($col['is_auto_increment']);
                        $generated = !empty($col['generated_mode']);

                        $prefill = '';
                        $prefillNull = false;
                        $skipDefault = ($auto || $generated);
                        if ($copyRow !== null && array_key_exists($cn, $copyRow) && !$auto && !$generated) {
                            if ($copyRow[$cn] === null) {
                                $prefillNull = true;
                            } else {
                                $prefill = (string) $copyRow[$cn];
                            }
                        }

                        $enumOpts = null;
                        if (str_starts_with($fullType, 'enum(')) {
                            if (preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", $fullType, $em)) {
                                $enumOpts = array_map(static fn (string $s): string => str_replace("\\'", "'", $s), $em[1]);
                            }
                        }
                        ?>
                        <tr>
                            <th><?= $e($cn) ?></th>
                            <td class="text-nowrap"><code><?= $e($col['full_type']) ?></code></td>
                            <td>
                                <?php if (!$generated): ?>
                                    <select name="rows[<?= $r ?>][funcs][<?= $e($cn) ?>]" class="form-select form-select-sm">
                                        <option value="">--</option>
                                        <option value="NOW">NOW()</option>
                                        <option value="CURDATE">CURDATE()</option>
                                        <option value="CURTIME">CURTIME()</option>
                                        <option value="UUID">UUID()</option>
                                        <option value="MD5">MD5()</option>
                                        <option value="SHA256">SHA256()</option>
                                        <option value="LOWER">LOWER()</option>
                                        <option value="UPPER">UPPER()</option>
                                    </select>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <?php if (!empty($col['is_nullable']) && !$generated): ?>
                                    <input type="checkbox" name="rows[<?= $r ?>][is_null][<?= $e($cn) ?>]" value="1" <?= $prefillNull ? 'checked' : '' ?>>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <?php if ($generated): ?>
                                    <span class="text-muted small">Generated</span>
                                    <input type="hidden" name="rows[<?= $r ?>][skip_field][<?= $e($cn) ?>]" value="1">
                                <?php else: ?>
                                    <input type="checkbox" name="rows[<?= $r ?>][skip_field][<?= $e($cn) ?>]" value="1" <?= $skipDefault ? 'checked' : '' ?>>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($generated): ?>
                                    <input type="text" class="form-control form-control-sm" disabled value="(generated)">
                                <?php elseif ($enumOpts !== null): ?>
                                    <select name="rows[<?= $r ?>][fields][<?= $e($cn) ?>]" class="form-select form-select-sm">
                                        <?php foreach ($enumOpts as $opt): ?>
                                            <option value="<?= $e($opt) ?>" <?= $prefill === $opt ? 'selected' : '' ?>><?= $e($opt) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php elseif ($dataType === 'bool' || $dataType === 'boolean'): ?>
                                    <select name="rows[<?= $r ?>][fields][<?= $e($cn) ?>]" class="form-select form-select-sm">
                                        <option value="true" <?= $prefill === '1' || $prefill === 't' || $prefill === 'true' ? 'selected' : '' ?>>true</option>
                                        <option value="false" <?= $prefill === '0' || $prefill === 'f' || $prefill === 'false' ? 'selected' : '' ?>>false</option>
                                    </select>
                                <?php elseif (str_contains($dataType, 'text') || str_contains($dataType, 'json')): ?>
                                    <textarea name="rows[<?= $r ?>][fields][<?= $e($cn) ?>]" rows="2" class="form-control form-control-sm"
                                              placeholder="<?= $col['column_default'] !== null ? 'Default: ' . $e($col['column_default']) : '' ?>"><?= $e($prefill) ?></textarea>
                                <?php else: ?>
                                    <input type="text" name="rows[<?= $r ?>][fields][<?= $e($cn) ?>]" class="form-control form-control-sm"
                                           value="<?= $e($prefill) ?>"
                                           placeholder="<?= $auto ? '(auto)' : ($col['column_default'] !== null ? 'Default: ' . $e($col['column_default']) : '') ?>">
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </fieldset>
    <?php endfor; ?>

    <div class="d-flex gap-2">
        <button type="submit" class="btn btn-sm btn-primary">Go</button>
        <button type="reset" class="btn btn-sm btn-secondary">Reset</button>
    </div>
</form>
