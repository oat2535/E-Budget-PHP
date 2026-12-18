/**
 * EbCellPicker — one searchable "pick from a list" editor for jspreadsheet cells.
 *
 * Replaces the per-page `<input list=datalist>` editors. Those pre-filled the
 * input with the cell's value, and the browser then filtered the datalist by
 * it, so users had to delete the text before they could see other options.
 * Here the input opens empty with a "พิมพ์เพื่อค้นหา…" placeholder, the whole
 * list shows at once (current value ticked), and typing filters anywhere in
 * the name.
 *
 * Usage (column definition):
 *   { type: 'text', title: 'ตำแหน่ง', editor: EbCellPicker.editor({
 *       table: () => table1,             // optional; default = the sheet the cell is in
 *       options: itemNames,              // string[] or (cell) => string[]
 *       strict: false,                   // true = only values from the list
 *       label: 'ตำแหน่ง',
 *       rejectMessage: (typed, cell) => '…', // strict only; toast text (or a string)
 *       beforeOpen: (cell) => true,      // false = do not open
 *       afterCommit: () => {},           // runs after a value is saved
 *   }) }
 *
 * The pure helpers (filterOptions, resolveCommit) carry the rules and are
 * unit-tested in tests/js/eb_cell_picker.test.mjs.
 */
(function (global) {
    'use strict';

    const RENDER_LIMIT = 300;

    const normalize = (value) => String(value ?? '').normalize('NFKC').toLowerCase().trim();

    /**
     * Options whose name contains the query (case-insensitive, Unicode-normalised).
     * An empty query keeps every option. At most `limit` are returned.
     */
    function filterOptions(options, query, limit = RENDER_LIMIT) {
        const needle = normalize(query);
        const items = [];
        let truncated = false;
        for (const option of options) {
            if (needle && !normalize(option).includes(needle)) continue;
            if (items.length === limit) {
                truncated = true;
                break;
            }
            items.push(option);
        }
        return { items, truncated };
    }

    /**
     * The value a closing editor saves.
     *  - a picked option always wins;
     *  - nothing typed keeps the original (leaving the cell never wipes it);
     *  - strict lists accept typed text only when it names an option
     *    (case-insensitive, returning the option's own spelling), otherwise
     *    the original is kept and `rejected` is set so the caller can warn.
     */
    function resolveCommit({ typed, picked, original, strict, options }) {
        if (picked !== null && picked !== undefined) return { value: picked, rejected: false };

        const text = String(typed ?? '').trim();
        if (text === '') return { value: original, rejected: false };
        if (!strict) return { value: text, rejected: false };

        const wanted = normalize(text);
        const match = options.find((option) => normalize(option) === wanted);
        return match !== undefined
            ? { value: match, rejected: false }
            : { value: original, rejected: true };
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = { filterOptions, resolveCommit };
    }
    if (typeof document === 'undefined') return;

    // ---------------------------------------------------------------- DOM part

    const SEARCH_HINT = 'พิมพ์เพื่อค้นหา…';
    const GAP = 2;
    const MIN_LIST_WIDTH = 240;
    const MAX_LIST_HEIGHT = 320;

    let session = null;
    let sessionSeq = 0;

    // After Enter/Tab saves a cell, jspreadsheet keeps handling the same key
    // (moves down, may insert a row) and re-selects the cell on the way; pages
    // that open the editor on selection would then reopen the cell just saved.
    // The guard refuses that one reopen and lasts only for this key event.
    let reopenGuard = null;

    function guardReopen(cell) {
        reopenGuard = cell;
        setTimeout(() => {
            if (reopenGuard === cell) reopenGuard = null;
        }, 0);
    }

    function markCell(cell) {
        cell.classList.add('eb-dropdown-cell');
    }

    function cellValue(table, cell) {
        const x = parseInt(cell.getAttribute('data-x'), 10);
        const y = parseInt(cell.getAttribute('data-y'), 10);
        if (table && typeof table.getValueFromCoords === 'function' && !isNaN(x) && !isNaN(y)) {
            const value = table.getValueFromCoords(x, y);
            if (value !== undefined && value !== null) return String(value).trim();
        }
        return (cell.innerText || '').trim();
    }

    function appendHighlighted(target, text, query) {
        const needle = query.trim().toLowerCase();
        const at = needle ? text.toLowerCase().indexOf(needle) : -1;
        if (at < 0) {
            target.textContent = text;
            return;
        }
        const strong = document.createElement('strong');
        strong.textContent = text.slice(at, at + needle.length);
        target.append(text.slice(0, at), strong, text.slice(at + needle.length));
    }

    function render() {
        const s = session;
        const query = s.input.value;
        const { items, truncated } = filterOptions(s.options, query);
        s.items = items;

        const fragment = document.createDocumentFragment();
        items.forEach((item, index) => {
            const option = document.createElement('div');
            option.className = 'eb-picker-option';
            option.id = `${s.id}-${index}`;
            option.setAttribute('role', 'option');
            option.dataset.index = String(index);
            const isCurrent = item === s.original;
            option.setAttribute('aria-selected', isCurrent ? 'true' : 'false');
            if (isCurrent) option.classList.add('is-current');
            appendHighlighted(option, item, query);
            fragment.appendChild(option);
        });
        if (items.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'eb-picker-note';
            empty.textContent = s.options.length ? 'ไม่พบรายการ' : 'ไม่มีรายการให้เลือก';
            fragment.appendChild(empty);
        } else if (truncated) {
            const more = document.createElement('div');
            more.className = 'eb-picker-note';
            more.textContent = `แสดง ${RENDER_LIMIT} รายการแรก พิมพ์เพิ่มเพื่อกรอง`;
            fragment.appendChild(more);
        }
        s.list.replaceChildren(fragment);

        // With nothing typed, start on the current value; once the user types,
        // start on an exact match, else the first match, so Enter picks it.
        // (Free-text columns keep typed text that matches nothing, or when the
        // user leaves the cell without Enter.)
        let active = -1;
        if (query.trim() === '') {
            active = items.indexOf(s.original);
        } else if (items.length) {
            const wanted = normalize(query);
            active = Math.max(0, items.findIndex((item) => normalize(item) === wanted));
        }
        setActive(active, true);
    }

    function setActive(index, center) {
        const s = session;
        const previous = s.list.querySelector('.eb-picker-option.is-active');
        if (previous) previous.classList.remove('is-active');
        s.active = index;
        if (index < 0) {
            s.input.removeAttribute('aria-activedescendant');
            return;
        }
        const option = s.list.children[index];
        if (!option) return;
        option.classList.add('is-active');
        s.input.setAttribute('aria-activedescendant', option.id);
        scrollListTo(s.list, option, center);
    }

    // Scrolls only the list (scrollIntoView would also scroll the page).
    function scrollListTo(list, option, center) {
        const top = option.offsetTop;
        const bottom = top + option.offsetHeight;
        if (center) {
            list.scrollTop = top - (list.clientHeight - option.offsetHeight) / 2;
        } else if (top < list.scrollTop) {
            list.scrollTop = top;
        } else if (bottom > list.scrollTop + list.clientHeight) {
            list.scrollTop = bottom - list.clientHeight;
        }
    }

    function position() {
        const s = session;
        if (!s) return;
        s.raf = 0;
        if (!s.input.isConnected) {
            teardown();
            return;
        }
        const rect = s.cell.getBoundingClientRect();
        const viewportH = window.innerHeight;
        const viewportW = document.documentElement.clientWidth;
        const below = viewportH - rect.bottom - GAP - 8;
        const above = rect.top - GAP - 8;
        const openUp = below < 180 && above > below;
        const room = Math.max(120, Math.min(MAX_LIST_HEIGHT, openUp ? above : below));
        const width = Math.min(Math.max(rect.width, MIN_LIST_WIDTH), viewportW - 16);

        const style = s.list.style;
        style.width = `${width}px`;
        style.maxHeight = `${room}px`;
        style.left = `${Math.max(8, Math.min(rect.left, viewportW - width - 8))}px`;
        if (openUp) {
            style.top = '';
            style.bottom = `${viewportH - rect.top + GAP}px`;
        } else {
            style.bottom = '';
            style.top = `${rect.bottom + GAP}px`;
        }
    }

    function schedulePosition() {
        if (session && !session.raf) session.raf = requestAnimationFrame(position);
    }

    function teardown() {
        const s = session;
        if (!s) return;
        session = null;
        if (s.raf) cancelAnimationFrame(s.raf);
        s.observer.disconnect();
        window.removeEventListener('scroll', schedulePosition, true);
        window.removeEventListener('resize', schedulePosition);
        s.list.remove();
    }

    // The jspreadsheet instance that owns the cell: config.table() when given,
    // otherwise the sheet's root element (jexcel stores itself on it).
    function resolveTable(cfg, cell) {
        if (cfg.table) return cfg.table();
        const root = cell.closest('.jexcel_container');
        return root ? root.jexcel || null : null;
    }

    function tableOf(s) {
        return resolveTable(s.cfg, s.cell);
    }

    function commit() {
        const s = session;
        if (!s) return;
        const table = tableOf(s);
        if (table && table.edition) table.closeEditor(s.cell, true);
        else teardown();
    }

    function cancel() {
        const s = session;
        if (!s) return;
        teardown();
        const table = tableOf(s);
        if (table && table.edition) table.closeEditor(s.cell, false);
    }

    function onKeyDown(e) {
        const s = session;
        if (!s) return;
        const count = s.items.length;
        switch (e.key) {
            case 'ArrowDown':
            case 'ArrowUp':
                e.preventDefault();
                e.stopPropagation();
                if (count) {
                    const step = e.key === 'ArrowDown' ? 1 : -1;
                    const from = s.active < 0 ? (step > 0 ? -1 : count) : s.active;
                    setActive(Math.max(0, Math.min(count - 1, from + step)), false);
                }
                break;
            case 'Enter':
                e.preventDefault();
                if (s.active >= 0) s.picked = s.items[s.active];
                guardReopen(s.cell);
                commit();
                break;
            case 'Tab':
                // jspreadsheet saves and moves to the next cell; just record the pick.
                if (s.active >= 0) s.picked = s.items[s.active];
                guardReopen(s.cell);
                break;
            case 'Escape':
                e.preventDefault();
                cancel();
                break;
            default:
                break;
        }
    }

    function onListMouseDown(e) {
        // Keep focus in the input so blur does not close the editor first, and
        // keep jspreadsheet's document mousedown (which closes the editor on any
        // press outside the sheet) from seeing presses on the list or its scrollbar.
        e.preventDefault();
        e.stopPropagation();
        const s = session;
        const option = e.target.closest('.eb-picker-option');
        if (!s || !option || e.button !== 0) return;
        s.picked = s.items[parseInt(option.dataset.index, 10)];
        commit();
    }

    function onListMouseMove(e) {
        const option = e.target.closest('.eb-picker-option');
        if (session && option) {
            const index = parseInt(option.dataset.index, 10);
            if (index !== session.active) setActive(index, false);
        }
    }

    function warnRejected(cfg, typed, cell) {
        const text = typeof cfg.rejectMessage === 'function'
            ? cfg.rejectMessage(typed, cell)
            : (cfg.rejectMessage || `กรุณาเลือก${cfg.label}จากรายการเท่านั้น`);
        if (typeof global.Swal !== 'undefined') {
            global.Swal.fire({
                toast: true,
                position: 'top-end',
                icon: 'warning',
                title: 'แจ้งเตือน',
                text,
                showConfirmButton: false,
                timer: 3000,
            });
        }
    }

    function open(cfg, cell) {
        teardown();
        const table = resolveTable(cfg, cell);

        if (cell === reopenGuard || (cfg.beforeOpen && cfg.beforeOpen(cell) === false)) {
            setTimeout(() => {
                if (table && table.edition && table.edition[0] === cell) table.closeEditor(cell, false);
            }, 0);
            return;
        }

        const options = (typeof cfg.options === 'function' ? cfg.options(cell) : cfg.options) || [];
        const original = cellValue(table, cell);
        const rect = cell.getBoundingClientRect();
        const id = `eb-picker-${++sessionSeq}`;

        const input = document.createElement('input');
        input.type = 'text';
        input.className = 'jexcel_editor eb-picker-input';
        input.autocomplete = 'off';
        input.spellcheck = false;
        input.placeholder = original ? `${SEARCH_HINT} (เดิม: ${original})` : SEARCH_HINT;
        input.style.width = `${rect.width}px`;
        input.style.height = `${rect.height - 2}px`;
        input.style.minHeight = `${rect.height - 2}px`;
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-expanded', 'true');
        input.setAttribute('aria-controls', id);
        input.setAttribute('aria-label', `ค้นหา${cfg.label}`);

        const list = document.createElement('div');
        list.className = 'eb-picker-list';
        list.id = id;
        list.setAttribute('role', 'listbox');
        list.setAttribute('aria-label', cfg.label);

        cell.classList.add('editor');
        cell.innerHTML = '';
        cell.appendChild(input);
        document.body.appendChild(list);

        // The input leaving the page (cancel restoring the cell, or its row or
        // sheet being removed) is the one reliable signal to drop the list.
        const observer = new MutationObserver(() => {
            if (session && session.input === input && !input.isConnected) teardown();
        });
        observer.observe(cell.closest('.jexcel_container') || cell.parentNode || cell, { childList: true, subtree: true });

        session = { cfg, cell, input, list, options, original, id, items: [], active: -1, picked: null, raf: 0, observer };

        input.addEventListener('input', () => {
            if (!session || session.input !== input) return;
            session.picked = null;
            render();
        });
        input.addEventListener('keydown', onKeyDown);
        input.addEventListener('blur', () => {
            if (!session || session.input !== input) return;
            commit();
        });
        list.addEventListener('mousedown', onListMouseDown);
        list.addEventListener('mousemove', onListMouseMove);
        window.addEventListener('scroll', schedulePosition, true);
        window.addEventListener('resize', schedulePosition);

        position();
        input.focus();
        render();
    }

    function finish(cfg, cell, save) {
        const s = session;
        if (!s || s.cell !== cell || save === false) {
            // Nothing of ours to save (or a cancel): keep the stored value.
            if (s && s.cell === cell) teardown();
            return cellValue(resolveTable(cfg, cell), cell);
        }
        const typed = s.input.value;
        const result = resolveCommit({
            typed,
            picked: s.picked,
            original: s.original,
            strict: s.cfg.strict,
            options: s.options,
        });
        teardown();
        if (result.rejected) warnRejected(s.cfg, typed.trim(), cell);
        if (s.cfg.afterCommit) setTimeout(s.cfg.afterCommit, 0);
        return result.value;
    }

    function editor(config) {
        const cfg = Object.assign({
            table: null,
            options: [],
            strict: false,
            label: 'รายการ',
            rejectMessage: null,
            beforeOpen: null,
            afterCommit: null,
        }, config);
        if (cfg.table !== null && typeof cfg.table !== 'function') throw new Error('EbCellPicker.editor: config.table must be a function');

        return {
            createCell(cell) {
                markCell(cell);
                return cell;
            },
            updateCell(cell, value) {
                markCell(cell);
                cell.innerText = value || '';
                return value;
            },
            setValue(cell, value) {
                markCell(cell);
                cell.innerText = value || '';
            },
            openEditor(cell) {
                open(cfg, cell);
            },
            closeEditor(cell, save) {
                return finish(cfg, cell, save);
            },
        };
    }

    // One click on a picker cell opens it (jspreadsheet alone needs a double
    // click). A single delegated listener covers every sheet on every page.
    document.addEventListener('click', (e) => {
        if (e.button !== 0 || !(e.target instanceof Element)) return;
        const cell = e.target.closest('td.eb-dropdown-cell');
        if (!cell || cell.classList.contains('editor') || cell.classList.contains('readonly')) return;
        const root = cell.closest('.jexcel_container');
        const table = root ? root.jexcel : null;
        if (!table || table.edition || typeof table.openEditor !== 'function') return;
        table.openEditor(cell, false);
    });

    global.EbCellPicker = { editor, filterOptions, resolveCommit };
})(typeof window !== 'undefined' ? window : this);
