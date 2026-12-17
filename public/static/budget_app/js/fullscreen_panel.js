/* ==========================================================================
   Fullscreen panels with their filters (Dashboard, Summary pages).

   Markup contract (all declarative, no per-page code needed):
     [data-eb-fullscreen]                    id="X"  the panel that fills the screen
     [data-eb-fullscreen-toggle="X"]                 buttons that enter / leave it
     [data-eb-fullscreen-slot]                       inside the panel: where the filters go
     [data-eb-fullscreen-fields="X"]                 the filter block, outside the panel

   While fullscreen the filter block is moved (not copied) into the slot and moved
   back on exit, so the same <select>s, Tom Select instances and change handlers keep
   working and there is no state to sync. Escape leaves fullscreen (an open Tom Select
   dropdown or an open Bootstrap modal keeps its Escape). The panel fires
   "eb:fullscreen" with detail.open for page-specific touches.
   ========================================================================== */
(function () {
    'use strict';

    const controllers = new Map();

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

        // Keyboard users land on a visible toggle: inside the panel when entering, and back on
        // the one outside it (if any) when leaving. Moving a focused filter would otherwise blur it.
        function moveFocus() {
            const inside = toggles.filter(function (button) { return panel.contains(button); });
            const outside = toggles.filter(function (button) { return !panel.contains(button); });
            const target = open ? inside[0] : (outside[0] || inside[0]);
            if (target && document.activeElement !== target) target.focus({ preventScroll: true });
        }

        function set(next) {
            next = Boolean(next);
            if (next === open) return;
            open = next;
            closeDropdowns();
            panel.classList.toggle('is-fullscreen', open);
            document.body.classList.toggle('eb-fullscreen-open', open);
            placeFields();
            syncToggles();
            moveFocus();
            panel.dispatchEvent(new CustomEvent('eb:fullscreen', { detail: { open: open } }));
        }

        toggles.forEach(function (button) {
            button.addEventListener('click', function () { set(!open); });
        });

        return { isOpen: function () { return open; }, set: set };
    }

    function init() {
        document.querySelectorAll('[data-eb-fullscreen][id]').forEach(function (panel) {
            if (!controllers.has(panel.id)) controllers.set(panel.id, createController(panel));
        });
    }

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
