{{--
    Stand-alone layout for the user manual (/manual): no navbar, no sidebar, the manual fills the window.
    It opens in its own tab from the navbar "คู่มือ" button, so it needs no session timers or app scripts.
    Keeps the app's theme (localStorage 'app-theme') and the back-to-top button.
--}}
<!DOCTYPE html>
<html lang="th">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />
        <title>@yield('title', 'E-Budget')</title>
        <link rel="preload" as="font" type="font/otf" href="{{ asset('static/budget_app/assets/fonts/metropolis/Metropolis-Regular.otf') }}" crossorigin>
        <link rel="preload" as="font" type="font/otf" href="{{ asset('static/budget_app/assets/fonts/metropolis/Metropolis-SemiBold.otf') }}" crossorigin>
        <link href="{{ asset('static/budget_app/css/styles.css') }}?v=20261120_03" rel="stylesheet" />
        <link href="{{ asset('static/budget_app/css/theme-override.css') }}?v=20261120_01" rel="stylesheet" />
        <link href="{{ asset('static/budget_app/css/polish.css') }}?v=20261218_01" rel="stylesheet" />
        @yield('extra_css')
        <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('static/budget_app/assets/img/favicon-32.png') }}?v=20261217_01" />
        <link rel="icon" type="image/svg+xml" href="{{ asset('static/budget_app/assets/img/favicon.svg') }}?v=20261217_01" />
        <link rel="apple-touch-icon" href="{{ asset('static/budget_app/assets/img/apple-touch-icon.png') }}?v=20261217_01" />
        <script defer src="https://cdnjs.cloudflare.com/ajax/libs/feather-icons/4.29.0/feather.min.js" crossorigin="anonymous"></script>
    </head>
    <body class="manual-standalone">
        <div id="ebTopSentinel" aria-hidden="true"></div>
        <script>
            // Same theme as the app (set from its navbar), applied before paint to prevent a flash.
            (function () {
                const savedTheme = localStorage.getItem('app-theme') || 'auto';
                let activeTheme = savedTheme;
                if (savedTheme === 'auto') {
                    activeTheme = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
                }
                if (activeTheme === 'dark') {
                    document.body.classList.add('theme-dark');
                } else if (savedTheme === 'flat') {
                    document.body.classList.add('theme-flat');
                }
            })();
        </script>
        <main>@yield('content')</main>
        <script>
            // feather.min.js is deferred, so it has run by DOMContentLoaded.
            document.addEventListener('DOMContentLoaded', function () {
                if (window.feather) window.feather.replace();
            });
        </script>
        @yield('extra_js')
        <button type="button" id="ebBackToTop" class="eb-back-to-top" aria-label="เลื่อนไปด้านบนสุด" title="เลื่อนไปด้านบนสุด">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 19V5M5 12l7-7 7 7"/></svg>
        </button>
        <script src="{{ asset('static/budget_app/js/back_to_top.js') }}?v=20261217_02" defer></script>
    </body>
</html>
