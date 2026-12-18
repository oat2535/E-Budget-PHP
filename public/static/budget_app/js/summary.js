/* ==========================================================================
   E-Budget Summary: year-on-year budget comparison
   ========================================================================== */
(function () {
    'use strict';

    const CARDS = [
        { code: 'FH101', title: 'รายได้รวม' },
        { code: 'FH2', title: 'ต้นทุนขายและค่าใช้จ่ายในการขาย' },
        { code: 'FH3', title: 'ค่าใช้จ่ายในการบริหาร' },
        { code: 'FH8', title: 'กำไร (ขาดทุน) สุทธิ' },
    ];
    const DASH = '<span class="summary-empty">–</span>';
    const { apiUrl, exportUrl } = document.getElementById('summary-script').dataset;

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

    /** Money is shown in whole baht, like the reference workbook; negatives carry a minus sign. */
    function baht(value) {
        const rounded = Math.round(Math.abs(value));
        return (value < 0 && rounded !== 0 ? '-' : '') + rounded.toLocaleString('en-US');
    }

    function amount(value) {
        if (value === null || value === undefined) return DASH;
        return Math.round(value) < 0 ? `<span class="summary-negative">${baht(value)}</span>` : baht(value);
    }

    function percent(value) {
        if (value === null || value === undefined) return DASH;
        const text = Math.abs(value).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        return `${value < 0 ? '-' : ''}${text}%`;
    }

    function tone(row) {
        if (row.favorable === null) return '';
        return row.favorable ? 'summary-good' : 'summary-bad';
    }

    /** Arrow shows the direction of the amount; colour and the hidden word say whether that is good. */
    function difference(row) {
        if (row.diff === null) return DASH;
        if (Math.round(Math.abs(row.diff)) === 0) return baht(0);
        const arrow = row.diff > 0 ? '▲' : '▼';
        const verdict = row.favorable ? 'ดีขึ้น' : 'แย่ลง';
        return `<span class="${tone(row)}" title="${verdict}"><span aria-hidden="true">${arrow}</span> ${baht(row.diff)}<span class="visually-hidden"> ${verdict}</span></span>`;
    }

    function change(row) {
        if (row.change_pct === null) return DASH;
        return `<span class="${tone(row)}">${row.change_pct > 0 ? '+' : ''}${percent(row.change_pct)}</span>`;
    }

    function renderCards(data) {
        el.cards.innerHTML = CARDS.map(function (card) {
            const row = data.rows.find((r) => r.code === card.code);
            if (!row) return '';
            const delta = row.diff === null
                ? `<span class="text-muted">ไม่มีข้อมูลปี ${escapeHtml(data.previous_label)}</span>`
                : `${difference(row)} <span class="ms-1">${change(row)}</span>`;
            return `<div class="col-12 col-sm-6 col-xl-3">
                <div class="card shadow-sm h-100 summary-card">
                    <div class="card-body py-3">
                        <div class="summary-card-title">${card.title}</div>
                        <div class="summary-card-value">${amount(row.current.amount)}</div>
                        <div class="small">${delta}</div>
                    </div>
                </div>
            </div>`;
        }).join('');
    }

    function renderRow(row) {
        const watch = row.watch ? ' <span class="summary-watch">ต้องจับตา</span>' : '';
        const classes = `summary-row summary-${escapeHtml(row.type)}${row.code === 'FH8' ? ' summary-net' : ''}`;
        const previous = row.previous || { amount: null, pct: null };
        return `<tr class="${classes}">
            <th scope="row" class="summary-label">${escapeHtml(row.label)}${watch}</th>
            <td class="summary-previous">${amount(previous.amount)}</td>
            <td class="summary-previous summary-share">${percent(previous.pct)}</td>
            <td class="summary-current">${amount(row.current.amount)}</td>
            <td class="summary-current summary-share">${percent(row.current.pct)}</td>
            <td>${difference(row)}</td>
            <td>${change(row)}</td>
        </tr>`;
    }

    function renderTable(data) {
        let section = '';
        el.body.innerHTML = data.rows.map(function (row) {
            let header = '';
            if (row.section !== section) {
                section = row.section;
                header = `<tr class="summary-section"><th colspan="7" scope="colgroup"><span>${escapeHtml(data.sections[section])}</span></th></tr>`;
            }
            return header + renderRow(row);
        }).join('');
    }

    function renderNotes(data) {
        const notes = [];
        const projection = data.projection || {};
        const withActual = (projection.projected_branches || []).length;
        const withoutActual = (projection.documents_only_branches || []).length;
        if (projection.cost_center_filtered) {
            notes.push('กรอง Cost Center: แสดงเฉพาะยอดจากเอกสาร Budget');
        } else if (withActual && withoutActual) {
            // The totals then set every branch's budget against only some branches' actuals.
            notes.push(`ปี ${data.previous_label} มี Actual เพียง ${withActual} จาก ${withActual + withoutActual} สาขา ผลต่างรวมจึงสูงกว่าจริง`);
        }
        el.notes.innerHTML = notes
            .map((text) => `<span class="badge bg-light text-dark border fw-normal">${escapeHtml(text)}</span>`)
            .join('');
    }

    function showMessage(message) {
        el.body.innerHTML = `<tr><td colspan="7" class="summary-idle">${escapeHtml(message)}</td></tr>`;
    }

    function clearResults() {
        el.cards.innerHTML = '';
        el.notes.innerHTML = '';
        el.noPrevious.classList.add('d-none');
    }

    function selectedFilters() {
        return new URLSearchParams({
            branch: (el.branch?.value || '').trim(),
            cost_center: el.costCenter.value || 'ALL',
            year: el.year?.value || '',
        });
    }

    /** Refresh needs a branch; export also needs that branch's figures to be on screen. */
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
            anchor.download = match ? match[1] : 'Summary.xlsx';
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

        const params = selectedFilters();
        hasData = false;
        syncButtons(true);
        el.loading.classList.remove('d-none');
        el.error.classList.add('d-none');

        try {
            const response = await fetch(`${apiUrl}?${params}`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                signal: current.signal,
            });
            const data = await response.json().catch(() => ({}));
            if (controller !== current) return;
            if (!response.ok || data.status !== 'ok') {
                throw new Error(data.message || 'โหลดข้อมูลไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
            }
            el.noPrevious.classList.toggle('d-none', data.has_previous);
            renderNotes(data);
            renderCards(data);
            renderTable(data);
            hasData = true;
        } catch (error) {
            if (controller !== current || error.name === 'AbortError') return;
            // Never leave another branch's figures on screen after a failure.
            clearResults();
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
        el.cards = document.getElementById('summary-cards');
        el.body = document.getElementById('summary-body');
        el.notes = document.getElementById('summary-notes');
        el.error = document.getElementById('summary-error');
        el.noPrevious = document.getElementById('summary-no-previous');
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
