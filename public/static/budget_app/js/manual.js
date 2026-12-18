/* ==========================================================================
   User manual page (/manual)

   - Search: filters the section cards and the table of contents as the user
     types (debounced). Text is compared the same way as the cell pickers
     (eb_cell_picker.js): Unicode NFKC, lower case, trimmed.
   - The table of contents highlights the section (and sub-heading) being read
     (IntersectionObserver, no scroll listener).
   - Opening /manual#id (the navbar button) lands on that section.
   - Picking an entry (any #id change) highlights it in the contents and flashes
     the heading, so the reader sees where they landed even near the page end.
   ========================================================================== */
(function () {
    'use strict';

    const DEBOUNCE_MS = 150;
    // Distance from the top of the window to the line the reader is on (the manual has no navbar).
    const READING_LINE_PX = 48;

    const normalize = (value) => String(value ?? '').normalize('NFKC').toLowerCase().trim();

    function init() {
        const search = document.getElementById('manual-search');
        const toc = document.getElementById('manual-toc');
        const empty = document.getElementById('manual-no-results');
        const sections = Array.from(document.querySelectorAll('.manual-section'));
        if (!search || !toc || !empty || sections.length === 0) return;

        const tocLink = (id) => toc.querySelector('a[href="#' + CSS.escape(id) + '"]');

        // Indexed once: each section's text and, inside it, each sub-heading's part
        // (the heading and everything up to the next sub-heading).
        const index = sections.map((section) => {
            const headings = Array.from(section.querySelectorAll('.manual-content h3[id]'));
            const parts = headings.map((heading) => {
                let text = heading.textContent;
                for (let el = heading.nextElementSibling; el && el.tagName !== 'H3'; el = el.nextElementSibling) {
                    text += ' ' + el.textContent;
                }
                return { heading: heading, item: tocLink(heading.id)?.closest('li') || null, text: normalize(text) };
            });
            return {
                section: section,
                item: toc.querySelector('[data-toc-section="' + CSS.escape(section.id) + '"]'),
                title: normalize(section.querySelector('.manual-section-title')?.textContent),
                text: normalize(section.textContent),
                parts: parts,
            };
        });

        bindSearch(search, empty, index);
        const setActive = bindActiveEntry(toc, index, tocLink);
        bindJumps(index, setActive);
        openAtHash();
    }

    function bindSearch(search, empty, index) {
        function apply() {
            const query = normalize(search.value);
            let shown = 0;
            index.forEach((entry) => {
                const match = query === '' || entry.text.includes(query);
                entry.section.hidden = !match;
                if (entry.item) entry.item.hidden = !match;
                // Inside a matching section keep the sub-headings that match, or all of them when the title does.
                const keepAll = query === '' || entry.title.includes(query);
                entry.parts.forEach((part) => {
                    if (part.item) part.item.hidden = !keepAll && !part.text.includes(query);
                });
                if (match) shown++;
            });
            empty.hidden = shown > 0;
        }

        let timer = null;
        search.addEventListener('input', () => {
            clearTimeout(timer);
            timer = setTimeout(apply, DEBOUNCE_MS);
        });
        search.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && search.value !== '') {
                search.value = '';
                clearTimeout(timer);
                apply();
            }
        });
    }

    function bindActiveEntry(toc, index, tocLink) {
        const inView = new Set();
        let activeLinks = [];

        function setActive(sectionId, headingId) {
            activeLinks.forEach((link) => {
                link.classList.remove('active');
                link.removeAttribute('aria-current');
            });
            // Only the entry being read: the sub-heading when there is one, otherwise the section.
            activeLinks = [headingId ? tocLink(headingId) : tocLink(sectionId)].filter(Boolean);
            activeLinks.forEach((link) => link.classList.add('active'));
            const current = activeLinks[activeLinks.length - 1];
            if (!current) return;
            current.setAttribute('aria-current', 'location');

            // Keep the entry visible when the table of contents scrolls on its own (wide screens).
            if (toc.scrollHeight > toc.clientHeight) {
                const box = toc.getBoundingClientRect();
                const at = current.getBoundingClientRect();
                if (at.top < box.top || at.bottom > box.bottom) {
                    toc.scrollTop += at.top - box.top - box.height / 2;
                }
            }
        }

        function refresh() {
            const entry = index.find((e) => !e.section.hidden && inView.has(e.section));
            if (!entry) return;
            let headingId = null;
            for (const part of entry.parts) {
                if (part.heading.getBoundingClientRect().top > READING_LINE_PX) break;
                headingId = part.heading.id;
            }
            setActive(entry.section.id, headingId);
        }

        if (!('IntersectionObserver' in window)) return setActive;

        // A band near the top of the window: a section is "being read" while it crosses this band.
        const observer = new IntersectionObserver((entries) => {
            entries.forEach((e) => (e.isIntersecting ? inView.add(e.target) : inView.delete(e.target)));
            refresh();
        }, { rootMargin: '-' + READING_LINE_PX + 'px 0px -55% 0px' });

        index.forEach((entry) => {
            observer.observe(entry.section);
            entry.parts.forEach((part) => observer.observe(part.heading));
        });

        return setActive;
    }

    /**
     * Every #id change (contents link, permalink, back/forward): mark that entry active and flash
     * its heading. The scroll observer alone misses jumps between nearby headings.
     */
    function bindJumps(index, setActive) {
        function onJump() {
            let id = '';
            try {
                id = decodeURIComponent(window.location.hash.slice(1));
            } catch (_) {
                return;
            }
            for (const entry of index) {
                const part = entry.parts.find((p) => p.heading.id === id);
                if (entry.section.id !== id && !part) continue;
                setActive(entry.section.id, part ? id : null);
                flash(part ? part.heading : entry.section.querySelector('.manual-section-title'));
                return;
            }
        }
        window.addEventListener('hashchange', onJump);
        // Picking the entry that is already in the URL fires no hashchange: flash it anyway.
        document.getElementById('manual-toc').addEventListener('click', (event) => {
            const link = event.target.closest('a[href^="#"]');
            if (link && decodeURIComponent(link.getAttribute('href')) === decodeURIComponent(window.location.hash)) {
                setTimeout(onJump, 0);
            }
        });
        if (window.location.hash) onJump();
    }

    function flash(el) {
        if (!el) return;
        el.classList.remove('manual-flash');
        void el.offsetWidth; // restart the animation when the same entry is picked again
        el.classList.add('manual-flash');
        clearTimeout(el._manualFlashTimer);
        el._manualFlashTimer = setTimeout(() => el.classList.remove('manual-flash'), 1900);
    }

    /** /manual#section-id: land on the section (CSS scroll-margin-top keeps a small gap). */
    function openAtHash() {
        let id = '';
        try {
            id = decodeURIComponent(window.location.hash.slice(1));
        } catch (_) {
            return;
        }
        const target = id && document.getElementById(id);
        if (!target) return;

        target.scrollIntoView({ block: 'start' });
        // Icons and fonts can still shift the page after this; land again once everything has loaded,
        // unless the reader has already scrolled away.
        const landedAt = window.scrollY;
        window.addEventListener('load', () => {
            if (Math.abs(window.scrollY - landedAt) < 2) target.scrollIntoView({ block: 'start' });
        }, { once: true });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
