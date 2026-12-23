@extends('layouts.app')

@section('title', 'E-Budget Add Budget')

@section('extra_css')
<link rel="stylesheet" href="{{ asset('static/budget_app/css/summary_menu.css') }}?v=20261223_01" />
<link rel="stylesheet" href="{{ asset('static/budget_app/css/add_budget.css') }}?v=20261223_05" />
@endsection

{{-- $groups: App\Support\AddBudgetMenu::groups() for this user; $current: the group picked by ?group=, or null.
     Row 1 picks a group; once one is picked, row 2 lists its forms (the same rows as a form's menu,
     partials/add_budget_menu). The card below only says what to do next. No JS needed. --}}
@section('content')
<header class="page-header page-header-dark bg-gradient-primary-to-secondary pb-10">
    <div class="container-fluid px-4">
        <div class="page-header-content pt-4">
            <h1 class="page-header-title mt-2">
                <div class="page-header-icon"><i data-feather="plus-circle"></i></div>
                Add Budget
            </h1>
            <div class="page-header-subtitle">เลือกประเภทเอกสารงบประมาณที่ต้องการสร้าง</div>
            <nav class="bd-tabs mt-3" aria-label="ประเภทเอกสาร">
                @foreach($groups as $group)
                @php $isCurrent = $current && $current['key'] === $group['key']; @endphp
                <a class="bd-tab ab-tab ab-tab--{{ $group['key'] }} {{ $isCurrent ? 'active' : '' }}"
                   href="{{ route('budget_add_home', ['group' => $group['key']]) }}"
                   @if($isCurrent) aria-current="page" @endif>{{ $group['label'] }}</a>
                @endforeach
            </nav>
            @if($current)
            <nav class="ab-forms ab-group--{{ $current['key'] }}" data-ab-row="forms" aria-label="เอกสารในกลุ่ม {{ $current['label'] }}">
                @foreach($current['items'] as $item)
                <a class="ab-form" href="{{ route($item['route']) }}"><i data-feather="{{ $item['icon'] }}" aria-hidden="true"></i>{{ $item['label'] }}</a>
                @endforeach
            </nav>
            @endif
        </div>
    </div>
</header>

<div class="container-fluid px-4 mt-n10">
    <div class="card shadow-sm mb-4 ab-home">
        <div class="card-body p-4">
            @if($current)
            <div class="ab-empty" data-ab-pick-form="{{ $current['key'] }}">
                <span class="ab-empty-icon" aria-hidden="true"><i data-feather="arrow-up"></i></span>
                <h2 class="ab-empty-title">เลือกเอกสารในกลุ่ม <span class="ab-empty-chip ab-tab--{{ $current['key'] }}">{{ $current['label'] }}</span> จากแถบด้านบน</h2>
                <p class="ab-empty-text">{{ $current['text'] }} ({{ count($current['items']) }} รายการ)</p>
            </div>
            @else
            <div class="ab-empty" data-ab-empty>
                <span class="ab-empty-icon" aria-hidden="true"><i data-feather="mouse-pointer"></i></span>
                <h2 class="ab-empty-title">ยังไม่ได้เลือกประเภทเอกสาร</h2>
                <p class="ab-empty-text">กดปุ่ม
                    @foreach($groups as $group)<span class="ab-empty-chip ab-tab--{{ $group['key'] }}">{{ $group['label'] }}</span>@if(! $loop->last) {{ $loop->remaining === 1 ? 'หรือ' : '' }} @endif
                    @endforeach
                    ด้านบน แล้วเลือกเอกสารที่ต้องการสร้าง Budget</p>
            </div>
            @endif
        </div>
    </div>
</div>
@endsection
