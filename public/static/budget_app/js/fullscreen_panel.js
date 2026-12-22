/* ==========================================================================
   Fullscreen panels with their filters (Dashboard, Summary pages).

   Markup contract (all declarative, no per-page code needed):
     [data-eb-fullscreen]                    id="X"  the panel that fills the screen
     [data-eb-fullscreen-toggle="X"]                 buttons that enter / leave it
     [data-eb-fullscreen-slot]                       inside the panel: where the filters go
     [data-eb-fullscreen-fields="X"]                 the filter block, outside the panel
     a[data-eb-fullscreen-keep="X"]                  links that open the next page fullscreen too
       [data-eb-fullscreen-target="Y"]               ... with its panel Y (default X: same panel id)

   While fullscreen the filter block is moved (not copied) into the slot and moved
   back on exit, so the same <select>s, Tom Select instances and change handlers keep
   working and there is no state to sync. Escape leaves fullscreen (an open Tom Select
   dropdown or an open Bootstrap modal keeps its Escape). The panel fires
   "eb:fullscreen" with detail.open for page-specific touches.

   Following a "keep" link while panel X is fullscreen remembers the target panel id and the link's
   page in sessionStorage (this tab only, nothing in the URL) for a few seconds. Only
   that page opens the panel straight away, and any page forgets the note on load, so
   a reload after a cancelled click or a later normal visit opens normally.
   ========================================================================== */
(function () {
    'use strict';

    const controllers = new Map();
    const KEEP_KEY = 'eb-fullscreen-keep';
    const KEEP_TTL_MS = 15000;

    function createController(panel) {
        const id = panel.id;
        const toggles = Array.from(document.querySelectorAll('[data-eb-fullscreen-toggle="' + id + '"]'));
        const slot = panel.querySelector('[data-eb-fullscreen-slot]');
        const fields = document.querySelector('[data-eb-fullscreen-fields="' + id + '"]');
        const home = fields ? document.createComment('eb-fullscreen-fields:' + id) : null;
        if (fields) fields.parentNode.insertBefore(home, fields);
        let open = false;

        function closeDropdowns() {
            if (!fields) return;
            fields.querySelectorAll('select').forEach(function (select) {
                if (select.tomselect) select.tomselect.close();
            });
        }

        function placeFields() {
            if (!fields || !slot) return;
            if (open) {
                slot.appendChild(fields);
            } else if (home.parentNode) {
                home.parentNode.insertBefore(fields, home);
            }
            slot.classList.toggle('d-none', !open);
        }

        function syncToggles() {
            toggles.forEach(function (button) {
                button.setAttribute('aria-pressed', open ? 'true' : 'false');
                const title = button.getAttribute(open ? 'data-fs-title-exit' : 'data-fs-title-enter');
                if (title) button.setAttribute('title', title);
                const enterLabel = button.querySelector('[data-fs-label="enter"]');
                const exitLabel = button.querySelector('[data-fs-label="exit"]');
                if (enterLabel) enterLabel.classList.toggle('d-none', open);
                if (exitLabel) exitLabel.classList.toggle('d-none', !open);
            });
        }

        // Keyboard users land on a visible control: inside the panel when entering, and back on
        // the toggle outside it (if any) when leaving. Moving a focused filter would otherwise blur it.
        // A page that opens already fullscreen focuses its current menu link (the one just followed),
        // so Tab does not wander into the page hidden under the panel.
        function moveFocus(restored) {
            const inside = toggles.filter(function (button) { return panel.contains(button); });
            const outside = toggles.filter(function (button) { return !panel.contains(button); });
            const current = restored ? panel.querySelector('[aria-current="page"]') : null;
            const target = open ? (current || inside[0]) : (outside[0] || inside[0]);
            if (target && document.activeElement !== target) target.focus({ preventScroll: true });
        }

        /** options.restored = true: the page opens already fullscreen (see moveFocus). */
        function set(next, options) {
            next = Boolean(next);
            if (next === open) return;
            open = next;
            closeDropdowns();
            panel.classList.toggle('is-fullscreen', open);
            document.body.classList.toggle('eb-fullscreen-open', open);
            placeFields();
            syncToggles();
            moveFocus(Boolean(options && options.restored));
            panel.dispatchEvent(new CustomEvent('eb:fullscreen', { detail: { open: open } }));
        }

        toggles.forEach(function (button) {
            button.addEventListener('click', function () { set(!open); });
        });

        return { isOpen: function () { return open; }, set: set };
    }

    /** sessionStorage can be unavailable (privacy settings); then pages simply open normally. */
    function rememberPanel(id, path) {
        try {
            window.sessionStorage.setItem(KEEP_KEY, JSON.stringify({ id: id, path: path, at: Date.now() }));
        } catch (e) { /* ignore */ }
    }

    function takeRememberedPanel() {
        try {
            const raw = window.sessionStorage.getItem(KEEP_KEY);
            window.sessionStorage.removeItem(KEEP_KEY);
            const kept = raw ? JSON.parse(raw) : null;
            const fresh = kept && Date.now() - kept.at < KEEP_TTL_MS;
            return fresh && kept.path === window.location.pathname ? kept.id : null;
        } catch (e) {
            return null;
        }
    }

    function init() {
        document.querySelectorAll('[data-eb-fullscreen][id]').forEach(function (panel) {
            if (!controllers.has(panel.id)) controllers.set(panel.id, createController(panel));
        });
        const kept = takeRememberedPanel();
        if (kept && controllers.has(kept)) controllers.get(kept).set(true, { restored: true });
    }

    // Only a plain left click that navigates this tab; new-tab clicks leave the current tab as it is.
    document.addEventListener('click', function (evt) {
        if (evt.defaultPrevented || evt.button !== 0 || evt.metaKey || evt.ctrlKey || evt.shiftKey || evt.altKey) return;
        const link = evt.target.closest ? evt.target.closest('a[data-eb-fullscreen-keep][href]') : null;
        if (!link || (link.target && link.target !== '_self')) return;
        const id = link.getAttribute('data-eb-fullscreen-keep');
        const controller = controllers.get(id);
        const target = link.getAttribute('data-eb-fullscreen-target') || id;
        if (controller && controller.isOpen()) rememberPanel(target, new URL(link.href, window.location.href).pathname);
    });

    document.addEventListener('keydown', function (evt) {
        if (evt.key !== 'Escape' || evt.defaultPrevented) return;
        if (document.querySelector('.modal.show')) return; // the modal closes first
        controllers.forEach(function (controller) {
            if (controller.isOpen()) controller.set(false);
        });
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
