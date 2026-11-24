/*
 * Student Attendance System: page helpers loaded on every page.
 *
 * 1. Table tools: every <table> gets a search box, ✅ checkbox filters for
 *    columns with a few repeated values (Status, Role, Course...) and
 *    A-Z / Z-A sorting by clicking a column header (↥ = A-Z, ↧ = Z-A).
 *    Add data-no-tools to a table to leave it alone.
 * 2. Live refresh: every 15 seconds the page is fetched in the background and
 *    any table (or element with data-live and an id) that changed is swapped
 *    in, keeping your search, filters and sort. Paused while you type or
 *    when the tab is hidden.
 * 3. AJAX forms: forms inside the page are sent with fetch() and only the
 *    main content is replaced, so the page doesn't flash or jump. Add
 *    data-no-ajax to a form to use a normal submit.
 */
(function () {
    'use strict';

    var REFRESH_MS = 15000;
    var main = document.querySelector('main.container');
    if (!main) return;

    // ---------------------------------------------------------------- utils
    function text(el) {
        return (el ? el.textContent : '').replace(/\s+/g, ' ').trim();
    }
    function firstLine(el) {
        // Value used for filters: the first line of the cell (e.g. the badge
        // text, not the hint under it).
        if (!el) return '';
        var badge = el.querySelector('.badge');
        if (badge) return text(badge);
        var strong = el.querySelector('strong');
        if (strong && text(strong)) return text(strong);
        return text(el).split(' (')[0];
    }
    var SKIP_HEADERS = /^(actions?|decision|manage|mc|details|note|lecturer's note|time)$/i;
    var MONTHS = /^(mon|tue|wed|thu|fri|sat|sun)?,?\s*\d{1,2}\s+[a-z]{3}\s+\d{4}/i;

    function sortKey(cell) {
        var t = text(cell);
        var num = t.replace(/[,%\s]/g, '');
        if (/^-?\d+(\.\d+)?$/.test(num)) return { n: parseFloat(num) };
        var m = t.match(/(\d+)\s*\/\s*(\d+)/);
        if (m && t.indexOf('/') < 6) return { n: parseInt(m[1], 10) };
        if (MONTHS.test(t)) {
            var d = Date.parse(t.replace(/^[a-z]{3},\s*/i, '').match(/\d{1,2}\s+[a-z]{3}\s+\d{4}/i)[0]);
            if (!isNaN(d)) return { n: d };
        }
        return { s: t.toLowerCase() };
    }
    function compare(a, b) {
        if (a.n !== undefined && b.n !== undefined) return a.n - b.n;
        var as = a.s !== undefined ? a.s : String(a.n), bs = b.s !== undefined ? b.s : String(b.n);
        return as.localeCompare(bs, undefined, { numeric: true, sensitivity: 'base' });
    }

    // ---------------------------------------------------------- table tools
    // State survives live refresh / AJAX swaps: keyed by page path + table index.
    var tableState = {};

    function tableKey(table, i) {
        return location.pathname + '#' + (table.id || i);
    }

    function headerRow(table) {
        for (var i = 0; i < table.rows.length; i++) {
            if (table.rows[i].querySelector('th')) return table.rows[i];
        }
        return null;
    }

    function dataRows(table, head) {
        var out = [];
        for (var i = 0; i < table.rows.length; i++) {
            var r = table.rows[i];
            if (r === head || r.parentNode.tagName === 'THEAD' || r.querySelector('th')) continue;
            if (r.cells.length === 1 && r.cells[0].colSpan > 1) continue; // "no records" row
            out.push(r);
        }
        return out;
    }

    function enhanceTable(table, idx) {
        if (table.hasAttribute('data-no-tools') || table.closest('[data-no-tools]')) return;
        if (table._serverHTML === undefined) table._serverHTML = table.innerHTML;
        var head = headerRow(table);
        if (!head) return;
        var rows = dataRows(table, head);
        if (rows.length < 2) return;

        var key = tableKey(table, idx);
        var st = tableState[key] || (tableState[key] = { q: '', off: {}, col: -1, dir: 0 });
        var body = rows[0].parentNode;

        // Remove a toolbar left from before a refresh.
        var prev = table.previousElementSibling;
        if (prev && prev.classList && prev.classList.contains('table-tools')) prev.remove();

        var bar = document.createElement('div');
        bar.className = 'table-tools';
        var search = document.createElement('input');
        search.type = 'search';
        search.placeholder = '🔍 Search this table...';
        search.value = st.q;
        search.setAttribute('aria-label', 'Search this table');
        bar.appendChild(search);

        var heads = Array.prototype.slice.call(head.cells);
        var filterCols = [];
        heads.forEach(function (th, c) {
            var label = text(th).replace(/[↥↧↕▲▼]/g, '').trim();
            if (!label || SKIP_HEADERS.test(label) || filterCols.length >= 3) return;
            var values = {};
            rows.forEach(function (r) {
                if (r.cells[c]) values[firstLine(r.cells[c])] = (values[firstLine(r.cells[c])] || 0) + 1;
            });
            var list = Object.keys(values).filter(function (v) { return v !== ''; }).sort();
            if (list.length >= 2 && list.length <= 6 && list.length < rows.length) {
                filterCols.push({ c: c, label: label, values: list });
            }
        });

        filterCols.forEach(function (f) {
            var group = document.createElement('fieldset');
            group.className = 'filter-group';
            var lg = document.createElement('legend');
            lg.textContent = f.label;
            group.appendChild(lg);
            var off = st.off[f.c] || (st.off[f.c] = {});
            f.values.forEach(function (v) {
                var lab = document.createElement('label');
                lab.className = 'filter-chip';
                var cb = document.createElement('input');
                cb.type = 'checkbox';
                cb.checked = !off[v];
                cb.addEventListener('change', function () {
                    if (cb.checked) delete off[v]; else off[v] = true;
                    apply();
                });
                lab.appendChild(cb);
                lab.appendChild(document.createTextNode(' ' + v));
                group.appendChild(lab);
            });
            bar.appendChild(group);
        });

        var count = document.createElement('span');
        count.className = 'table-count';
        bar.appendChild(count);
        table.parentNode.insertBefore(bar, table);

        // Sortable headers (not ones that already sort on the server).
        heads.forEach(function (th, c) {
            var label = text(th);
            if (!label || SKIP_HEADERS.test(label) || th.querySelector('a') || th.dataset.sortable === 'no') return;
            th.classList.add('sortable');
            th.setAttribute('tabindex', '0');
            th.setAttribute('title', 'Sort A-Z / Z-A');
            var arrow = th.querySelector('.sort-arrow');
            if (!arrow) {
                arrow = document.createElement('span');
                arrow.className = 'sort-arrow';
                th.appendChild(arrow);
            }
            function click() {
                if (st.col === c) st.dir = st.dir === 1 ? -1 : 1; else { st.col = c; st.dir = 1; }
                apply();
            }
            th.onclick = click;
            th.onkeydown = function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); click(); } };
        });

        search.addEventListener('input', function () { st.q = search.value; apply(); });

        function apply() {
            var q = st.q.toLowerCase().trim();
            var shown = 0;
            rows.forEach(function (r) {
                var ok = !q || text(r).toLowerCase().indexOf(q) !== -1;
                if (ok) {
                    filterCols.forEach(function (f) {
                        if (ok && st.off[f.c] && st.off[f.c][firstLine(r.cells[f.c])]) ok = false;
                    });
                }
                r.style.display = ok ? '' : 'none';
                if (ok) shown++;
            });
            if (st.col >= 0 && st.dir) {
                var sorted = rows.slice().sort(function (a, b) {
                    return st.dir * compare(sortKey(a.cells[st.col]), sortKey(b.cells[st.col]));
                });
                sorted.forEach(function (r) { body.appendChild(r); });
            }
            heads.forEach(function (th, c) {
                var a = th.querySelector('.sort-arrow');
                if (a) a.textContent = st.col === c ? (st.dir === 1 ? ' ↥' : ' ↧') : ' ↕';
                if (th.classList.contains('sortable')) {
                    th.setAttribute('aria-sort', st.col === c ? (st.dir === 1 ? 'ascending' : 'descending') : 'none');
                }
            });
            count.textContent = shown === rows.length ? rows.length + ' rows' : 'Showing ' + shown + ' of ' + rows.length;
        }
        apply();
    }

    function enhanceAll(root) {
        var tables = main.querySelectorAll('table');
        Array.prototype.forEach.call(tables, function (t, i) {
            if (!root || root.contains(t)) enhanceTable(t, i);
        });
    }

    // --------------------------------------------------------- live refresh
    var busy = false;
    var dirty = false;
    main.addEventListener('input', function (e) {
        if (!e.target.closest('.table-tools')) dirty = true;
    });

    function userIsBusy() {
        var a = document.activeElement;
        if (a && main.contains(a) && /^(INPUT|TEXTAREA|SELECT)$/.test(a.tagName) && !a.closest('.table-tools')) return true;
        if (document.querySelector('.user-menu.open, dialog[open]')) return true;
        return dirty || busy;
    }

    function liveRefresh() {
        if (document.hidden || userIsBusy() || main.hasAttribute('data-no-live')) return;
        var oldTables = main.querySelectorAll('table:not(#roster)');
        var lives = main.querySelectorAll('[data-live][id]');
        if (!oldTables.length && !lives.length) return;
        busy = true;
        fetch(location.href, { credentials: 'same-origin', cache: 'no-store', headers: { 'X-Requested-With': 'fetch' } })
            .then(function (res) {
                if (!res.ok || res.url.indexOf('login.php') !== -1) throw new Error('skip');
                return res.text();
            })
            .then(function (html) {
                if (dirty) return;
                var doc = new DOMParser().parseFromString(html, 'text/html');
                var newMain = doc.querySelector('main.container');
                if (!newMain) return;
                var newTables = newMain.querySelectorAll('table:not(#roster)');
                var changed = false;
                if (newTables.length === oldTables.length) {
                    Array.prototype.forEach.call(oldTables, function (t, i) {
                        var fresh = newTables[i];
                        var base = t._serverHTML !== undefined ? t._serverHTML : t.innerHTML;
                        if (base !== fresh.innerHTML) {
                            t.innerHTML = fresh.innerHTML;
                            t._serverHTML = fresh.innerHTML;
                            changed = true;
                        }
                    });
                }
                Array.prototype.forEach.call(lives, function (el) {
                    var fresh = newMain.querySelector('#' + CSS.escape(el.id));
                    if (fresh && fresh.innerHTML !== el.innerHTML) { el.innerHTML = fresh.innerHTML; changed = true; }
                });
                if (changed) {
                    enhanceAll();
                    flashUpdated();
                }
            })
            .catch(function () {})
            .then(function () { busy = false; });
    }

    var pill;
    function flashUpdated() {
        if (!pill) {
            pill = document.createElement('div');
            pill.className = 'live-pill';
            pill.setAttribute('role', 'status');
            document.body.appendChild(pill);
        }
        pill.textContent = '↻ Updated ' + new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
        pill.classList.add('show');
        clearTimeout(pill._t);
        pill._t = setTimeout(function () { pill.classList.remove('show'); }, 2500);
    }

    setInterval(liveRefresh, REFRESH_MS);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) liveRefresh(); });

    // ------------------------------------------------------------ AJAX forms
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (e.defaultPrevented || !main.contains(form) || form.hasAttribute('data-no-ajax')) return;
        if (form.target && form.target !== '_self') return;
        var method = (form.getAttribute('method') || 'get').toUpperCase();
        var action = new URL(form.getAttribute('action') || location.href, location.href);
        if (action.origin !== location.origin || (method !== 'GET' && method !== 'POST')) return;
        if (!window.fetch || !window.FormData || !window.DOMParser) return;
        // Pages with their own scripts (Add User, class page...) submit normally,
        // so error messages and the page's script both work.
        if (main.querySelector('script')) return;

        e.preventDefault();
        var submitter = e.submitter;
        var data;
        try { data = new FormData(form, submitter); } catch (err) {
            data = new FormData(form);
            if (submitter && submitter.name) data.append(submitter.name, submitter.value);
        }
        var url = action.href, opts = { method: method, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } };
        if (method === 'GET') {
            var u = new URL(action.href);
            u.search = new URLSearchParams(data).toString();
            url = u.href;
        } else {
            opts.body = data;
        }
        var buttons = form.querySelectorAll('button, input[type=submit]');
        Array.prototype.forEach.call(buttons, function (b) { b.disabled = true; });
        main.classList.add('is-loading');
        busy = true;

        fetch(url, opts).then(function (res) {
            var type = res.headers.get('Content-Type') || '';
            if (!res.ok || type.indexOf('text/html') === -1) throw new Error('not html');
            return res.text().then(function (html) { return { res: res, html: html }; });
        }).then(function (r) {
            var doc = new DOMParser().parseFromString(r.html, 'text/html');
            var newMain = doc.querySelector('main.container');
            var samePage = new URL(r.res.url).pathname === location.pathname;
            // Pages with their own scripts (QR code, roster) or another layout: load normally.
            if (!newMain || (!samePage && !doc.querySelector('nav.navbar'))) {
                location.href = r.res.url;
                return;
            }
            if (newMain.querySelector('script')) {
                // The answer page has its own script: show it as a full page.
                if (r.res.redirected) { location.href = r.res.url; return; }
                document.open(); document.write(r.html); document.close();
                return;
            }
            main.innerHTML = newMain.innerHTML;
            if (doc.title) document.title = doc.title;
            if (r.res.url !== location.href) {
                if (method === 'GET') history.pushState({ ajax: true }, '', r.res.url);
                else history.replaceState({ ajax: true }, '', r.res.url);
            }
            dirty = false;
            enhanceAll();
            var alert = main.querySelector('.alert');
            if (!samePage) window.scrollTo(0, 0);
            else if (alert) alert.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        }).catch(function () {
            // Anything unexpected: fall back to a normal form submit.
            if (submitter && submitter.name) {
                var h = document.createElement('input');
                h.type = 'hidden'; h.name = submitter.name; h.value = submitter.value;
                form.appendChild(h);
            }
            HTMLFormElement.prototype.submit.call(form);
        }).then(function () {
            main.classList.remove('is-loading');
            busy = false;
            Array.prototype.forEach.call(buttons, function (b) { b.disabled = false; });
        });
    });

    window.addEventListener('popstate', function () { location.reload(); });

    enhanceAll();
})();
