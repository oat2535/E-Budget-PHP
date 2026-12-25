/**
 * Admin > Item Master: list, add, edit and delete budget item master rows.
 * Fewer than a few hundred rows, so the whole list is loaded once and filtered in the browser.
 */
(function () {
    'use strict';

    const config = JSON.parse(document.getElementById('im-config').textContent);
    const csrf = document.body.dataset.csrfToken || '';

    const COLUMNS = {
        vet: [
            { key: 'salary', label: 'ค่าแรงรายชั่วโมง', num: true },
            { key: 'estimated_shift_allowance', label: 'ค่าเวรโดยประมาณ', num: true },
        ],
        non_vet: [
            { key: 'salary', label: 'เงินเดือน', num: true },
            { key: 'position_allowance', label: 'ค่าตำแหน่ง', num: true },
            { key: 'total_salary', label: 'รวม', num: true },
        ],
        asset: [
            { key: 'purchase_price', label: 'ราคาซื้อ', num: true },
        ],
    };
    const FIELDS = {
        vet: [['salary', 'im-f-vet-salary'], ['estimated_shift_allowance', 'im-f-shift']],
        non_vet: [['salary', 'im-f-nv-salary'], ['position_allowance', 'im-f-allowance']],
        asset: [['purchase_price', 'im-f-price']],
    };

    const subById = new Map(config.subCategories.map((s) => [s.id, s]));
    const money = new Intl.NumberFormat('th-TH', { minimumFractionDigits: 0, maximumFractionDigits: 2 });

    const el = (id) => document.getElementById(id);
    const thead = el('im-thead');
    const tbody = el('im-tbody');
    const search = el('im-search');
    const form = el('im-form');
    const modalEl = el('im-modal');
    const modal = new bootstrap.Modal(modalEl);
    const subSelect = el('im-f-sub');
    // Searchable dropdown like the other pages (eb_select.js keeps its list inside the modal).
    // The native <select> stays the source of truth: value, selectedOptions and its change event.
    const subPicker = new TomSelect(subSelect, EbSelect.searchable({
        create: false,
        placeholder: '-- เลือกหมวดย่อย --',
        lockOptgroupOrder: true,
    }));
    const nameInput = el('im-f-name');
    const saveBtn = el('im-save');
    const menu = el('im-tabs');
    const groupButton = (key) => menu.querySelector(`[data-im-row="groups"] [data-group="${key}"]`);

    const state = {
        items: [],
        // The current sub-category; null after picking a group until one of its sub-categories is picked.
        sub: config.subCategories[0] ? config.subCategories[0].id : null,
        group: config.subCategories[0] ? config.subCategories[0].group : null,
        query: '',
        sort: { key: null, dir: 'asc' },
        editing: null,
        busy: false,
    };

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
    }

    function parseAmount(value) {
        const n = Number(String(value ?? '').replace(/,/g, '').trim());
        return Number.isFinite(n) ? n : NaN;
    }

    const nameKey = (name) => String(name || '').trim().toLowerCase();

    async function request(url, method = 'GET', body = null) {
        const response = await fetch(url, {
            method,
            headers: Object.assign(
                { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body ? { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf } : {}
            ),
            body: body ? JSON.stringify(body) : null,
            credentials: 'same-origin',
        });
        if (response.status === 401 || response.status === 419) {
            await Swal.fire({ icon: 'warning', title: 'เซสชันหมดอายุ', text: 'กรุณาเข้าสู่ระบบใหม่อีกครั้ง' });
            window.location.reload();
            throw new Error('session expired');
        }
        let data = {};
        try {
            data = await response.json();
        } catch (e) {
            data = { status: 'error', message: 'ระบบตอบกลับไม่ถูกต้อง' };
        }
        return { ok: response.ok && data.status === 'success', status: response.status, data };
    }

    const toast = (icon, title) => Swal.fire({
        toast: true, position: 'top-end', icon, title, showConfirmButton: false, timer: 2200, timerProgressBar: true,
    });

    // ---------- Rendering ----------

    function duplicateKeys(items) {
        const seen = new Map();
        items.forEach((it) => {
            const key = it.sub_category_id + '|' + nameKey(it.item_name);
            seen.set(key, (seen.get(key) || 0) + 1);
        });
        return seen;
    }

    function renderStats() {
        const items = state.items;
        const set = (key, value) => { document.querySelector(`[data-stat="${key}"]`).textContent = money.format(value); };
        set('total', items.length);
        set('manpower', items.filter((i) => i.kind !== 'asset').length);
        set('asset', items.filter((i) => i.kind === 'asset').length);
        set('unused', items.filter((i) => i.documents === 0).length);
        config.subCategories.forEach((sub) => {
            const count = items.filter((i) => i.sub_category_id === sub.id).length;
            document.querySelector(`[data-count="${sub.id}"]`).textContent = money.format(count);
        });
    }

    function visibleItems() {
        const q = state.query.trim().toLowerCase();
        let rows = state.items.filter((i) => i.sub_category_id === state.sub);
        if (q) {
            rows = rows.filter((i) => i.item_name.toLowerCase().includes(q));
        }
        const { key, dir } = state.sort;
        if (key) {
            const sign = dir === 'asc' ? 1 : -1;
            rows = rows.slice().sort((a, b) => {
                const x = a[key];
                const y = b[key];
                if (typeof x === 'number' && typeof y === 'number') return (x - y) * sign;
                return String(x ?? '').localeCompare(String(y ?? ''), 'th') * sign;
            });
        }
        return rows;
    }

    function sortButton(key, label) {
        const dir = state.sort.key === key ? state.sort.dir : '';
        return `<button type="button" class="im-sort" data-sort="${key}" data-dir="${dir}">${escapeHtml(label)}</button>`;
    }

    function renderTable() {
        const sub = subById.get(state.sub);
        if (!sub) {
            // A group is picked but none of its sub-categories yet, as on the Add Budget page.
            const label = groupButton(state.group)?.textContent.trim() || '';
            thead.innerHTML = '';
            el('im-showing').textContent = '';
            tbody.innerHTML = `<tr><td class="im-state">เลือกหมวดย่อยในกลุ่ม ${escapeHtml(label)} จากแถบด้านบน</td></tr>`;
            return;
        }
        const cols = COLUMNS[sub.kind];
        thead.innerHTML = '<tr><th class="col-no">#</th>'
            + `<th>${sortButton('item_name', 'ชื่อรายการ')}</th>`
            + cols.map((c) => `<th class="${c.num ? 'num' : ''}">${sortButton(c.key, c.label)}</th>`).join('')
            + `<th class="num">${sortButton('documents', 'ใช้ในเอกสาร')}</th>`
            + '<th class="col-actions"><span class="visually-hidden">จัดการ</span></th></tr>';

        const all = state.items.filter((i) => i.sub_category_id === state.sub);
        const rows = visibleItems();
        el('im-showing').textContent = `แสดง ${money.format(rows.length)} จาก ${money.format(all.length)} รายการ`;

        if (!rows.length) {
            const message = all.length ? 'ไม่พบรายการที่ตรงกับคำค้น' : 'ยังไม่มีรายการในหมวดนี้ กด “เพิ่ม Item” เพื่อเริ่มต้น';
            tbody.innerHTML = `<tr><td class="im-state" colspan="${cols.length + 4}">${escapeHtml(message)}</td></tr>`;
            return;
        }

        const dups = duplicateKeys(state.items);
        tbody.innerHTML = rows.map((item, index) => {
            const dup = dups.get(item.sub_category_id + '|' + nameKey(item.item_name)) > 1;
            const cells = cols.map((c) => `<td class="num">${money.format(item[c.key] || 0)}</td>`).join('');
            const used = item.documents > 0;
            const deleteTitle = used ? `ลบไม่ได้ เพราะมีเอกสารใช้อยู่ ${item.documents} ฉบับ` : 'ลบรายการ';
            return `<tr data-id="${item.id}">`
                + `<td class="col-no">${index + 1}</td>`
                + `<td><span class="im-name">${escapeHtml(item.item_name)}</span>${dup ? '<span class="im-badge im-badge-warn" title="มีชื่อซ้ำในหมวดย่อยนี้">ชื่อซ้ำ</span>' : ''}</td>`
                + cells
                + `<td class="num"><span class="im-usage ${used ? '' : 'is-zero'}">${used ? money.format(item.documents) + ' ฉบับ' : 'ยังไม่ใช้'}</span></td>`
                + '<td class="col-actions">'
                + `<button type="button" class="btn btn-sm btn-outline-primary im-act" data-action="edit" title="แก้ไข" aria-label="แก้ไข ${escapeHtml(item.item_name)}"><i class="fas fa-pen" aria-hidden="true"></i></button> `
                + `<span class="im-act-wrap" title="${escapeHtml(deleteTitle)}"><button type="button" class="btn btn-sm btn-outline-danger im-act" data-action="delete" aria-label="${escapeHtml(used ? deleteTitle : 'ลบ ' + item.item_name)}" ${used ? 'disabled' : ''}><i class="fas ${used ? 'fa-lock' : 'fa-trash-alt'}" aria-hidden="true"></i></button></span>`
                + '</td></tr>';
        }).join('');
    }

    function render() {
        renderStats();
        renderTable();
    }

    async function load() {
        el('im-refresh').disabled = true;
        try {
            const { ok, data } = await request(config.urls.list);
            if (!ok) throw new Error(data.message || 'โหลดข้อมูลไม่สำเร็จ');
            state.items = data.data;
            el('im-add').disabled = false;
            render();
        } catch (e) {
            if (e.message === 'session expired') return;
            tbody.innerHTML = `<tr><td class="im-state">${escapeHtml(e.message)} <button type="button" class="btn btn-link p-0 align-baseline" id="im-retry">ลองใหม่</button></td></tr>`;
            el('im-retry').addEventListener('click', load);
        } finally {
            el('im-refresh').disabled = false;
        }
    }

    // ---------- Form ----------

    function activeKind() {
        const option = subSelect.selectedOptions[0];
        return option ? option.dataset.kind : null;
    }

    function showFields() {
        const kind = activeKind();
        form.querySelectorAll('.im-fields').forEach((box) => {
            const on = box.dataset.kind === kind;
            box.classList.toggle('is-active', on);
            box.querySelectorAll('input, select').forEach((input) => { input.disabled = !on || input.readOnly; });
        });
        updateTotal();
    }

    function updateTotal() {
        const salary = parseAmount(el('im-f-nv-salary').value);
        const allowance = parseAmount(el('im-f-allowance').value);
        el('im-f-total').value = Number.isFinite(salary) && Number.isFinite(allowance) && (salary || allowance)
            ? money.format(salary + allowance) : '';
    }

    function clearErrors() {
        form.querySelectorAll('.is-invalid').forEach((i) => i.classList.remove('is-invalid'));
        form.querySelectorAll('[data-error]').forEach((e) => { e.textContent = ''; });
    }

    function showErrors(errors) {
        const kind = activeKind();
        Object.entries(errors || {}).forEach(([field, messages]) => {
            const box = form.querySelector(`.im-fields[data-kind="${kind}"] [data-error="${field}"]`) || form.querySelector(`[data-error="${field}"]`);
            if (box) box.textContent = [].concat(messages)[0];
            const pair = (FIELDS[kind] || []).find(([name]) => name === field);
            const input = pair ? el(pair[1]) : form.querySelector(`[name="${field}"]`);
            if (input) input.classList.add('is-invalid');
        });
        const first = form.querySelector('.is-invalid');
        if (first) first.focus();
    }

    function setAmount(id, value) {
        el(id).value = value ? money.format(value) : '0';
    }

    function openForm(item) {
        state.editing = item || null;
        form.reset();
        clearErrors();
        const firstOfGroup = config.subCategories.find((s) => s.group === state.group);
        const sub = item ? item.sub_category_id : (state.sub ?? (firstOfGroup ? firstOfGroup.id : ''));
        subPicker.setValue(String(sub), true); // silent: showFields() runs below
        const locked = !!(item && item.documents > 0);
        if (locked) subPicker.disable(); else subPicker.enable();

        el('im-modal-title').textContent = item ? 'แก้ไข Item' : 'เพิ่ม Item';
        el('im-modal-sub').textContent = item ? `รหัส #${item.id}` : 'กรอกข้อมูลรายการใหม่';
        nameInput.value = item ? item.item_name : '';

        ['im-f-vet-salary', 'im-f-shift', 'im-f-nv-salary', 'im-f-allowance', 'im-f-price'].forEach((id) => { el(id).value = ''; });
        if (item) {
            if (item.kind === 'vet') {
                setAmount('im-f-vet-salary', item.salary);
                setAmount('im-f-shift', item.estimated_shift_allowance);
            } else if (item.kind === 'non_vet') {
                setAmount('im-f-nv-salary', item.salary);
                setAmount('im-f-allowance', item.position_allowance);
            } else {
                setAmount('im-f-price', item.purchase_price);
            }
        }

        const note = el('im-usage-note');
        note.classList.toggle('d-none', !locked);
        note.innerHTML = locked
            ? `<i class="fas fa-info-circle me-1" aria-hidden="true"></i>รายการนี้ถูกใช้ในเอกสาร <strong>${money.format(item.documents)}</strong> ฉบับ จึงเปลี่ยนหมวดย่อยและลบไม่ได้ ค่าที่แก้จะใช้กับเอกสารที่สร้างใหม่ เอกสารเดิมยังเก็บค่าเดิม`
            : '';
        updateRenameNote();
        showFields();
        modal.show();
    }

    function updateRenameNote() {
        const item = state.editing;
        const renamed = !!(item && item.documents > 0 && nameInput.value.trim() !== item.item_name.trim());
        const note = el('im-rename-note');
        note.classList.toggle('d-none', !renamed);
        note.textContent = renamed ? `เอกสารเดิม ${money.format(item.documents)} ฉบับจะยังแสดงชื่อเดิม “${item.item_name}”` : '';
    }

    function payload() {
        const kind = activeKind();
        const body = { sub_category_id: Number(subSelect.value), item_name: nameInput.value.trim() };
        (FIELDS[kind] || []).forEach(([name, id]) => { body[name] = parseAmount(el(id).value); });
        return body;
    }

    function setBusy(busy) {
        state.busy = busy;
        saveBtn.disabled = busy;
        saveBtn.querySelector('.spinner-border').classList.toggle('d-none', !busy);
    }

    function upsert(saved) {
        const index = state.items.findIndex((i) => i.id === saved.id);
        if (index >= 0) state.items[index] = saved;
        else state.items.push(saved);
    }

    async function submit(event) {
        event.preventDefault();
        if (state.busy) return;
        clearErrors();
        const editing = state.editing;
        setBusy(true);
        try {
            const url = editing ? `${config.urls.item}/${editing.id}` : config.urls.store;
            const { ok, status, data } = await request(url, editing ? 'PUT' : 'POST', payload());
            if (ok) {
                upsert(data.data);
                state.sub = data.data.sub_category_id;
                activateTab(state.sub);
                render();
                modal.hide();
                toast('success', data.message);
                return;
            }
            if (status === 422) showErrors(data.errors);
            else Swal.fire('ข้อผิดพลาด', data.message || 'บันทึกไม่สำเร็จ', 'error');
        } catch (e) {
            if (e.message !== 'session expired') Swal.fire('ข้อผิดพลาด', 'เชื่อมต่อระบบไม่ได้ กรุณาลองใหม่อีกครั้ง', 'error');
        } finally {
            setBusy(false);
        }
    }

    async function remove(item) {
        const answer = await Swal.fire({
            icon: 'warning',
            title: 'ลบรายการนี้?',
            html: `<div class="mb-1">${escapeHtml(item.item_name)}</div><small class="text-muted">${escapeHtml(subById.get(item.sub_category_id)?.label || '')} · ลบแล้วกู้คืนไม่ได้</small>`,
            showCancelButton: true,
            confirmButtonText: 'ลบรายการ',
            cancelButtonText: 'ยกเลิก',
            confirmButtonColor: '#dc3545',
            focusCancel: true,
        });
        if (!answer.isConfirmed) return;
        try {
            const { ok, data } = await request(`${config.urls.item}/${item.id}`, 'DELETE', {});
            if (!ok) {
                Swal.fire('ลบไม่ได้', data.message || 'ลบรายการไม่สำเร็จ', 'error');
                if (data.message) load();
                return;
            }
            state.items = state.items.filter((i) => i.id !== item.id);
            render();
            toast('success', data.message);
        } catch (e) {
            if (e.message !== 'session expired') Swal.fire('ข้อผิดพลาด', 'เชื่อมต่อระบบไม่ได้ กรุณาลองใหม่อีกครั้ง', 'error');
        }
    }

    // Row 1: the current group; only its row of sub-categories shows.
    function activateGroup(key) {
        state.group = key;
        menu.querySelectorAll('[data-im-row="groups"] [data-group]').forEach((button) => {
            const on = button.dataset.group === key;
            button.classList.toggle('active', on);
            button.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        menu.querySelectorAll('[data-im-row="subs"]').forEach((row) => { row.hidden = row.dataset.group !== key; });
    }

    // Row 2: the current sub-category (null: none), and its group.
    function activateTab(subId) {
        const sub = subById.get(subId);
        if (sub) activateGroup(sub.group);
        menu.querySelectorAll('[data-sub]').forEach((tab) => {
            const on = Number(tab.dataset.sub) === subId;
            tab.classList.toggle('active', on);
            tab.setAttribute('aria-selected', on ? 'true' : 'false');
        });
    }

    // ---------- Events ----------

    menu.addEventListener('click', (event) => {
        const groupBtn = event.target.closest('[data-im-row="groups"] [data-group]');
        if (groupBtn) {
            if (groupBtn.dataset.group === state.group) return;
            activateGroup(groupBtn.dataset.group);
            state.sub = null;
            activateTab(null);
            renderTable();
            return;
        }
        const tab = event.target.closest('[data-sub]');
        if (!tab) return;
        state.sub = Number(tab.dataset.sub);
        state.sort = { key: null, dir: 'asc' };
        activateTab(state.sub);
        renderTable();
    });

    let searchTimer = null;
    search.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => { state.query = search.value; renderTable(); }, 150);
    });

    thead.addEventListener('click', (event) => {
        const button = event.target.closest('.im-sort');
        if (!button) return;
        const key = button.dataset.sort;
        state.sort = state.sort.key === key && state.sort.dir === 'asc' ? { key, dir: 'desc' } : { key, dir: 'asc' };
        renderTable();
    });

    tbody.addEventListener('click', (event) => {
        const button = event.target.closest('[data-action]');
        if (!button) return;
        const item = state.items.find((i) => i.id === Number(button.closest('tr').dataset.id));
        if (!item) return;
        if (button.dataset.action === 'edit') openForm(item);
        else remove(item);
    });

    el('im-add').addEventListener('click', () => openForm(null));
    el('im-refresh').addEventListener('click', load);
    subSelect.addEventListener('change', showFields);
    nameInput.addEventListener('input', updateRenameNote);
    form.addEventListener('submit', submit);
    modalEl.addEventListener('shown.bs.modal', () => nameInput.focus());

    form.querySelectorAll('.im-amount:not([readonly])').forEach((input) => {
        input.addEventListener('focus', () => { input.value = input.value.replace(/,/g, ''); input.select(); });
        input.addEventListener('blur', () => {
            const n = parseAmount(input.value);
            if (input.value.trim() !== '' && Number.isFinite(n)) input.value = money.format(n);
        });
        input.addEventListener('input', updateTotal);
    });

    load();
})();
