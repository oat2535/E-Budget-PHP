/* ==========================================================================
   Summary menu buttons: keep the chosen branch / cost center in the address
   bar and in the links to the other Summary pages, so switching keeps them.
   ========================================================================== */
(function () {
    'use strict';

    function filters() {
        const params = new URLSearchParams();
        const branch = (document.getElementById('summary-branch')?.value || '').trim();
        const costCenter = document.getElementById('summary-cost-center')?.value || '';
        if (branch) params.set('branch', branch);
        if (costCenter && costCenter !== 'ALL') params.set('cost_center', costCenter);
        return params.toString();
    }

    function sync() {
        const query = filters();
        document.querySelectorAll('[data-keep-filters]').forEach(function (link) {
            const url = new URL(link.href, window.location.origin);
            url.search = query;
            link.href = url.toString();
        });
        const here = new URL(window.location.href);
        if (here.search.replace(/^\?/, '') !== query) {
            here.search = query;
            window.history.replaceState(null, '', here.toString());
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        ['summary-branch', 'summary-cost-center'].forEach(function (id) {
            document.getElementById(id)?.addEventListener('change', sync);
        });
        sync();
    });
})();
