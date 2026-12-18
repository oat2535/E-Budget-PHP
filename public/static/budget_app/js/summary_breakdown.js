/* ==========================================================================
   E-Budget Summary sub-pages (VET / NON VET / FIX ASSET / EXPENSE)
   One budget area month by month; every section shares the same row shape:
   { type: 'group'|'item'|'subtotal'|'total', labels: [], months: [12]|null, total }
   ========================================================================== */
(function () {
    'use strict';

    const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    const DASH = '<span class="bd-zero">–</span>';
    const script = document.getElementById('summary-script');
    const { apiUrl, exportUrl, report } = script.dataset;

    const el = {};
    let controller = null;
    let hasData = false;
    let exporting = false;

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    /** Counts are whole numbers (hours or people); money keeps satang like the workbook. */
    function formatNumber(value, unit) {
        const digits = unit === 'money' ? 2 : 0;
        const text = Math.abs(value).toLocaleString('en-US', {
            minimumFractionDigits: digits,
            maximumFractionDigits: 2,
        });
        return (value < 0 ? '-' : '') + text;
    }

    function cell(value, unit) {
        if (value === null || value === undefined || Math.abs(value) < 0.005) return DASH;
        const text = formatNumber(value, unit);
        return value < 0 ? `<span class="bd-negative">${text}</span>` : text;
    }

    function numberCells(row, unit) {
        return row.months.map((v) => `<td>${cell(v, unit)}</td>`).join('')
            + `<td class="bd-total">${cell(row.total, unit)}</td>`;
    }

    function renderRow(row, section, labelColumns) {
        const unit = section.unit;
        if (row.type === 'group') {
            return `<tr class="bd-group"><th scope="rowgroup" colspan="${labelColumns}" class="bd-label">${escapeHtml(row.labels[0])}</th><td colspan="13"></td></tr>`;
        }
        if (row.type === 'subtotal' || row.type === 'total') {
            return `<tr class="${row.type === 'total' ? 'bd-grand' : 'bd-subtotal'}"><th scope="row" colspan="${labelColumns}" class="bd-label">${escapeHtml(row.labels[0])}</th>${numberCells(row, unit)}</tr>`;
        }
        const labels = [];
        for (let i = 0; i < labelColumns; i++) {
            const label = escapeHtml(row.labels[i] ?? '');
            labels.push(i === 0
                ? `<th scope="row" class="bd-label${section.grouped ? ' bd-indent' : ''}">${label}</th>`
                : `<td class="bd-label-extra">${label}</td>`);
        }
        return `<tr class="bd-item">${labels.join('')}${numberCells(row, unit)}</tr>`;
    }

    function renderSection(section) {
        const labelColumns = Math.max(1, section.label_headers.length);
        const head = section.label_headers
            .map((h, i) => `<th scope="col" class="${i === 0 ? 'bd-label' : 'bd-label-extra'}">${escapeHtml(h)}</th>`)
            .join('')
            + MONTHS.map((m) => `<th scope="col">${m}</th>`).join('')
            + '<th scope="col" class="bd-total">Total</th>';
        const body = section.rows.length
            ? section.rows.map((row) => renderRow(row, section, labelColumns)).join('')
            : `<tr><td colspan="${labelColumns + 13}" class="bd-idle">ไม่มีรายการในเงื่อนไขที่เลือก</td></tr>`;

        return `<section class="card shadow-sm mb-4 bd-card" aria-label="${escapeHtml(section.title)}">
            <div class="card-header bd-card-head">
                <span class="bd-card-title bd-unit-${escapeHtml(section.unit)}">${escapeHtml(section.title)}</span>
                <span class="bd-unit">หน่วย: ${escapeHtml(section.unit_label)}</span>
            </div>
            <div class="bd-scroll">
                <table class="table table-sm bd-table mb-0">
                    <thead><tr>${head}</tr></thead>
                    <tbody>${body}</tbody>
                </table>
            </div>
        </section>`;
    }

    function renderKpis(kpis) {
        const width = kpis.length >= 4 ? 'col-xl-3' : (kpis.length === 3 ? 'col-xl-4' : 'col-xl-6');
        el.kpis.innerHTML = kpis.map((kpi) => `<div class="col-12 col-sm-6 ${width}">
            <div class="card shadow-sm h-100 summary-card bd-kpi">
                <div class="card-body py-3">
                    <div class="summary-card-title">${escapeHtml(kpi.label)}</div>
                    <div class="summary-card-value">${kpi.value ? formatNumber(kpi.value, kpi.unit) : '0'}
                        <span class="bd-kpi-unit">${escapeHtml(kpi.unit_label)}</span></div>
                </div>
            </div>
        </div>`).join('');
    }

    function showMessage(message) {
        el.kpis.innerHTML = '';
        el.sections.innerHTML = `<div class="card shadow-sm mb-4"><div class="card-body bd-idle">${escapeHtml(message)}</div></div>`;
    }

    function selectedFilters() {
        return new URLSearchParams({
            branch: (el.branch?.value || '').trim(),
            cost_center: el.costCenter.value || 'ALL',
            year: el.year?.value || '',
        });
    }

    function syncButtons(loading) {
        const branch = (el.branch?.value || '').trim();
        el.refresh.disabled = loading || !branch;
        el.export.disabled = loading || exporting || !hasData;
    }

    async function exportExcel() {
        const label = el.export.innerHTML;
        exporting = true;
        el.export.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>กำลังสร้าง Excel...';
        syncButtons(false);

        try {
            const response = await fetch(`${exportUrl}?${selectedFilters()}`, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            if (response.status === 401 || response.redirected) {
                await window.handleFetchApiResponse(response);
                return;
            }
            if (!response.ok) {
                const body = await response.json().catch(() => ({}));
                throw new Error(body.message || 'ไม่สามารถ Export Excel ได้');
            }

            const match = /filename="?([^";]+)"?/i.exec(response.headers.get('Content-Disposition') || '');
            const url = URL.createObjectURL(await response.blob());
            const anchor = document.createElement('a');
            anchor.href = url;
            anchor.download = match ? match[1] : `Summary_${report}.xlsx`;
            document.body.appendChild(anchor);
            anchor.click();
            anchor.remove();
            setTimeout(() => URL.revokeObjectURL(url), 2000);
        } catch (error) {
            if (error.message !== 'SESSION_EXPIRED') {
                window.handleFetchApiError(error, 'เกิดข้อผิดพลาดในการ Export Excel');
            }
        } finally {
            exporting = false;
            el.export.innerHTML = label;
            syncButtons(false);
        }
    }

    async function load() {
        const branch = (el.branch?.value || '').trim();
        if (!branch) return;

        // Only the newest request may paint the page.
        if (controller) controller.abort();
        const current = new AbortController();
        controller = current;

        hasData = false;
        syncButtons(true);
        el.loading.classList.remove('d-none');
        el.error.classList.add('d-none');

        try {
            const response = await fetch(`${apiUrl}?${selectedFilters()}`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                signal: current.signal,
            });
            if (response.status === 401 || response.redirected) {
                await window.handleFetchApiResponse(response);
                return;
            }
            const data = await response.json().catch(() => ({}));
            if (controller !== current) return;
            if (!response.ok || data.status !== 'ok') {
                throw new Error(data.message || 'โหลดข้อมูลไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
            }
            renderKpis(data.kpis);
            el.sections.innerHTML = data.sections.map(renderSection).join('');
            hasData = true;
        } catch (error) {
            if (controller !== current || error.name === 'AbortError' || error.message === 'SESSION_EXPIRED') return;
            // Never leave another branch's figures on screen after a failure.
            showMessage('ไม่สามารถแสดงข้อมูลได้');
            el.error.textContent = error.message;
            el.error.classList.remove('d-none');
        } finally {
            if (controller === current) {
                el.loading.classList.add('d-none');
                syncButtons(false);
            }
        }
    }

    /**
     * TomSelect re-emits `change` on the original element, so one listener covers both cases.
     * Searchable lists get the shared visible search box (EbSelect, js/eb_select.js);
     * `searchable: false` drops searching entirely (a short list such as the years).
     */
    function enhance(select, { searchable = true } = {}) {
        if (!select || select.tagName !== 'SELECT') return;
        if (window.TomSelect) {
            const settings = {
                create: false,
                maxItems: 1,
                // Keep the server order so "all branches" stays first and the newest year leads
                sortField: [{ field: '$score' }, { field: '$order' }],
            };
            new window.TomSelect(select, searchable
                ? window.EbSelect.searchable(settings)
                : { ...settings, controlInput: null });
        }
        select.addEventListener('change', load);
    }

    document.addEventListener('DOMContentLoaded', function () {
        el.branch = document.getElementById('summary-branch');
        el.costCenter = document.getElementById('summary-cost-center');
        el.year = document.getElementById('summary-year');
        el.kpis = document.getElementById('bd-kpis');
        el.sections = document.getElementById('bd-sections');
        el.error = document.getElementById('summary-error');
        el.loading = document.getElementById('summary-loading');
        el.refresh = document.getElementById('btn-summary-refresh');
        el.export = document.getElementById('btn-summary-export');
        el.refresh.addEventListener('click', load);
        el.export.addEventListener('click', exportExcel);

        enhance(el.branch);
        enhance(el.costCenter);
        enhance(el.year, { searchable: false });
        load();
    });
})();
