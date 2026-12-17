/* ==========================================================================
   Summary filters across pages: keep the chosen branch / cost center / budget
   year in the address bar and in the links to the other Summary pages, so
   switching keeps them, and keep the year labels ([data-year-offset]) in step
   with the chosen year.
   ========================================================================== */
(function () {
    'use strict';

    function filters() {
        const params = new URLSearchParams();
        const branch = (document.getElementById('summary-branch')?.value || '').trim();
        const costCenter = document.getElementById('summary-cost-center')?.value || '';
        if (branch) params.set('branch', branch);
        if (costCenter && costCenter !== 'ALL') params.set('cost_center', costCenter);
        if (yearSelect()?.value) params.set('year', yearSelect().value);
        return params.toString();
    }

    function yearSelect() {
        return document.getElementById('summary-year');
    }

    /** Each label shows the chosen budget year plus its offset (e.g. +1 = the year the budget is for). */
    function syncYearLabels() {
        const year = parseInt(yearSelect()?.value || '', 10);
        if (!year) return;
        document.querySelectorAll('[data-year-offset]').forEach(function (node) {
            node.textContent = String(year + Number(node.dataset.yearOffset || 0));
        });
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
        ['summary-branch', 'summary-cost-center', 'summary-year'].forEach(function (id) {
            document.getElementById(id)?.addEventListener('change', sync);
        });
        yearSelect()?.addEventListener('change', syncYearLabels);
        sync();
    });
})();
