{{-- Summary menu buttons. $active: 'dashboard', 'overview', a BudgetBreakdownService report slug, or null on the landing page.
     $keep_fullscreen: id of the fullscreen panel this copy sits in (a fullscreen bar); while it is fullscreen its links
     ask the next page to open its own panel fullscreen too (fullscreen_panel.js): the Dashboard's table or a Summary report. Omitted for the page header copy. summary_menu.js carries the chosen filters along when switching pages. --}}
@php
    // panel: id of the fullscreen panel on that page.
    $summaryMenu = [
        'dashboard' => ['label' => 'DASHBOARD', 'url' => route('budget_dashboard'), 'panel' => 'dashboard-matrix-card'],
        'overview' => ['label' => 'OVERVIEW', 'url' => route('budget_summary_overview'), 'panel' => 'summary-report'],
    ];
    foreach (\App\Services\BudgetBreakdownService::REPORTS as $menuSlug => $menuReport) {
        $summaryMenu[$menuSlug] = ['label' => $menuReport['menu'], 'url' => route('budget_summary_breakdown', $menuSlug), 'panel' => 'summary-report'];
    }
@endphp
@php($keepFullscreen = $keep_fullscreen ?? null)
<nav class="bd-tabs {{ $keepFullscreen ? 'bd-tabs--bar' : 'mt-3' }}" aria-label="{{ $keepFullscreen ? 'เมนู Summary (เต็มหน้าจอ)' : 'เมนู Summary' }}">
    @foreach($summaryMenu as $menuKey => $menuItem)
    <a class="bd-tab {{ ($active ?? null) === $menuKey ? 'active' : '' }}" href="{{ $menuItem['url'] }}" data-keep-filters
        @if($keepFullscreen) data-eb-fullscreen-keep="{{ $keepFullscreen }}" data-eb-fullscreen-target="{{ $menuItem['panel'] }}" @endif
        @if(($active ?? null) === $menuKey) aria-current="page" @endif>{{ $menuItem['label'] }}</a>
    @endforeach
</nav>
