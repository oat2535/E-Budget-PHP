{{-- Summary menu buttons. $active: 'overview', a BudgetBreakdownService report slug, or null on the landing page.
     summary_menu.js carries the chosen branch / cost center along when switching pages. --}}
@php
    $summaryMenu = ['overview' => ['label' => 'OVERVIEW', 'url' => route('budget_summary_overview')]];
    foreach (\App\Services\BudgetBreakdownService::REPORTS as $menuSlug => $menuReport) {
        $summaryMenu[$menuSlug] = ['label' => $menuReport['menu'], 'url' => route('budget_summary_breakdown', $menuSlug)];
    }
@endphp
<nav class="bd-tabs mt-3" aria-label="เมนู Summary">
    @foreach($summaryMenu as $menuKey => $menuItem)
    <a class="bd-tab {{ ($active ?? null) === $menuKey ? 'active' : '' }}" href="{{ $menuItem['url'] }}" data-keep-filters
        @if(($active ?? null) === $menuKey) aria-current="page" @endif>{{ $menuItem['label'] }}</a>
    @endforeach
</nav>
