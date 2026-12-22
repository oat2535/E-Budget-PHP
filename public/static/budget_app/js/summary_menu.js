/* ==========================================================================
   Summary filters across pages: keep the chosen branch / cost center / budget
   year in the address bar and in the links to the other Summary pages, so
   switching keeps them, and keep the year labels ([data-year-offset]) in step
   with the chosen year. The Dashboard page shares the menu, so its own filter
   fields (dashboard-*) are read when the Summary ones are not on the page.
   ========================================================================== */
(function () {
    'use strict';

    // Summary page ids first, then the Dashboard's.
    const FIELD_IDS = {
        branch: ['summary-branch', 'dashboard-branch-select', 'dashboard-branch-locked'],
        costCenter: ['summary-cost-center', 'dashboard-cost-center-select'],
        year: ['summary-year', 'dashboard-year-select'],
    };

    function field(name) {
        for (const id of FIELD_IDS[name]) {
            const node = document.getElementById(id);
            if (node) return node;
        }
        return null;
    }

    function filters() {
        const params = new URLSearchParams();
        const branch = (field('branch')?.value || '').trim();
        const costCenter = field('costCenter')?.value || '';
        if (branch) params.set('branch', branch);
        if (costCenter && costCenter !== 'ALL') params.set('cost_center', costCenter);
        if (yearSelect()?.value) params.set('year', yearSelect().value);
        return params.toString();
    }

    function yearSelect() {
        return field('year');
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
        ['branch', 'costCenter', 'year'].forEach(function (name) {
            field(name)?.addEventListener('change', sync);
        });
        yearSelect()?.addEventListener('change', syncYearLabels);
        sync();
    });
})();
