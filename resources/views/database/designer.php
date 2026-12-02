<?php
/** @var callable $e */
/** @var string $baseUrl */
/** @var string $csrfToken */
/** @var array $ctx */
/** @var array $graph */
/** @var array $savedPositions */
/** @var float $savedZoom */
/** @var int $savedPanX */
/** @var int $savedPanY */
/** @var string $driverName */

$tables = $graph['tables'] ?? [];
$relations = $graph['relations'] ?? [];
?>
<div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
    <h2 class="h6 fw-bold mb-0"><img src="<?= $e($baseUrl) ?>/assets/img/b_relations.png" alt="" class="icon"> Designer — <?= $e($ctx['database']) ?> (<?= count($tables) ?> tables, <?= count($relations) ?> relations)</h2>
    <div class="d-flex gap-1 align-items-center flex-wrap">
        <input type="search" id="uda_designer_search" class="form-control form-control-sm" style="width:140px;" placeholder="Filter tables...">
        <label class="small mb-0 me-1"><input type="checkbox" id="uda_designer_hide_unrelated"> Related only</label>
        <button type="button" id="uda_designer_auto" class="btn btn-sm btn-secondary py-0">Auto-layout</button>
        <button type="button" id="uda_designer_fit" class="btn btn-sm btn-secondary py-0">Fit</button>
        <button type="button" id="uda_designer_reset" class="btn btn-sm btn-secondary py-0">Reset</button>
        <button type="button" id="uda_designer_zoom_in" class="btn btn-sm btn-secondary py-0">+</button>
        <button type="button" id="uda_designer_zoom_out" class="btn btn-sm btn-secondary py-0">-</button>
        <button type="button" id="uda_designer_export_svg" class="btn btn-sm btn-secondary py-0">Export SVG</button>
        <button type="button" id="uda_designer_save" class="btn btn-sm btn-primary py-0">Save layout</button>
        <span id="uda_designer_status" class="small text-muted ms-1"></span>
    </div>
</div>

<div id="uda_designer_rel_info" class="alert alert-primary py-1 px-2 mb-2 small" style="display:none;"></div>

<div id="uda_designer_canvas" style="position:relative;width:100%;height:560px;overflow:auto;background:#fafafa;border:1px solid #aaa;">
    <svg id="uda_designer_svg" style="position:absolute;top:0;left:0;width:3000px;height:2200px;z-index:10;pointer-events:none;"></svg>
    <div id="uda_designer_nodes" style="position:relative;width:3000px;height:2200px;transform-origin:0 0;">
        <?php foreach ($tables as $idx => $tbl): ?>
            <?php
            $tName = (string) $tbl['name'];
            $pos = $savedPositions[$tName] ?? ['x' => 24 + ($idx % 4) * 260, 'y' => 24 + (int) floor($idx / 4) * 240];
            $sUrl = $baseUrl . '/table/structure?' . http_build_query([
                'server' => $ctx['serverId'], 'db' => $ctx['database'], 'schema' => $ctx['schema'], 'table' => $tName,
            ]);
            ?>
            <div class="uda-designer-box" data-table="<?= $e($tName) ?>"
                 style="position:absolute;left:<?= (int) $pos['x'] ?>px;top:<?= (int) $pos['y'] ?>px;width:225px;cursor:move;z-index:2;background:#fff;border:1px solid #999;box-shadow:1px 1px 4px rgba(0,0,0,0.12);">
                <div class="uda-designer-hdr d-flex justify-content-between align-items-center" style="background:linear-gradient(#fff,#dcdcdc);padding:3px 6px;font-weight:bold;border-bottom:1px solid #aaa;font-size:12px;">
                    <span>
                        <img src="<?= $e($baseUrl) ?>/assets/img/s_tbl.png" alt="" class="icon">
                        <a href="<?= $e($sUrl) ?>" title="Open Structure"><?= $e($tName) ?></a>
                    </span>
                    <button type="button" class="btn btn-link btn-sm p-0 text-dark uda-box-collapse" style="font-size:11px;text-decoration:none;">−</button>
                </div>
                <ul class="list-unstyled mb-0 p-1 small uda-box-cols" style="max-height:175px;overflow-y:auto;">
                    <?php foreach ($tbl['columns'] as $col): ?>
                        <li class="text-nowrap" data-col="<?= $e($col['name']) ?>">
                            <?php if (!empty($col['is_primary'])): ?>
                                <img src="<?= $e($baseUrl) ?>/assets/img/b_primary.png" alt="PK" title="Primary Key" class="icon">
                            <?php elseif (!empty($col['is_fk'])): ?>
                                <img src="<?= $e($baseUrl) ?>/assets/img/b_relations.png" alt="FK" title="Foreign Key" class="icon">
                            <?php endif; ?>
                            <strong><?= $e($col['name']) ?></strong>
                            <span class="text-muted"><?= $e($col['data_type']) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- Relationship Management (Foreign Keys) -->
<div class="row g-3 mt-2">
    <div class="col-md-6">
        <fieldset class="pma-fieldset">
            <legend>Foreign Key Relationships (<?= count($relations) ?>)</legend>
            <div class="p-2" style="max-height:240px;overflow-y:auto;">
                <?php if (empty($relations)): ?>
                    <p class="text-muted small mb-0">No foreign key constraints found.</p>
                <?php else: ?>
                    <table class="table table-striped table-sm w-100 mb-0">
                        <thead><tr><th>Constraint</th><th>From</th><th>To</th><th>Card.</th><th>Action</th></tr></thead>
                        <tbody>
                        <?php foreach ($relations as $rel): ?>
                            <tr>
                                <td><?= $e($rel['name']) ?></td>
                                <td><?= $e($rel['from_table'] . '.' . $rel['from_column']) ?></td>
                                <td><?= $e($rel['to_table'] . '.' . $rel['to_column']) ?></td>
                                <td><?= $e($rel['cardinality'] ?? 'N:1') ?></td>
                                <td>
                                    <form method="post" action="<?= $e($baseUrl) ?>/database/designer/fk/drop" class="d-inline"
                                          data-confirm="Drop foreign key '<?= $e($rel['name']) ?>' on '<?= $e($rel['from_table']) ?>'?">
                                        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                                        <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
                                        <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
                                        <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">
                                        <input type="hidden" name="src_table" value="<?= $e($rel['from_table']) ?>">
                                        <input type="hidden" name="fk_name" value="<?= $e($rel['name']) ?>">
                                        <button type="submit" class="btn btn-link btn-sm p-0 text-danger">Drop</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </fieldset>
    </div>

    <div class="col-md-6">
        <fieldset class="pma-fieldset">
            <legend>Create Foreign Key Relationship</legend>
            <form method="post" action="<?= $e($baseUrl) ?>/database/designer/fk/add" class="p-2"
                  data-confirm="Execute ALTER TABLE ADD FOREIGN KEY?">
                <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                <input type="hidden" name="server" value="<?= $e($ctx['serverId']) ?>">
                <input type="hidden" name="db" value="<?= $e($ctx['database']) ?>">
                <input type="hidden" name="schema" value="<?= $e($ctx['schema']) ?>">

                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label class="form-label small fw-bold">Source Table</label>
                        <select name="src_table" class="form-select form-select-sm" required>
                            <?php foreach ($tables as $t): ?>
                                <option value="<?= $e($t['name']) ?>"><?= $e($t['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-bold">Source Column</label>
                        <input type="text" name="src_column" class="form-control form-control-sm" placeholder="column_name" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-bold">Referenced Table</label>
                        <select name="ref_table" class="form-select form-select-sm" required>
                            <?php foreach ($tables as $t): ?>
                                <option value="<?= $e($t['name']) ?>"><?= $e($t['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-bold">Referenced Column</label>
                        <input type="text" name="ref_column" class="form-control form-control-sm" placeholder="id" required>
                    </div>
                    <div class="col-4">
                        <label class="form-label small">Constraint Name</label>
                        <input type="text" name="fk_name" class="form-control form-control-sm" placeholder="Optional">
                    </div>
                    <div class="col-4">
                        <label class="form-label small">ON UPDATE</label>
                        <select name="on_update" class="form-select form-select-sm">
                            <?php foreach (['NO ACTION', 'RESTRICT', 'CASCADE', 'SET NULL'] as $a): ?><option value="<?= $a ?>"><?= $a ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-4">
                        <label class="form-label small">ON DELETE</label>
                        <select name="on_delete" class="form-select form-select-sm">
                            <?php foreach (['NO ACTION', 'RESTRICT', 'CASCADE', 'SET NULL'] as $a): ?><option value="<?= $a ?>"><?= $a ?></option><?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <button type="submit" class="btn btn-sm btn-primary">Create Relationship</button>
            </form>
        </fieldset>
    </div>
</div>

<script>
(function () {
    var relations = <?= json_encode($relations, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP) ?>;
    var zoom = <?= json_encode((float) ($savedZoom ?? 1.0)) ?>;
    var canvas = document.getElementById('uda_designer_canvas');
    var nodesWrap = document.getElementById('uda_designer_nodes');
    var svg = document.getElementById('uda_designer_svg');
    var relInfo = document.getElementById('uda_designer_rel_info');

    nodesWrap.style.transform = 'scale(' + zoom + ')';
    canvas.scrollLeft = <?= (int) ($savedPanX ?? 0) ?>;
    canvas.scrollTop = <?= (int) ($savedPanY ?? 0) ?>;

    function findColRow(boxEl, colName) {
        var rows = boxEl.querySelectorAll('.uda-box-cols li[data-col]');
        for (var i = 0; i < rows.length; i++) {
            if (rows[i].getAttribute('data-col') === colName) return rows[i];
        }
        return null;
    }

    function getAnchorY(boxEl, colName) {
        var boxTop = parseInt(boxEl.style.top, 10) || 0;
        var ul = boxEl.querySelector('.uda-box-cols');
        if (!ul || ul.style.display === 'none') {
            return (boxTop + 14) * zoom;
        }
        var li = findColRow(boxEl, colName);
        if (!li) {
            return (boxTop + 14) * zoom;
        }
        var relY = li.offsetTop + li.offsetHeight / 2 - ul.scrollTop;
        if (ul.clientHeight > 0) {
            var minY = ul.offsetTop + 6;
            var maxY = ul.offsetTop + ul.clientHeight - 6;
            if (relY < minY) relY = minY;
            if (relY > maxY) relY = maxY;
        }
        return (boxTop + relY) * zoom;
    }

    function drawLines(highlightName) {
        while (svg.firstChild) svg.removeChild(svg.firstChild);
        relations.forEach(function (rel) {
            var fromEl = nodesWrap.querySelector('[data-table="' + rel.from_table + '"]');
            var toEl = nodesWrap.querySelector('[data-table="' + rel.to_table + '"]');
            if (!fromEl || !toEl || fromEl.style.display === 'none' || toEl.style.display === 'none') return;
            var fromLeft = parseInt(fromEl.style.left, 10) || 0;
            var toLeft = parseInt(toEl.style.left, 10) || 0;
            var fromW = fromEl.offsetWidth || 225;
            var toW = toEl.offsetWidth || 225;
            var x1, x2;
            if (fromEl === toEl) {
                x1 = (fromLeft + fromW) * zoom;
                x2 = (toLeft + toW) * zoom;
            } else if (fromLeft + fromW < toLeft) {
                x1 = (fromLeft + fromW) * zoom;
                x2 = toLeft * zoom;
            } else if (toLeft + toW < fromLeft) {
                x1 = fromLeft * zoom;
                x2 = (toLeft + toW) * zoom;
            } else if (fromLeft <= toLeft) {
                x1 = (fromLeft + fromW) * zoom;
                x2 = (toLeft + toW) * zoom;
            } else {
                x1 = fromLeft * zoom;
                x2 = toLeft * zoom;
            }
            var y1 = getAnchorY(fromEl, rel.from_column);
            var y2 = getAnchorY(toEl, rel.to_column);
            var isHighlighted = highlightName === rel.name;
            var strokeColor = isHighlighted ? '#dc3545' : '#235a81';
            var onSelectRel = function () {
                relInfo.style.display = 'block';
                relInfo.textContent = 'Constraint: ' + rel.name + ' | ' + rel.from_table + '.' + rel.from_column + ' -> ' + rel.to_table + '.' + rel.to_column + ' (' + (rel.cardinality || 'N:1') + ') | ON UPDATE ' + (rel.on_update || 'NO ACTION') + ' | ON DELETE ' + (rel.on_delete || 'NO ACTION');
                drawLines(rel.name);
            };
            var line = document.createElementNS('http://www.w3.org/2000/svg', 'line');
            line.setAttribute('x1', x1); line.setAttribute('y1', y1);
            line.setAttribute('x2', x2); line.setAttribute('y2', y2);
            line.setAttribute('stroke', strokeColor);
            line.setAttribute('stroke-width', isHighlighted ? '3' : '1.6');
            line.style.cursor = 'pointer';
            line.style.pointerEvents = 'stroke';
            line.addEventListener('click', onSelectRel);
            svg.appendChild(line);

            [[x1, y1], [x2, y2]].forEach(function (pt) {
                var dot = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
                dot.setAttribute('cx', pt[0]);
                dot.setAttribute('cy', pt[1]);
                dot.setAttribute('r', isHighlighted ? '5.5' : '4.5');
                dot.setAttribute('fill', strokeColor);
                dot.setAttribute('stroke', '#ffffff');
                dot.setAttribute('stroke-width', '1.5');
                dot.style.cursor = 'pointer';
                dot.style.pointerEvents = 'all';
                dot.addEventListener('click', onSelectRel);
                svg.appendChild(dot);
            });
        });
    }

    nodesWrap.addEventListener('scroll', function () { drawLines(); }, true);
    nodesWrap.addEventListener('click', function (e) {
        if (e.target && e.target.classList && e.target.classList.contains('uda-box-collapse')) {
            setTimeout(function () { drawLines(); }, 0);
        }
    });

    var activeBox = null, offX = 0, offY = 0;
    nodesWrap.addEventListener('mousedown', function (e) {
        if (e.target.closest('a, button')) return;
        var box = e.target.closest('.uda-designer-box');
        if (!box) return;
        activeBox = box;
        offX = e.clientX / zoom - parseInt(box.style.left, 10);
        offY = e.clientY / zoom - parseInt(box.style.top, 10);
    });
    document.addEventListener('mousemove', function (e) {
        if (!activeBox) return;
        activeBox.style.left = Math.max(0, Math.round(e.clientX / zoom - offX)) + 'px';
        activeBox.style.top = Math.max(0, Math.round(e.clientY / zoom - offY)) + 'px';
        drawLines();
    });
    document.addEventListener('mouseup', function () { activeBox = null; });

    // Collapse/expand table box
    nodesWrap.querySelectorAll('.uda-box-collapse').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var ul = this.closest('.uda-designer-box').querySelector('.uda-box-cols');
            var hidden = ul.style.display === 'none';
            ul.style.display = hidden ? '' : 'none';
            this.textContent = hidden ? '−' : '+';
        });
    });

    // Search & hide unrelated tables
    function applyFilter() {
        var q = document.getElementById('uda_designer_search').value.toLowerCase().trim();
        var relOnly = document.getElementById('uda_designer_hide_unrelated').checked;
        var relatedSet = {};
        relations.forEach(function (r) { relatedSet[r.from_table] = true; relatedSet[r.to_table] = true; });
        nodesWrap.querySelectorAll('.uda-designer-box').forEach(function (b) {
            var name = b.getAttribute('data-table');
            var show = (q === '' || name.toLowerCase().indexOf(q) !== -1) && (!relOnly || !!relatedSet[name]);
            b.style.display = show ? '' : 'none';
        });
        drawLines();
    }
    document.getElementById('uda_designer_search').addEventListener('input', applyFilter);
    document.getElementById('uda_designer_hide_unrelated').addEventListener('change', applyFilter);

    // Auto-layout (connected tables first, then grid)
    document.getElementById('uda_designer_auto').onclick = function () {
        var boxes = Array.prototype.slice.call(nodesWrap.querySelectorAll('.uda-designer-box'));
        var relSet = {};
        relations.forEach(function (r) { relSet[r.from_table] = true; relSet[r.to_table] = true; });
        boxes.sort(function (a, b) {
            var ar = relSet[a.getAttribute('data-table')] ? 0 : 1;
            var br = relSet[b.getAttribute('data-table')] ? 0 : 1;
            return ar - br;
        });
        boxes.forEach(function (b, idx) {
            b.style.left = (24 + (idx % 4) * 265) + 'px';
            b.style.top = (24 + Math.floor(idx / 4) * 245) + 'px';
        });
        drawLines();
    };

    document.getElementById('uda_designer_fit').onclick = function () { zoom = 0.8; nodesWrap.style.transform = 'scale(0.8)'; canvas.scrollLeft = 0; canvas.scrollTop = 0; drawLines(); };
    document.getElementById('uda_designer_reset').onclick = function () { zoom = 1.0; nodesWrap.style.transform = 'scale(1)'; document.getElementById('uda_designer_auto').click(); };
    document.getElementById('uda_designer_zoom_in').onclick = function () { zoom = Math.min(1.6, zoom + 0.1); nodesWrap.style.transform = 'scale(' + zoom + ')'; drawLines(); };
    document.getElementById('uda_designer_zoom_out').onclick = function () { zoom = Math.max(0.5, zoom - 0.1); nodesWrap.style.transform = 'scale(' + zoom + ')'; drawLines(); };

    // Export SVG
    document.getElementById('uda_designer_export_svg').onclick = function () {
        var serializer = new XMLSerializer();
        var svgStr = serializer.serializeToString(svg);
        var blob = new Blob([svgStr], { type: 'image/svg+xml;charset=utf-8' });
        var url = URL.createObjectURL(blob);
        var a = document.createElement('a');
        a.href = url;
        a.download = '<?= $e(preg_replace('/[^a-zA-Z0-9_-]/', '_', $ctx['database'])) ?>_relations.svg';
        a.click();
        URL.revokeObjectURL(url);
    };

    // Save layout
    document.getElementById('uda_designer_save').onclick = function () {
        var pos = {};
        nodesWrap.querySelectorAll('.uda-designer-box').forEach(function (b) {
            pos[b.getAttribute('data-table')] = { x: parseInt(b.style.left, 10), y: parseInt(b.style.top, 10) };
        });
        var fd = new FormData();
        fd.append('_csrf', '<?= $e($csrfToken) ?>');
        fd.append('server', '<?= $e($ctx['serverId']) ?>');
        fd.append('db', '<?= $e($ctx['database']) ?>');
        fd.append('schema', '<?= $e($ctx['schema']) ?>');
        fd.append('zoom', String(zoom));
        fd.append('pan_x', String(Math.round(canvas.scrollLeft)));
        fd.append('pan_y', String(Math.round(canvas.scrollTop)));
        fd.append('positions', JSON.stringify(pos));
        fetch('<?= $e($baseUrl) ?>/database/designer/save', { method: 'POST', body: fd })
            .then(r => r.json()).then(res => {
                document.getElementById('uda_designer_status').textContent = res.ok ? 'Layout saved.' : (res.error || 'Save failed.');
            });
    };
    drawLines();
})();
</script>
