// Sidebar behaviour: a mini rail on desktop (remembered between pages) and a
// slide-in drawer on small screens.
(function () {
    const root = document.documentElement;
    const desktop = window.matchMedia('(min-width: 992px)');
    const toggle = document.getElementById('sidebarToggle');

    function remember(collapsed) {
        try {
            localStorage.setItem('adminSidebar', collapsed ? 'collapsed' : 'open');
        } catch (e) { /* storage blocked: just don't remember */ }
    }

    function syncToggle() {
        const open = desktop.matches ? !root.classList.contains('side-collapsed') : root.classList.contains('side-open');
        toggle.setAttribute('aria-expanded', String(open));
    }

    toggle.addEventListener('click', function () {
        if (desktop.matches) {
            remember(root.classList.toggle('side-collapsed'));
        } else {
            root.classList.toggle('side-open');
        }
        syncToggle();
    });

    function closeDrawer() {
        root.classList.remove('side-open');
        syncToggle();
    }

    document.querySelector('.backdrop-side').addEventListener('click', closeDrawer);
    desktop.addEventListener('change', closeDrawer);
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && root.classList.contains('side-open')) {
            closeDrawer();
            toggle.focus();
        }
    });

    // Submenus have no room in the mini rail, so open it up first.
    document.querySelectorAll('#sidebar [data-bs-toggle="collapse"]').forEach(function (link) {
        link.addEventListener('click', function () {
            if (root.classList.contains('side-collapsed')) {
                root.classList.remove('side-collapsed');
                remember(false);
                syncToggle();
            }
        });
    });

    syncToggle();
    document.querySelector('#sidebar .side-link.active')?.scrollIntoView({ block: 'nearest' });
})();
