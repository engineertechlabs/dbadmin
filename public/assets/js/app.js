/* Unified DB Admin interactive behaviors matching phpMyAdmin 5.2.3 */
(function ($) {
    'use strict';

    $(function () {
        var rawBase = $('body').attr('data-base-url');
        var baseUrl = (rawBase !== undefined && rawBase !== null) ? rawBase : '/dbadmin';

        // Sidebar collapse toggle (desktop + mobile drawer)
        function syncCollapserArrow() {
            if (window.innerWidth <= 768) {
                $('#pma_navigation_collapser').text($('body').hasClass('nav-open-mobile') ? '←' : '→');
            } else {
                $('#pma_navigation_collapser').text($('body').hasClass('nav-collapsed') ? '→' : '←');
            }
        }
        syncCollapserArrow();
        $('#pma_navigation_collapser').on('click', function () {
            if (window.innerWidth <= 768) {
                $('body').toggleClass('nav-open-mobile');
            } else {
                $('body').toggleClass('nav-collapsed');
            }
            syncCollapserArrow();
        });
        $(window).on('resize', syncCollapserArrow);

        // Sidebar drag resizer
        var isResizing = false;
        $('#pma_navigation_resizer').on('mousedown', function (e) {
            e.preventDefault();
            isResizing = true;
        });
        $(document).on('mousemove', function (e) {
            if (!isResizing) return;
            var w = Math.max(180, Math.min(480, e.clientX));
            $('#pma_navigation').css('width', w + 'px');
            $('#pma_navigation_resizer, #pma_navigation_collapser').css('left', w + 'px');
            $('body').css('margin-left', w + 'px');
        }).on('mouseup', function () {
            isResizing = false;
        });

        // Navigation tree expand/collapse with dynamic AJAX child loading
        $(document).on('click', '.uda-tree-toggle', function (e) {
            e.preventDefault();
            var $toggle = $(this);
            var $li = $toggle.closest('li');
            var $sub = $li.children('div.list_container');
            var $img = $toggle.find('img');

            if ($sub.length) {
                $sub.toggle();
                var isOpen = $sub.is(':visible');
                $img.attr('src', baseUrl + '/assets/img/' + (isOpen ? 'b_minus.png' : 'b_plus.png'));
                return;
            }

            var srv = $toggle.data('server');
            var db = $toggle.data('db');
            var schema = $toggle.data('schema') || '';
            if (!srv || !db) return;

            $img.attr('src', baseUrl + '/assets/img/ajax_clock_small.gif');
            $.getJSON(baseUrl + '/nav/children', { server: srv, db: db, schema: schema }, function (res) {
                if (res && res.ok && res.html) {
                    $li.append($('<div class="list_container"></div>').html(res.html));
                    $img.attr('src', baseUrl + '/assets/img/b_minus.png');
                } else {
                    $img.attr('src', baseUrl + '/assets/img/b_plus.png');
                }
            }).fail(function () {
                $img.attr('src', baseUrl + '/assets/img/b_plus.png');
            });
        });

        // Fast filter in navigation tree
        var filterTimer = null;
        $('#uda_nav_filter').on('input', function () {
            var q = $(this).val().toLowerCase().trim();
            clearTimeout(filterTimer);
            filterTimer = setTimeout(function () {
                if (q === '') {
                    $('#pma_navigation_tree_content li.uda-leaf').show();
                    return;
                }
                $('#pma_navigation_tree_content li.uda-leaf').each(function () {
                    var txt = $(this).text().toLowerCase();
                    $(this).toggle(txt.indexOf(q) !== -1);
                });
            }, 100);
        });

        $('#uda_nav_filter_clear').on('click', function () {
            $('#uda_nav_filter').val('').trigger('input');
        });

        // Refresh navigation tree via AJAX
        $('#pma_navigation_reload').on('click', function (e) {
            e.preventDefault();
            var params = new URLSearchParams(window.location.search);
            $('.throbber').css({ visibility: 'visible', display: 'inline-block' });
            $.getJSON(baseUrl + '/nav/tree?' + params.toString(), function (res) {
                if (res && res.ok && res.html) {
                    $('#pma_navigation_tree_content').html(res.html);
                }
            }).always(function () {
                $('.throbber').css({ visibility: 'hidden', display: 'none' });
            });
        });

        // Context menu for tables and databases
        var $ctxMenu = $('<div class="uda-context-menu"></div>').appendTo('body');
        $(document).on('contextmenu', '.uda-ctx-target', function (e) {
            e.preventDefault();
            var items = $(this).data('ctx-items');
            if (!items || !items.length) return;
            $ctxMenu.empty();
            items.forEach(function (item) {
                $ctxMenu.append($('<a></a>').attr('href', item.href).text(item.label));
            });
            $ctxMenu.css({ top: e.clientY + 'px', left: e.clientX + 'px' }).show();
        });
        $(document).on('click', function () {
            $ctxMenu.hide();
        });

        // Initialize CodeMirror on SQL editor textarea with server-backed autocomplete hints
        var sqlTextarea = document.getElementById('sql_editor_textarea');
        if (sqlTextarea && typeof CodeMirror !== 'undefined') {
            var $ta = $(sqlTextarea);
            var mode = $ta.data('driver') === 'pgsql' ? 'text/x-pgsql' : 'text/x-mariadb';
            window.udaCodeMirror = CodeMirror.fromTextArea(sqlTextarea, {
                mode: mode,
                lineNumbers: true,
                matchBrackets: true,
                indentWithTabs: false,
                tabSize: 2,
                hintOptions: { tables: {} },
                extraKeys: {
                    'Ctrl-Space': 'autocomplete',
                    'Ctrl-Enter': function () {
                        $('#sql_query_form').submit();
                    }
                }
            });

            var hDb = $ta.data('db');
            window.udaHintsTables = {};
            if (hDb) {
                $.getJSON(baseUrl + '/sql/hints', {
                    server: $ta.data('server'),
                    db: hDb,
                    schema: $ta.data('schema') || ''
                }, function (res) {
                    if (res && res.tables) {
                        window.udaHintsTables = res.tables;
                        if (window.udaCodeMirror) {
                            window.udaCodeMirror.setOption('hintOptions', { tables: res.tables });
                        }
                    }
                });
            }
        }

        // Format SQL button (preserves string literals and comments)
        $(document).on('click', '.uda-sql-format', function () {
            var sql = window.udaCodeMirror ? window.udaCodeMirror.getValue() : $('#sql_editor_textarea').val();
            var tokens = sql.match(/('(?:[^'\\]|\\.)*'|"(?:[^"\\]|\\.)*"|--[^\n]*|\/\*[\s\S]*?\*\/|[^'"/-]+|.)/g) || [];
            var kwRe = /\b(SELECT|FROM|WHERE|GROUP BY|HAVING|ORDER BY|LIMIT|OFFSET|INNER JOIN|LEFT JOIN|RIGHT JOIN|JOIN|ON|INSERT INTO|VALUES|UPDATE|SET|DELETE FROM|UNION ALL|UNION)\b/gi;
            var formatted = tokens.map(function (tok) {
                if (tok.charAt(0) === "'" || tok.charAt(0) === '"' || tok.indexOf('--') === 0 || tok.indexOf('/*') === 0) {
                    return tok;
                }
                return tok.replace(/\s+/g, ' ').replace(kwRe, function (m) {
                    return '\n' + m.toUpperCase();
                });
            }).join('').trim();

            if (window.udaCodeMirror) {
                window.udaCodeMirror.setValue(formatted);
            } else {
                $('#sql_editor_textarea').val(formatted);
            }
        });

        // Editor height selector (presets + custom pixel input, persisted in localStorage)
        function applyEditorHeight(px, modeToSave) {
            var h = Math.max(120, Math.min(1200, parseInt(px, 10) || 380));
            if (window.udaCodeMirror) {
                window.udaCodeMirror.setSize(null, h);
            }
            $('.uda-sql-columns-list').css('max-height', h + 'px');
            if (modeToSave) {
                try {
                    window.localStorage.setItem('uda_sql_editor_height_mode', modeToSave);
                    window.localStorage.setItem('uda_sql_editor_height_px', String(h));
                } catch (e) {}
            }
        }
        (function restoreSavedEditorHeight() {
            var $sel = $('#uda_sql_height');
            if (!$sel.length) return;
            try {
                var savedMode = window.localStorage.getItem('uda_sql_editor_height_mode');
                var savedPx = parseInt(window.localStorage.getItem('uda_sql_editor_height_px') || '', 10);
                if (!savedMode) return;
                if (savedMode === 'custom') {
                    var customH = (!isNaN(savedPx) && savedPx >= 120) ? Math.max(120, Math.min(1200, savedPx)) : 380;
                    $sel.val('custom');
                    $('#uda_sql_height_custom').val(customH).show();
                    applyEditorHeight(customH);
                } else if ($sel.find('option[value="' + savedMode + '"]').length) {
                    $sel.val(savedMode);
                    $('#uda_sql_height_custom').hide();
                    applyEditorHeight(parseInt(savedMode, 10) || 380);
                }
            } catch (e) {}
        })();
        $('#uda_sql_height').on('change', function () {
            var val = $(this).val();
            var $custom = $('#uda_sql_height_custom');
            if (val === 'custom') {
                $custom.show().focus().select();
                var customPx = parseInt($custom.val(), 10) || 380;
                applyEditorHeight(customPx, 'custom');
                return;
            }
            $custom.hide();
            applyEditorHeight(val, String(val));
        });
        $('#uda_sql_height_custom').on('input change', function () {
            var raw = parseInt($(this).val(), 10);
            if (!isNaN(raw) && raw >= 120) {
                applyEditorHeight(raw, 'custom');
            }
        });

        // Find & Replace in SQL editor
        $('#btn_sql_replace_one').on('click', function () {
            var find = $('#uda_sql_find').val();
            var rep = $('#uda_sql_replace').val();
            if (!find) return;
            var sql = window.udaCodeMirror ? window.udaCodeMirror.getValue() : $('#sql_editor_textarea').val();
            var updated = sql.replace(find, rep);
            if (window.udaCodeMirror) window.udaCodeMirror.setValue(updated);
            else $('#sql_editor_textarea').val(updated);
        });

        $('#btn_sql_replace_all').on('click', function () {
            var find = $('#uda_sql_find').val();
            var rep = $('#uda_sql_replace').val();
            if (!find) return;
            var sql = window.udaCodeMirror ? window.udaCodeMirror.getValue() : $('#sql_editor_textarea').val();
            var updated = sql.split(find).join(rep);
            if (window.udaCodeMirror) window.udaCodeMirror.setValue(updated);
            else $('#sql_editor_textarea').val(updated);
        });

        // Sync editor content when saving a query
        $('#uda_save_query_form').on('submit', function () {
            var sql = window.udaCodeMirror ? window.udaCodeMirror.getValue() : $('#sql_editor_textarea').val();
            $('#uda_save_sql_input').val(sql);
        });

        // Copy SQL editor content
        $(document).on('click', '.uda-sql-copy', function () {
            var sql = window.udaCodeMirror ? window.udaCodeMirror.getValue() : $('#sql_editor_textarea').val();
            navigator.clipboard.writeText(sql).then(function () {
                alert('SQL copied to clipboard.');
            });
        });

        // Helper for SQL Assistant feedback banner & phpMyAdmin-style Columns/Templates
        var prevAssistSql = null;
        function getEditorSql() {
            return window.udaCodeMirror ? window.udaCodeMirror.getValue() : ($('#sql_editor_textarea').val() || '');
        }
        function setEditorSql(val) {
            if (window.udaCodeMirror) {
                window.udaCodeMirror.setValue(val);
                window.udaCodeMirror.focus();
            } else {
                $('#sql_editor_textarea').val(val);
            }
        }
        function insertAtCursor(text) {
            if (window.udaCodeMirror) {
                var doc = window.udaCodeMirror.getDoc();
                doc.replaceSelection(text);
                window.udaCodeMirror.focus();
            } else {
                var ta = document.getElementById('sql_editor_textarea');
                if (!ta) return;
                var start = ta.selectionStart || 0;
                var end = ta.selectionEnd || 0;
                ta.value = ta.value.slice(0, start) + text + ta.value.slice(end);
                ta.selectionStart = ta.selectionEnd = start + text.length;
                ta.focus();
            }
        }
        function quoteIdent(name, driver) {
            if (driver === 'pgsql') {
                return '"' + String(name).replace(/"/g, '""') + '"';
            }
            return '`' + String(name).replace(/`/g, '``') + '`';
        }
        function getActiveTableAndCols() {
            var $ta = $('#sql_editor_textarea');
            var tbl = $('#uda_sql_col_table').val() || $ta.data('table') || '';
            var cols = [];
            $('#uda_sql_columns_list .uda-sql-col-item').each(function () {
                var c = $(this).data('col');
                if (c) cols.push(String(c));
            });
            return { table: tbl, cols: cols };
        }

        // Click column on right panel to insert quoted identifier at cursor
        $(document).on('click', '.uda-sql-col-item', function () {
            var col = $(this).data('col');
            if (!col) return;
            var driver = $('#sql_editor_textarea').data('driver') || 'mariadb';
            insertAtCursor(quoteIdent(col, driver));
        });

        // Switch table in right-side Columns panel
        $('#uda_sql_col_table').on('change', function () {
            var tbl = $(this).val() || '';
            var $list = $('#uda_sql_columns_list').empty();
            $('#uda_sql_active_tbl_label').text(tbl ? ('Table: ' + tbl) : 'Generic / selected table');

            if (!tbl) {
                $list.append('<div class="p-2 text-muted small">Choose a table above to list its columns.</div>');
                return;
            }
            var renderCols = function (cols) {
                $list.empty();
                if (!cols || !cols.length) {
                    $list.append('<div class="p-2 text-muted small">No columns found.</div>');
                    return;
                }
                cols.forEach(function (c) {
                    var $btn = $('<button type="button" class="uda-sql-col-item"></button>')
                        .attr('data-col', c)
                        .attr('title', 'Click to insert ' + c);
                    $btn.append($('<span class="uda-sql-col-name"></span>').text('« ' + c));
                    $list.append($btn);
                });
            };

            if (window.udaHintsTables && window.udaHintsTables[tbl]) {
                renderCols(window.udaHintsTables[tbl]);
                return;
            }
            var $ta = $('#sql_editor_textarea');
            $list.append('<div class="p-2 text-muted small">Loading columns...</div>');
            $.getJSON(baseUrl + '/sql/hints', {
                server: $ta.data('server'),
                db: $ta.data('db'),
                schema: $ta.data('schema') || ''
            }, function (res) {
                if (res && res.tables) {
                    window.udaHintsTables = res.tables;
                    renderCols(res.tables[tbl] || []);
                } else {
                    $list.html('<div class="p-2 text-muted small">Unable to load columns.</div>');
                }
            });
        });

        // phpMyAdmin-style SQL query template buttons (SELECT *, SELECT, INSERT, UPDATE, DELETE, COUNT(*))
        $(document).on('click', '.uda-sql-template-btn', function () {
            var tpl = $(this).data('template');
            var $ta = $('#sql_editor_textarea');
            var driver = $ta.data('driver') || 'mariadb';
            var schema = $ta.data('schema') || 'public';
            var info = getActiveTableAndCols();
            var tblName = info.table || 'table_name';
            var qTbl = driver === 'pgsql'
                ? quoteIdent(schema, 'pgsql') + '.' + quoteIdent(tblName, 'pgsql')
                : quoteIdent(tblName, 'mariadb');
            var cols = info.cols.length ? info.cols : ['col1', 'col2'];
            var qCols = cols.map(function (c) { return quoteIdent(c, driver); });
            var whereTrue = driver === 'pgsql' ? 'true' : '1';
            var whereFalse = driver === 'pgsql' ? 'false' : '0';
            var sqlOut = '';

            if (tpl === 'select_star') {
                sqlOut = 'SELECT * FROM ' + qTbl + ' WHERE ' + whereTrue + ';';
            } else if (tpl === 'select') {
                sqlOut = 'SELECT ' + qCols.join(', ') + ' FROM ' + qTbl + ' WHERE ' + whereTrue + ';';
            } else if (tpl === 'insert') {
                var vals = cols.map(function (c, idx) { return '[value-' + (idx + 1) + ']'; });
                sqlOut = 'INSERT INTO ' + qTbl + ' (' + qCols.join(', ') + ') VALUES (' + vals.join(', ') + ');';
            } else if (tpl === 'update') {
                var sets = qCols.map(function (qc, idx) { return qc + ' = [value-' + (idx + 1) + ']'; });
                sqlOut = 'UPDATE ' + qTbl + ' SET ' + sets.join(', ') + ' WHERE ' + whereTrue + ';';
            } else if (tpl === 'delete') {
                sqlOut = 'DELETE FROM ' + qTbl + ' WHERE ' + whereFalse + ';';
            } else if (tpl === 'count') {
                sqlOut = 'SELECT COUNT(*) AS total FROM ' + qTbl + ';';
            }

            if (sqlOut) {
                setEditorSql(sqlOut);
            }
        });
        function showAssistantBanner(kind, title, items, warnings, canUndo) {
            var $banner = $('#uda_sql_assistant_banner');
            $banner.removeClass('uda-sql-feedback-info uda-sql-feedback-success uda-sql-feedback-error')
                .addClass('uda-sql-feedback-' + kind);
            $('#uda_sql_assistant_title').text(title);
            $('#btn_sql_undo_assist').toggle(!!canUndo);
            var $body = $('#uda_sql_assistant_body').empty();
            if (items && items.length) {
                var $ul = $('<ul class="mb-1 ps-3 small"></ul>');
                items.forEach(function (txt) {
                    $ul.append($('<li></li>').text(txt));
                });
                $body.append($ul);
            }
            if (warnings && warnings.length) {
                var $w = $('<div class="small text-warning-emphasis mt-1"></div>');
                warnings.forEach(function (txt) {
                    $w.append($('<div></div>').text('Warning: ' + txt));
                });
                $body.append($w);
            }
            $banner.show();
        }

        $('#btn_sql_dismiss_assist').on('click', function () {
            $('#uda_sql_assistant_banner').hide();
        });

        $('#btn_sql_undo_assist').on('click', function () {
            if (prevAssistSql !== null) {
                setEditorSql(prevAssistSql);
                prevAssistSql = null;
                $('#uda_sql_assistant_banner').hide();
            }
        });

        // Auto Correct SQL button (dialect + schema aware)
        $(document).on('click', '.uda-sql-autocorrect', function () {
            var $btns = $('.uda-sql-autocorrect');
            var $ta = $('#sql_editor_textarea');
            var sql = getEditorSql();
            var csrf = $(this).data('csrf') || '';
            var origText = $(this).text();
            $btns.prop('disabled', true).text('Checking...');

            $.ajax({
                url: baseUrl + '/sql/autocorrect',
                method: 'POST',
                headers: { 'X-CSRF-Token': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                data: {
                    _csrf: csrf,
                    server: $ta.data('server') || '',
                    db: $ta.data('db') || '',
                    schema: $ta.data('schema') || '',
                    sql: sql
                }
            }).done(function (res) {
                if (!res || !res.ok) {
                    showAssistantBanner('error', 'Auto Correct Failed', [(res && res.error) || 'Unable to analyze SQL.'], [], false);
                    return;
                }
                if (res.changed) {
                    prevAssistSql = sql;
                    setEditorSql(res.sql);
                    showAssistantBanner(
                        res.valid === false ? 'info' : 'success',
                        'Auto Correct applied (' + (res.driver === 'pgsql' ? 'PostgreSQL' : 'MariaDB/MySQL') + ')',
                        res.changes && res.changes.length ? res.changes : ['Query normalized for target server.'],
                        res.warnings || [],
                        true
                    );
                } else if (res.valid === false) {
                    showAssistantBanner(
                        'error',
                        'SQL Issue Detected (' + (res.driver === 'pgsql' ? 'PostgreSQL' : 'MariaDB/MySQL') + ')',
                        ['Could not automatically repair this query. See the engine error below:'],
                        res.warnings || [],
                        false
                    );
                } else {
                    showAssistantBanner(
                        'info',
                        'Auto Correct (' + (res.driver === 'pgsql' ? 'PostgreSQL' : 'MariaDB/MySQL') + ')',
                        ['No syntax or dialect issues found — query looks good.'],
                        res.warnings || [],
                        false
                    );
                }
            }).fail(function (xhr) {
                var err = (xhr.responseJSON && xhr.responseJSON.error) || 'Request failed.';
                showAssistantBanner('error', 'Auto Correct Error', [err], [], false);
            }).always(function () {
                $btns.prop('disabled', false).text(origText);
            });
        });

        // Fix the Query button inside SQL Error card
        $('#btn_sql_fix_error').on('click', function () {
            var $btn = $(this);
            var $ta = $('#sql_editor_textarea');
            var sql = getEditorSql();
            var errMsg = $btn.data('error') || $('#uda_sql_error_text').text() || '';
            var csrf = $btn.data('csrf') || '';
            var origText = $btn.text();
            $btn.prop('disabled', true).text('Fixing...');

            $.ajax({
                url: baseUrl + '/sql/fix',
                method: 'POST',
                headers: { 'X-CSRF-Token': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                data: {
                    _csrf: csrf,
                    server: $ta.data('server') || '',
                    db: $ta.data('db') || '',
                    schema: $ta.data('schema') || '',
                    sql: sql,
                    error: errMsg
                }
            }).done(function (res) {
                if (!res || !res.ok) {
                    showAssistantBanner('error', 'Fix Query Failed', [(res && res.error) || 'Unable to fix SQL.'], [], false);
                    return;
                }
                if (res.fixed) {
                    prevAssistSql = sql;
                    revealQueryBox();
                    setEditorSql(res.sql);
                    showAssistantBanner(
                        'success',
                        'Query Repaired — Click "Go (Run)" to execute',
                        res.changes && res.changes.length ? res.changes : [res.explanation],
                        res.warnings || [],
                        true
                    );
                    $('html, body').animate({ scrollTop: 0 }, 200);
                } else {
                    showAssistantBanner(
                        'info',
                        'Manual Review Needed',
                        [res.explanation || 'No automatic fix matched this error.'],
                        res.warnings || [],
                        false
                    );
                }
            }).fail(function (xhr) {
                var err = (xhr.responseJSON && xhr.responseJSON.error) || 'Request failed.';
                showAssistantBanner('error', 'Fix Query Error', [err], [], false);
            }).always(function () {
                $btns.prop('disabled', false).text(origText);
            });
        });

        // Query Output mode toggle (Full page | Half page) persisted in localStorage
        function getSavedOutputMode() {
            try {
                var m = window.localStorage.getItem('uda_sql_output_mode');
                return (m === 'half' || m === 'full') ? m : 'full';
            } catch (e) {
                return 'full';
            }
        }
        function revealQueryBox() {
            var $card = $('#uda_sql_workspace_card');
            if ($card.length && !$card.is(':visible')) {
                $card.show();
                if (window.udaCodeMirror) {
                    window.udaCodeMirror.refresh();
                }
            }
            $('.uda-btn-show-querybox').text('Hide query box');
        }
        function applyOutputMode(mode) {
            try {
                window.localStorage.setItem('uda_sql_output_mode', mode);
            } catch (e) {}
            $('.uda-output-opt').removeClass('active');
            $('.uda-output-opt[data-output-mode="' + mode + '"]').addClass('active');

            var $card = $('#uda_sql_workspace_card');
            var hasOutput = String($card.data('has-output')) === '1'
                && ($('#uda_sql_error_card').length > 0 || $('#uda_sql_results_section').length > 0);
            if (!hasOutput) {
                $card.show();
                $('.uda-btn-show-querybox').hide();
                if (window.udaCodeMirror) {
                    window.udaCodeMirror.refresh();
                }
                return;
            }
            if (mode === 'full') {
                $card.hide();
                $('.uda-btn-show-querybox').text('Show query box').show();
            } else {
                $card.show();
                $('.uda-btn-show-querybox').hide();
                if (window.udaCodeMirror) {
                    window.udaCodeMirror.refresh();
                }
            }
        }
        $(document).on('click', '.uda-output-opt', function () {
            var mode = $(this).data('output-mode') === 'half' ? 'half' : 'full';
            applyOutputMode(mode);
        });
        $(document).on('click', '.uda-btn-show-querybox', function () {
            var $card = $('#uda_sql_workspace_card');
            if ($card.is(':visible')) {
                $card.hide();
                $('.uda-btn-show-querybox').text('Show query box');
            } else {
                revealQueryBox();
                $('html, body').animate({ scrollTop: 0 }, 150);
            }
        });

        // Dismiss SQL error or executed query result cards
        $(document).on('click', '.uda-sql-close-btn', function () {
            var target = $(this).data('dismiss-target');
            if (target) {
                $(target).fadeOut(150, function () {
                    $(this).remove();
                    if ($('#uda_sql_error_card').length === 0 && $('#uda_sql_results_section').length === 0) {
                        $('#uda_sql_workspace_card').show();
                        $('.uda-btn-show-querybox').hide();
                        if (window.udaCodeMirror) {
                            window.udaCodeMirror.refresh();
                        }
                    }
                });
            }
        });

        // Copy SQL Error text
        $('#btn_sql_copy_error').on('click', function () {
            var txt = $('#uda_sql_error_text').text() || '';
            if (!txt) return;
            navigator.clipboard.writeText(txt).then(function () {
                $('#btn_sql_copy_error').text('Copied!');
                setTimeout(function () {
                    $('#btn_sql_copy_error').text('Copy Error');
                }, 1500);
            });
        });

        // SQL history run immediately
        $(document).on('click', '.uda-history-run', function (e) {
            e.preventDefault();
            var sql = $(this).data('sql') || '';
            if (window.udaCodeMirror) {
                window.udaCodeMirror.setValue(sql);
            } else {
                $('#sql_editor_textarea').val(sql);
            }
            $('#sql_query_form').submit();
        });

        // Quick SQL snippet buttons
        $(document).on('click', '.uda-sql-snippet', function () {
            var snippet = $(this).data('sql') || '';
            if (window.udaCodeMirror) {
                window.udaCodeMirror.setValue(snippet);
                window.udaCodeMirror.focus();
            } else {
                $('#sql_editor_textarea').val(snippet);
            }
        });

        // SQL history load
        $(document).on('click', '.uda-history-load', function (e) {
            e.preventDefault();
            var sql = $(this).data('sql') || '';
            if (typeof revealQueryBox === 'function') {
                revealQueryBox();
            }
            if (window.udaCodeMirror) {
                window.udaCodeMirror.setValue(sql);
                window.udaCodeMirror.focus();
            } else {
                $('#sql_editor_textarea').val(sql);
            }
            $('html, body').animate({ scrollTop: 0 }, 150);
        });

        // Copy SQL results table as TSV
        $(document).on('click', '.uda-copy-results', function () {
            var targetId = $(this).data('target');
            var table = document.getElementById(targetId);
            if (!table) return;
            var lines = [];
            $(table).find('tr').each(function () {
                var cells = [];
                $(this).find('th, td').each(function () {
                    cells.push($(this).text().trim());
                });
                lines.push(cells.join('\t'));
            });
            navigator.clipboard.writeText(lines.join('\n')).then(function () {
                alert('Results copied to clipboard.');
            });
        });

        // Destructive action confirmation
        $(document).on('submit', 'form[data-confirm]', function (e) {
            var msg = $(this).data('confirm');
            if (msg && !window.confirm(msg)) {
                e.preventDefault();
            }
        });

        // Browse row selection & bulk actions
        function updateSelectedCount() {
            var count = $('.uda-row-cb:checked').length;
            $('#uda_selected_count').text(count);
        }
        $(document).on('change', '#uda_check_all', function () {
            $('.uda-row-cb').prop('checked', $(this).is(':checked'));
            updateSelectedCount();
        });
        $(document).on('change', '.uda-row-cb', updateSelectedCount);

        $(document).on('click', '#uda_bulk_delete_btn', function (e) {
            var count = $('.uda-row-cb:checked').length;
            if (count === 0) {
                e.preventDefault();
                alert('Please select at least one row.');
                return;
            }
            if (!window.confirm('Delete ' + count + ' selected row(s)? This cannot be undone.')) {
                e.preventDefault();
            }
        });

        $(document).on('click', '.uda-single-delete', function () {
            var pk = $(this).data('pk');
            if (!pk) return;
            if (window.confirm('Delete this row? This cannot be undone.')) {
                $('#uda_single_delete_pk').val(typeof pk === 'string' ? pk : JSON.stringify(pk));
                $('#uda_single_delete_form').submit();
            }
        });
    });
})(jQuery);
