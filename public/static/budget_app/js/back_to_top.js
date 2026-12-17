/* ==========================================================================
   "Back to top" button for every page using layouts/app.blade.php.
   Shown once the top of the page (a 320px sentinel) has
   scrolled out of view. IntersectionObserver avoids running code on every
   scroll event; a throttled scroll listener covers older browsers.
   ========================================================================== */
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        const button = document.getElementById('ebBackToTop');
        const sentinel = document.getElementById('ebTopSentinel');
        if (!button || !sentinel) return;

        const setVisible = (visible) => button.classList.toggle('is-visible', visible);

        if ('IntersectionObserver' in window) {
            new IntersectionObserver(function (entries) {
                setVisible(!entries[0].isIntersecting);
            }).observe(sentinel);
        } else {
            let ticking = false;
            window.addEventListener('scroll', function () {
                if (ticking) return;
                ticking = true;
                window.requestAnimationFrame(function () {
                    setVisible(window.scrollY > 320);
                    ticking = false;
                });
            }, { passive: true });
        }

        button.addEventListener('click', function () {
            const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            window.scrollTo({ top: 0, behavior: reduceMotion ? 'auto' : 'smooth' });

            // The button hides at the top, so hand keyboard focus to the page content.
            const main = document.querySelector('#layoutSidenav_content main');
            if (main) {
                if (!main.hasAttribute('tabindex')) main.setAttribute('tabindex', '-1');
                main.focus({ preventScroll: true });
            }
        });
    });
})();
