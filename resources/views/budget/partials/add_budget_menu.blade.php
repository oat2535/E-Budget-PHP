{{-- Add Budget menu under a form's title: row 1 the three groups (this form's group current, each opens the
     Add Budget page with that group picked and no form chosen), row 2 every form of this group (this one current).
     The list comes from App\Support\AddBudgetMenu, the same one the landing page uses. --}}
@php
    $abRoute = request()->route()?->getName();
    $abGroups = \App\Support\AddBudgetMenu::groups($can_access_gl_actual_template ?? \App\Services\BudgetRoleService::canAccessGlActualTemplate(request()));
    $abCurrent = \App\Support\AddBudgetMenu::groupOf((string) $abRoute, $can_access_gl_actual_template ?? \App\Services\BudgetRoleService::canAccessGlActualTemplate(request()));
@endphp
@if($abCurrent)
<nav class="ab-menu ab-group--{{ $abCurrent['key'] }}" data-ab-menu aria-label="เมนู Add Budget">
    <div class="bd-tabs" data-ab-row="groups">
        @foreach($abGroups as $group)
        <a class="bd-tab ab-tab ab-tab--{{ $group['key'] }} {{ $group['key'] === $abCurrent['key'] ? 'active' : '' }}" href="{{ route('budget_add_home', ['group' => $group['key']]) }}">{{ $group['label'] }}</a>
        @endforeach
    </div>
    <div class="ab-forms" data-ab-row="forms">
        @foreach($abCurrent['items'] as $item)
        <a class="ab-form {{ $item['route'] === $abRoute ? 'active' : '' }}" href="{{ route($item['route']) }}" @if($item['route'] === $abRoute) aria-current="page" @endif>{{ $item['label'] }}</a>
        @endforeach
    </div>
</nav>
@endif
