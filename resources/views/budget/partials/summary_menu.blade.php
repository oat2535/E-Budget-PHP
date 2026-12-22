{{-- Summary menu buttons. $active: 'dashboard', 'overview', a BudgetBreakdownService report slug, or null on the landing page.
     $keep_fullscreen: id of the fullscreen panel this copy sits in (the report's fullscreen bar); its links ask
     the next page to open that panel fullscreen too (fullscreen_panel.js). Omitted for the page header copy. summary_menu.js carries the chosen filters along when switching pages. --}}
@php
    // DASHBOARD has its own fullscreen table, so its button never asks the next page to open fullscreen.
    $summaryMenu = [
        'dashboard' => ['label' => 'DASHBOARD', 'url' => route('budget_dashboard'), 'fullscreen' => false],
        'overview' => ['label' => 'OVERVIEW', 'url' => route('budget_summary_overview')],
    ];
    foreach (\App\Services\BudgetBreakdownService::REPORTS as $menuSlug => $menuReport) {
        $summaryMenu[$menuSlug] = ['label' => $menuReport['menu'], 'url' => route('budget_summary_breakdown', $menuSlug)];
    }
@endphp
@php($keepFullscreen = $keep_fullscreen ?? null)
<nav class="bd-tabs {{ $keepFullscreen ? 'bd-tabs--bar' : 'mt-3' }}" aria-label="{{ $keepFullscreen ? 'เมนู Summary (เต็มหน้าจอ)' : 'เมนู Summary' }}">
    @foreach($summaryMenu as $menuKey => $menuItem)
    <a class="bd-tab {{ ($active ?? null) === $menuKey ? 'active' : '' }}" href="{{ $menuItem['url'] }}" data-keep-filters
        @if($keepFullscreen && ($menuItem['fullscreen'] ?? true)) data-eb-fullscreen-keep="{{ $keepFullscreen }}" @endif
        @if(($active ?? null) === $menuKey) aria-current="page" @endif>{{ $menuItem['label'] }}</a>
    @endforeach
</nav>
