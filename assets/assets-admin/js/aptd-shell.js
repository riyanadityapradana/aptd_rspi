(function () {
    'use strict';
    var layout = document.getElementById('aptdLayout');
    var sidebar = document.getElementById('aptdSidebar');
    var toggle = document.getElementById('aptdSidebarToggle');
    var close = document.getElementById('aptdSidebarClose');
    var scrim = document.getElementById('aptdSidebarScrim');
    var main = document.getElementById('aptdMain');
    var mobile = window.matchMedia('(max-width: 991.98px)');
    var collapsed = false;
    try { collapsed = localStorage.getItem('aptd.sidebar.collapsed') === '1'; } catch (e) { /* Storage may be disabled. */ }

    function updateSidebar(drawerOpen) {
        var isMobile = mobile.matches;
        var drawer = isMobile && drawerOpen;
        var expanded = isMobile ? drawer : !collapsed;
        layout.classList.toggle('is-collapsed', !isMobile && collapsed);
        layout.classList.toggle('is-drawer-open', drawer);
        scrim.hidden = !drawer;
        main.inert = drawer;
        toggle.setAttribute('aria-expanded', String(expanded));
        toggle.setAttribute('aria-label', expanded ? 'Tutup navigasi' : 'Buka navigasi');
    }

    function closeDrawer() {
        updateSidebar(false);
        toggle.focus();
    }

    toggle.addEventListener('click', function () {
        if (mobile.matches) {
            updateSidebar(true);
            close.focus();
        } else {
            collapsed = !collapsed;
            updateSidebar(false);
            try { localStorage.setItem('aptd.sidebar.collapsed', collapsed ? '1' : '0'); } catch (e) { /* Optional preference. */ }
        }
    });
    close.addEventListener('click', closeDrawer);
    scrim.addEventListener('click', closeDrawer);
    mobile.addEventListener('change', function () { updateSidebar(false); });
    document.addEventListener('keydown', function (event) {
        if (!layout.classList.contains('is-drawer-open')) { return; }
        if (event.key === 'Escape') {
            event.preventDefault();
            closeDrawer();
        } else if (event.key === 'Tab') {
            var focusable = Array.from(sidebar.querySelectorAll('button, input, summary, a[href]'))
                .filter(function (element) { return element.getClientRects().length > 0; });
            var first = focusable[0];
            var last = focusable[focusable.length - 1];
            if ((event.shiftKey && document.activeElement === first) || (!event.shiftKey && document.activeElement === last)) {
                event.preventDefault();
                (event.shiftKey ? last : first).focus();
            }
        }
    });
    updateSidebar(false);

    document.querySelectorAll('[data-module-filter]').forEach(function (root) {
        var input = root.querySelector('[data-module-search]');
        if (!input) { return; }
        var items = Array.from(root.querySelectorAll('[data-module-item]'));
        var groups = Array.from(root.querySelectorAll('[data-module-group]'));
        var empty = root.querySelector('[data-module-empty]');
        var openBeforeSearch = null;

        function filter() {
            var terms = input.value.toLowerCase().trim().split(/\s+/).filter(Boolean);
            if (terms.length && openBeforeSearch === null) {
                openBeforeSearch = groups.map(function (group) { return group.open; });
            }
            var count = 0;
            items.forEach(function (item) {
                var label = item.dataset.moduleItem.toLowerCase();
                item.hidden = !terms.every(function (term) { return label.includes(term); });
                if (!item.hidden) { count++; }
            });
            groups.forEach(function (group, index) {
                group.hidden = !group.querySelector('[data-module-item]:not([hidden])');
                if (group.tagName === 'DETAILS' && openBeforeSearch !== null) {
                    group.open = terms.length ? !group.hidden : openBeforeSearch[index];
                }
            });
            if (!terms.length) { openBeforeSearch = null; }
            empty.hidden = count !== 0;
        }
        input.addEventListener('input', filter);
        filter();
    });
})();
