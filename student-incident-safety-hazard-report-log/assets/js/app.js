/* Shared front-end behaviour: sidebar, validation, modals, filters */
(function () {
    'use strict';

    /* ---- Modals live directly under <body> ----
       The page layer (.main) is its own stacking context so it can step back for the Reveal menu; a modal left inside it
       would sit underneath Bootstrap's backdrop. Moving them out keeps every modal clickable. */
    document.querySelectorAll('.main .modal').forEach(function (m) { document.body.appendChild(m); });

    /* ---- Reveal sidebar ----
       The menu sits fixed behind the page. Opening it steps the page back and aside (pure CSS, driven by
       body.sidebar-open); clicking the page, pressing Esc or choosing the menu button again puts it back. */
    var toggle = document.getElementById('sidebarToggle');
    var pageLayer = document.querySelector('.main');
    var sidebar = document.getElementById('sidebar');
    var backdrop = document.getElementById('sidebarBackdrop');
    if (backdrop) backdrop.remove();
    if (sidebar) {
        sidebar.querySelectorAll('.sidebar-brand, .side-search, .nav-section, .nav-item-link, .sidebar-user')
            .forEach(function (el, i) { el.style.setProperty('--i', i); });
    }
    function setMenu(open) {
        document.body.classList.toggle('sidebar-open', open);
        if (toggle) { toggle.setAttribute('aria-expanded', open ? 'true' : 'false'); toggle.setAttribute('aria-label', open ? 'Close menu' : 'Open menu'); }
        if (sidebar) { if (open) sidebar.removeAttribute('inert'); else sidebar.setAttribute('inert', ''); }
    }
    setMenu(false);
    window.setSidebar = setMenu;
    if (toggle) toggle.addEventListener('click', function () { setMenu(!document.body.classList.contains('sidebar-open')); });
    if (pageLayer) pageLayer.addEventListener('click', function (ev) {
        if (document.body.classList.contains('sidebar-open')) { ev.preventDefault(); setMenu(false); }
    }, true);
    document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape' && document.body.classList.contains('sidebar-open') && !document.querySelector('.modal.show')) setMenu(false);
    });

    /* ---- Gliding sidebar pill ----
       The pill's top and bottom edges transition on different curves, so it stretches toward the
       target and then settles. Each page remembers which item was active, so the next page can start
       the pill there and glide it across (a normal link click, no extra delay). */
    var nav = document.getElementById('sideNav');
    var pill = document.getElementById('navPill');
    var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var currentTop = null;
    function edges(link) {
        var top = link.offsetTop, h = link.offsetHeight;
        return { top: top, bottom: nav.offsetHeight - (top + h) };
    }
    function movePill(link, animate) {
        if (!nav || !pill || !link) return;
        var e = edges(link);
        var goingDown = currentTop === null || e.top >= currentTop;
        var ease = 'cubic-bezier(.65,0,.35,1)', snap = 'cubic-bezier(.22,1,.36,1)';
        if (animate && !reduceMotion) {
            // Leading edge moves fast, trailing edge follows a beat later.
            pill.style.transition = goingDown
                ? 'bottom .34s ' + snap + ', top .52s ' + ease + ' .05s'
                : 'top .34s ' + snap + ', bottom .52s ' + ease + ' .05s';
        } else {
            pill.style.transition = 'none';
        }
        pill.style.top = e.top + 'px';
        pill.style.bottom = e.bottom + 'px';
        currentTop = e.top;
        pill.classList.add('ready');
    }
    if (nav && pill) {
        var activeLink = nav.querySelector('.nav-item-link.active');
        var activeKey = activeLink ? activeLink.getAttribute('data-nav') : '';
        // Where was the pill on the previous page? Only trust it if we arrived from this same site.
        var fromKey = '';
        try {
            var sameSite = document.referrer && (location.origin === 'null' || document.referrer.indexOf(location.origin) === 0);
            if (sameSite || location.protocol === 'file:') fromKey = sessionStorage.getItem('csl-nav-last') || '';
            sessionStorage.setItem('csl-nav-last', activeKey);
        } catch (err) {}
        var fromLink = fromKey && fromKey !== activeKey ? nav.querySelector('[data-nav="' + fromKey + '"]') : null;
        if (activeLink) {
            if (fromLink && !reduceMotion) {
                // Start on the item we came from (text stays readable on the pill), then glide to the new one.
                nav.setAttribute('data-gliding', '');
                fromLink.classList.add('from');
                movePill(fromLink, false);
                void pill.offsetHeight;                       // commit the start position
                requestAnimationFrame(function () {
                    fromLink.classList.remove('from');
                    movePill(activeLink, true);
                    setTimeout(function () { nav.removeAttribute('data-gliding'); }, 340);
                });
            } else {
                movePill(activeLink, false);
            }
        }
        window.addEventListener('resize', function () {
            var cur = nav.querySelector('.nav-item-link.active');
            if (cur) movePill(cur, false);
        });
        window.addEventListener('pageshow', function (e) {   // back/forward cache: re-sync pill with the page
            var cur = nav.querySelector('.nav-item-link.active');
            if (e.persisted && cur) movePill(cur, false);
        });
    }

    /* ---- Live clock chip: time, weekday and MM/DD/YY, read from the device clock ---- */
    var clockTime = document.getElementById('clockTime');
    var clockDay = document.getElementById('clockDay');
    var clockDate = document.getElementById('clockDate');
    function two(n) { return (n < 10 ? '0' : '') + n; }
    function tick() {
        var d = new Date();
        if (clockTime) clockTime.textContent = d.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
        if (clockDay) clockDay.textContent = d.toLocaleDateString([], { weekday: 'long' });
        if (clockDate) clockDate.textContent = two(d.getMonth() + 1) + '/' + two(d.getDate()) + '/' + two(d.getFullYear() % 100);
    }
    if (clockTime) { tick(); setInterval(tick, 1000); }

    /* ---- Light / dark toggle (remembered in localStorage) ---- */
    var themeBtn = document.getElementById('themeToggle');
    var themeIcon = document.getElementById('themeIcon');
    function syncThemeIcon() {
        if (!themeIcon) return;
        var dark = document.documentElement.getAttribute('data-bs-theme') !== 'light';
        themeIcon.className = 'bi ' + (dark ? 'bi-sun' : 'bi-moon-stars');
    }
    syncThemeIcon();
    if (themeBtn) themeBtn.addEventListener('click', function () {
        var next = document.documentElement.getAttribute('data-bs-theme') === 'light' ? 'dark' : 'light';
        document.documentElement.setAttribute('data-bs-theme', next);
        try { localStorage.setItem('csl-theme', next); } catch (err) {}
        syncThemeIcon();
        document.dispatchEvent(new CustomEvent('themechange', { detail: next }));
    });

    /* ---- Ctrl/Cmd + K focuses the sidebar search ---- */
    var sideSearch = document.getElementById('sideSearch');
    var sideKbd = document.getElementById('sideKbd');
    if (sideKbd && /Mac|iPhone|iPad/.test(navigator.platform)) sideKbd.textContent = '\u2318K';
    document.addEventListener('keydown', function (ev) {
        if ((ev.ctrlKey || ev.metaKey) && ev.key.toLowerCase() === 'k' && sideSearch) {
            ev.preventDefault();
            setMenu(true);
            setTimeout(function () { sideSearch.focus(); }, 60);
        }
    });

    /* ---- Animate proportion bars: <div class="mix-fill" data-pct="42"> ---- */
    requestAnimationFrame(function () {
        document.querySelectorAll('.mix-fill[data-pct]').forEach(function (el) {
            el.style.width = el.getAttribute('data-pct') + '%';
        });
    });

    /* ---- Bootstrap form validation (all .needs-validation forms) ---- */
    document.querySelectorAll('form.needs-validation').forEach(function (form) {
        form.addEventListener('submit', function (ev) {
            var pw = form.querySelector('[data-match]');
            if (pw) {
                var other = form.querySelector(pw.getAttribute('data-match'));
                pw.setCustomValidity(other && pw.value !== other.value ? 'Passwords do not match' : '');
            }
            if (!form.checkValidity()) {
                ev.preventDefault();
                ev.stopPropagation();
            }
            form.classList.add('was-validated');
        });
    });

    /* ---- Location select -> exact spot suggestions ---- */
    function fillSpots(select) {
        var list = document.getElementById(select.getAttribute('data-spot-list'));
        if (!list) return;
        list.innerHTML = '';
        var opt = select.options[select.selectedIndex];
        var spots = opt ? (opt.getAttribute('data-spots') || '') : '';
        spots.split(',').forEach(function (s) {
            s = s.trim();
            if (!s) return;
            var o = document.createElement('option');
            o.value = s;
            list.appendChild(o);
        });
    }
    function bindLocSelects(root) {
        root.querySelectorAll('select.loc-select').forEach(function (sel) {
            sel.addEventListener('change', function () { fillSpots(sel); });
            fillSpots(sel);
        });
    }
    bindLocSelects(document);

    /* ---- Fragment modal loader: <button data-fragment="url" data-title="..."> ---- */
    var fragModalEl = document.getElementById('fragmentModal');
    var fragModal = fragModalEl ? new bootstrap.Modal(fragModalEl) : null;
    document.addEventListener('click', function (ev) {
        var btn = ev.target.closest('[data-fragment]');
        if (!btn || !fragModal) return;
        ev.preventDefault();
        var body = document.getElementById('fragmentBody');
        document.getElementById('fragmentTitle').textContent = btn.getAttribute('data-title') || 'Details';
        fragModalEl.querySelector('.modal-dialog').classList.toggle('modal-xl', btn.getAttribute('data-size') === 'xl');
        body.innerHTML = '<div class="text-center text-muted py-5"><div class="spinner-border spinner-border-sm me-2"></div>Loading…</div>';
        fragModal.show();
        fetch(btn.getAttribute('data-fragment'), { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
            .then(function (r) { return r.text(); })
            .then(function (html) {
                body.innerHTML = html;
                bindLocSelects(body);
                labelTables(body);
                body.querySelectorAll('form.needs-validation').forEach(function (form) {
                    form.addEventListener('submit', function (e) {
                        if (!form.checkValidity()) { e.preventDefault(); e.stopPropagation(); }
                        form.classList.add('was-validated');
                    });
                });
            })
            .catch(function () { body.innerHTML = '<div class="alert alert-danger m-3">Could not load the content. Please try again.</div>'; });
    });

    /* ---- Delete confirmation: <button data-delete-url data-delete-id data-delete-name data-delete-note> ---- */
    var delModalEl = document.getElementById('deleteModal');
    if (delModalEl) {
        var delModal = new bootstrap.Modal(delModalEl);
        document.addEventListener('click', function (ev) {
            var btn = ev.target.closest('[data-delete-url]');
            if (!btn) return;
            ev.preventDefault();
            document.getElementById('deleteForm').action = btn.getAttribute('data-delete-url');
            document.getElementById('deleteId').value = btn.getAttribute('data-delete-id');
            document.getElementById('deleteName').textContent = btn.getAttribute('data-delete-name') || 'this item';
            document.getElementById('deleteNote').textContent = btn.getAttribute('data-delete-note') || 'This action cannot be undone.';
            delModal.show();
        });
    }

    /* ---- Instant client-side table filter: <input data-filter-table="#tableId"> ---- */
    document.querySelectorAll('[data-filter-table]').forEach(function (input) {
        var table = document.querySelector(input.getAttribute('data-filter-table'));
        if (!table) return;
        input.addEventListener('input', function () {
            var term = input.value.trim().toLowerCase();
            table.querySelectorAll('tbody tr').forEach(function (tr) {
                if (tr.classList.contains('no-filter')) return;
                tr.style.display = tr.textContent.toLowerCase().indexOf(term) === -1 ? 'none' : '';
            });
        });
    });

    /* ---- Browser print fallback: <button data-print> ---- */
    document.addEventListener('click', function (ev) {
        if (ev.target.closest('[data-print]')) { ev.preventDefault(); window.print(); }
    });

    /* ---- PDF buttons: <a data-pdf href="...export=pdf"> download a generated PDF; show progress meanwhile ---- */
    document.addEventListener('click', function (ev) {
        var a = ev.target.closest('[data-pdf]');
        if (!a || a.classList.contains('is-busy')) { if (a) ev.preventDefault(); return; }
        var html = a.innerHTML;
        a.classList.add('is-busy');
        a.setAttribute('aria-busy', 'true');
        a.innerHTML = '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>' + (a.getAttribute('data-pdf-label') || 'Generating PDF…');
        // A file download does not unload the page, so restore the button after a moment.
        setTimeout(function () { a.innerHTML = html; a.classList.remove('is-busy'); a.removeAttribute('aria-busy'); }, 2600);
    });

    /* ---- Logout: let the page fade out, then go to logout.php (which ends the session and plays the outro) ---- */
    document.addEventListener('click', function (ev) {
        var a = ev.target.closest('a[href="logout.php"]');
        if (!a || ev.ctrlKey || ev.metaKey || ev.shiftKey || ev.button !== 0) return;
        ev.preventDefault();
        document.body.classList.add('is-leaving');
        setTimeout(function () { location.href = 'logout.php'; }, 240);
    });

    /* ---- Tables: copy each column heading onto its cells so rows can stack as cards on phones ---- */
    function labelTables(root) {
        root.querySelectorAll('table.table-modern').forEach(function (t) {
            t.classList.add('table-stack');
            var heads = Array.prototype.map.call(t.querySelectorAll('thead th'), function (th) { return th.textContent.trim(); });
            t.querySelectorAll('tbody tr').forEach(function (tr) {
                var i = 0;
                Array.prototype.forEach.call(tr.children, function (td) {
                    if (td.hasAttribute('colspan')) { td.setAttribute('data-span', ''); i += parseInt(td.getAttribute('colspan'), 10) || 1; return; }
                    td.setAttribute('data-label', heads[i] || '');
                    if (!td.querySelector(':scope > .cell-val')) {   // one wrapper so a cell's lines stack together when the row becomes a card
                        var w = document.createElement('div');
                        w.className = 'cell-val';
                        while (td.firstChild) w.appendChild(td.firstChild);
                        td.appendChild(w);
                    }
                    i += 1;
                });
            });
        });
    }
    labelTables(document);

    /* ---- Auto-dismiss success alerts ---- */
    setTimeout(function () {
        document.querySelectorAll('.alert-success.show').forEach(function (a) {
            bootstrap.Alert.getOrCreateInstance(a).close();
        });
    }, 6000);
})();
