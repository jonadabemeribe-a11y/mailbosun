{{--
    The side menu, made to move smoothly.
    On a computer the collapsed menu slides open while the mouse rests on it and closes when the mouse
    leaves. That "peek" glides OVER the page with a shadow (only the menu moves; the page is not pushed
    and redrawn), so it stays smooth even on the dashboard with its map. The menu button still opens it
    for good, sliding and making room. On a phone it slides in over a fading backdrop.
    Nothing moves for people who ask their device for reduced motion.
--}}
<script>
    (function () {
        if (window.__mgSidebarHover) { return; }
        window.__mgSidebarHover = true;
        var openTimer = null, closeTimer = null, endTimer = null, peeking = false;
        var root = document.documentElement;
        function store() { return window.Alpine && window.Alpine.store ? window.Alpine.store('sidebar') : null; }
        function desktopMouse(event) { return event.pointerType === 'mouse' && window.matchMedia('(min-width: 1024px)').matches; }
        function inSidebar(node) { return !!(node && node.closest && node.closest('aside.fi-sidebar')); }
        function still() { return window.matchMedia('(prefers-reduced-motion: reduce)').matches; }
        function open() {
            var s = store();
            if (!s || s.isOpen) { return; }
            clearTimeout(endTimer);
            peeking = true;
            root.classList.add('mg-peek'); // lift the menu above the page first, in the same frame
            s.isOpen = true;
        }
        function close() {
            var s = store();
            peeking = false;
            if (s) { s.isOpen = false; }
            // Back in the page's flow once it has slid shut.
            clearTimeout(endTimer);
            endTimer = setTimeout(function () { if (!peeking) { root.classList.remove('mg-peek'); } }, still() ? 0 : 300);
        }

        document.addEventListener('pointerover', function (event) {
            if (!desktopMouse(event) || !inSidebar(event.target)) { return; }
            clearTimeout(closeTimer);
            var s = store();
            if (peeking || !s || s.isOpen) { return; }
            clearTimeout(openTimer);
            openTimer = setTimeout(open, 120);
        });
        document.addEventListener('pointerout', function (event) {
            if (event.pointerType !== 'mouse' || !inSidebar(event.target) || inSidebar(event.relatedTarget)) { return; }
            clearTimeout(openTimer);
            if (peeking) { closeTimer = setTimeout(close, 280); }
        });
        document.addEventListener('click', function (event) {
            if (!event.target.closest) { return; }
            // A link clicked while peeking: the next page starts with the menu closed.
            if (peeking && event.target.closest('aside.fi-sidebar a')) {
                try { localStorage.setItem('isOpen', 'false'); } catch (e) {}
                return;
            }
            // The menu button on a computer: glide over the page like the peek, then let the page take its
            // new width once at the end, instead of redrawing the map and charts on every frame.
            var button = event.target.closest('button[x-on\\:click*="sidebar."]');
            if (!button || !window.matchMedia('(min-width: 1024px)').matches) { return; }
            clearTimeout(openTimer); clearTimeout(closeTimer); clearTimeout(endTimer);
            peeking = false;
            root.classList.add('mg-peek');
            endTimer = setTimeout(function () { if (!peeking) { root.classList.remove('mg-peek'); } }, still() ? 0 : 300);
        }, true);
    })();
</script>
<style>
    @media (min-width: 1024px) {
        /* A fixed width when closed (not "as wide as the icons"), so it can animate both ways. */
        .fi-sidebar:not(.fi-sidebar-open) { width: 5.3125rem; }
        .fi-sidebar .fi-sidebar-nav, .fi-sidebar .fi-sidebar-header { overflow-x: hidden; }
        .fi-sidebar .fi-sidebar-item-label, .fi-sidebar .fi-sidebar-group-label { white-space: nowrap; }

        /* Peek: the menu floats over the page; the page keeps the closed menu's room and does not move. */
        html.mg-peek .fi-sidebar { position: fixed !important; inset-block: 0; inset-inline-start: 0; z-index: 40; }
        html.mg-peek .fi-sidebar.fi-sidebar-open { box-shadow: 18px 0 48px -12px rgba(0, 0, 0, .65) !important; background: rgb(8, 13, 25) !important; }
        html.mg-peek .fi-main-ctn { padding-inline-start: 5.3125rem; }
    }
    @media (min-width: 1024px) and (prefers-reduced-motion: no-preference) {
        .fi-sidebar { transition: width .28s cubic-bezier(.22, .8, .24, 1), box-shadow .28s ease !important; }
        .fi-main-ctn { transition: none !important; }
        .fi-sidebar .fi-sidebar-item-label, .fi-sidebar .fi-sidebar-group-label { transition: opacity .2s ease .06s; }
    }
    @media (max-width: 1023px) {
        /* Full width while sliding out too, instead of shrinking to its icons on the way. */
        .fi-sidebar { width: var(--sidebar-width); }
    }
    @media (max-width: 1023px) and (prefers-reduced-motion: no-preference) {
        /* Phone and tablet: a softer slide in and out, and the backdrop fades. */
        .fi-sidebar { transition: transform .32s cubic-bezier(.22, .8, .24, 1), box-shadow .32s ease !important; }
        .fi-sidebar-close-overlay { transition: opacity .3s ease !important; }
    }
</style>
