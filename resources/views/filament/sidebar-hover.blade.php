{{--
    On a computer, the collapsed menu slides open while the mouse rests on it and closes when the
    mouse leaves (as in the Keelsum ERP). A tap on a phone or tablet never opens it this way.
--}}
<script>
    (function () {
        if (window.__mgSidebarHover) { return; }
        window.__mgSidebarHover = true;
        var openTimer = null, closeTimer = null, peeking = false;
        function store() { return window.Alpine && window.Alpine.store ? window.Alpine.store('sidebar') : null; }
        function desktopMouse(event) { return event.pointerType === 'mouse' && window.matchMedia('(min-width: 1024px)').matches; }
        function inSidebar(node) { return !!(node && node.closest && node.closest('aside.fi-sidebar')); }
        function open() { var s = store(); if (!s || s.isOpen) { return; } peeking = true; s.isOpen = true; }
        function close() { var s = store(); peeking = false; if (s) { s.isOpen = false; } }

        document.addEventListener('pointerover', function (event) {
            if (!desktopMouse(event) || !inSidebar(event.target)) { return; }
            clearTimeout(closeTimer);
            var s = store();
            if (peeking || !s || s.isOpen) { return; }
            clearTimeout(openTimer);
            openTimer = setTimeout(open, 140);
        });
        document.addEventListener('pointerout', function (event) {
            if (event.pointerType !== 'mouse' || !inSidebar(event.target) || inSidebar(event.relatedTarget)) { return; }
            clearTimeout(openTimer);
            if (peeking) { closeTimer = setTimeout(close, 320); }
        });
        // A link clicked while the menu was peeking: the next page starts with it closed.
        document.addEventListener('click', function (event) {
            if (peeking && event.target.closest && event.target.closest('aside.fi-sidebar a')) { try { localStorage.setItem('isOpen', 'false'); } catch (e) {} }
        }, true);
    })();
</script>
<style>
    @media (min-width: 1024px) {
        .fi-sidebar { transition: width .3s cubic-bezier(.45, 0, .15, 1); }
        .fi-main-ctn { transition: padding .3s cubic-bezier(.45, 0, .15, 1); }
    }
</style>
