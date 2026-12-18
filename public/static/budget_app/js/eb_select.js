/**
 * EbSelect — shared Tom Select settings for searchable dropdowns.
 *
 * `EbSelect.searchable(settings)` adds Tom Select's bundled `dropdown_input`
 * plugin, which puts a visible "🔍 พิมพ์เพื่อค้นหา…" box at the top of the
 * open list while the chosen value stays shown in the control, so users can
 * see that they can type to search (no need to delete the current value).
 *
 *   new TomSelect(el, EbSelect.searchable({ placeholder: '-- เลือกสาขา --', ... }));
 *
 * Non-searchable selects (e.g. the budget year, `controlInput: null`) should
 * not use this.
 */
(function (global) {
    'use strict';

    const SEARCH_PLACEHOLDER = 'พิมพ์เพื่อค้นหา…';

    function withPlugin(plugins, name) {
        if (Array.isArray(plugins)) return plugins.includes(name) ? plugins : [...plugins, name];
        return Object.assign({ [name]: {} }, plugins || {});
    }

    /**
     * A Bootstrap modal traps focus inside itself. The search box takes focus
     * when the list opens, so a list rendered outside the modal (e.g.
     * `dropdownParent: 'body'`, used to escape .table-responsive clipping)
     * gets its focus pulled straight back and Tom Select closes it at once.
     * Keep such a list inside the modal element instead, placed under the
     * control by hand (Tom Select only positions lists rendered into <body>).
     * The modal element is the scroll container, so the list scrolls with it.
     */
    function keepListInsideModal(ts) {
        const modal = ts.wrapper.closest('.modal');
        if (!modal || modal.contains(ts.dropdown)) return;
        modal.appendChild(ts.dropdown);
        ts.positionDropdown = function () {
            const control = this.control.getBoundingClientRect();
            const box = modal.getBoundingClientRect();
            Object.assign(this.dropdown.style, {
                position: 'absolute',
                width: `${control.width}px`,
                top: `${control.bottom - box.top + modal.scrollTop}px`,
                left: `${control.left - box.left + modal.scrollLeft}px`,
            });
        };
    }

    function searchable(settings = {}) {
        const userInitialize = settings.onInitialize;
        return Object.assign({}, settings, {
            plugins: withPlugin(settings.plugins, 'dropdown_input'),
            onInitialize: function (...args) {
                const search = this.dropdown && this.dropdown.querySelector('.dropdown-input');
                if (search) {
                    search.placeholder = SEARCH_PLACEHOLDER;
                    search.setAttribute('aria-label', SEARCH_PLACEHOLDER);
                }
                keepListInsideModal(this);
                if (typeof userInitialize === 'function') userInitialize.apply(this, args);
            },
        });
    }

    global.EbSelect = { searchable };
})(window);
