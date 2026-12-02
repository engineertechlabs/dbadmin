/* Unified DB Admin interactive behaviors matching phpMyAdmin 5.2.3 */
(function ($) {
    'use strict';

    $(function () {
        var baseUrl = $('body').data('base-url') || '/dbadmin';

        // Sidebar collapse toggle
        $('#pma_navigation_collapser').on('click', function () {
            $('body').toggleClass('nav-collapsed');
            var collapsed = $('body').hasClass('nav-collapsed');
            $(this).text(collapsed ? '→' : '←');
        });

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
            if (hDb) {
                $.getJSON(baseUrl + '/sql/hints', {
                    server: $ta.data('server'),
                    db: hDb,
                    schema: $ta.data('schema') || ''
                }, function (res) {
                    if (res && res.tables && window.udaCodeMirror) {
                        window.udaCodeMirror.setOption('hintOptions', { tables: res.tables });
                    }
                });
            }
        }

        // Format SQL button (preserves string literals and comments)
        $('#btn_sql_format').on('click', function () {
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

        // Editor height selector
        $('#uda_sql_height').on('change', function () {
            var h = parseInt($(this).val(), 10) || 220;
            if (window.udaCodeMirror) {
                window.udaCodeMirror.setSize(null, h);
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
        $('#btn_sql_copy').on('click', function () {
            var sql = window.udaCodeMirror ? window.udaCodeMirror.getValue() : $('#sql_editor_textarea').val();
            navigator.clipboard.writeText(sql).then(function () {
                alert('SQL copied to clipboard.');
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
            if (window.udaCodeMirror) {
                window.udaCodeMirror.setValue(sql);
                window.udaCodeMirror.focus();
            } else {
                $('#sql_editor_textarea').val(sql);
            }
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
