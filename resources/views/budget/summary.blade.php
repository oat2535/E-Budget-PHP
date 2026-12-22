@extends('layouts.app')

@section('title', 'E-Budget Summary · Overview')

@section('extra_css')
<link rel="stylesheet" href="{{ asset('static/budget_app/vendor/tom-select/tom-select.bootstrap5.min.css') }}" />
<link rel="stylesheet" href="{{ asset('static/budget_app/css/fullscreen_panel.css') }}?v=20261218_01" />
<link rel="stylesheet" href="{{ asset('static/budget_app/css/summary_menu.css') }}?v=20261222_02" />
<link rel="stylesheet" href="{{ asset('static/budget_app/css/summary.css') }}?v=20261222_03" />
@endsection

@section('content')
@php
    // Labels follow the year dropdown: summary_menu.js rewrites each [data-year-offset] as year + offset.
    $currentOffset = \App\Services\SummaryService::LABEL_YEAR_OFFSET;
    $previousOffset = $currentOffset - 1;
    $yearLine = new \Illuminate\Support\HtmlString(
        'เปรียบเทียบงบประมาณปี <span data-year-offset="'.$currentOffset.'">'.e($current_label).'</span>'
        .' กับปี <span data-year-offset="'.$previousOffset.'">'.e($previous_label).'</span>'
    );
@endphp
<header class="page-header page-header-dark summary-hero">
    <div class="container-fluid px-4">
        <div class="page-header-content pt-4">
            <div class="row align-items-center justify-content-between">
                <div class="col-auto mt-2">
                    <h1 class="page-header-title">
                        <div class="page-header-icon"><i data-feather="pie-chart"></i></div>
                        Summary · Overview
                    </h1>
                    <div class="page-header-subtitle">{{ $yearLine }}</div>
                </div>
                <div class="col-12 col-xl-auto mt-3 mt-xl-0">
                    @include('budget.partials.summary_actions')
                </div>
            </div>
            @include('budget.partials.summary_menu', ['active' => 'overview'])
        </div>
    </div>
</header>

<div class="container-fluid px-4 mt-n5">
    <div class="card shadow-sm mb-3 summary-filters">
        <div class="card-body py-3">
            <div class="row g-3 align-items-end">
                @include('budget.partials.summary_filter_fields')
                <div class="col-12 col-md-3 col-lg-5">
                    <div class="summary-filter-aside">
                        <div id="summary-notes" class="summary-filter-aside-note d-flex flex-wrap gap-1 justify-content-md-end"></div>
                        @include('budget.partials.summary_fullscreen_button')
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div id="summary-report" class="summary-report" data-eb-fullscreen>
        @include('budget.partials.summary_fullscreen_bar', ['active' => 'overview', 'subtitle' => $yearLine])

        <div id="summary-error" class="alert alert-danger d-none" role="alert"></div>
        <div id="summary-no-previous" class="alert alert-info d-none" role="status">
            <i class="fas fa-info-circle me-1"></i>
            ไม่มียอดปี <span data-year-offset="{{ $previousOffset }}">{{ $previous_label }}</span> ให้เทียบ (ยังไม่มี GL Actual Template หรือกำลังกรอง Cost Center ซึ่ง Actual ไม่ได้แยกตาม) จึงแสดงเฉพาะยอดปี <span data-year-offset="{{ $currentOffset }}">{{ $current_label }}</span>
        </div>

        <div id="summary-cards" class="row g-3 mb-3" aria-live="polite"></div>

        <div class="card shadow-sm mb-4">
            <div class="card-body p-0 position-relative">
                <div id="summary-loading" class="summary-loading d-none">
                    <div class="spinner-border text-primary" role="status"><span class="visually-hidden">กำลังโหลด</span></div>
                </div>
                <div class="summary-scroll">
                    <table class="table table-sm summary-table mb-0">
                        <thead>
                            <tr>
                                <th rowspan="2" scope="col" class="summary-label">รายละเอียด</th>
                                <th colspan="2" scope="colgroup" class="summary-group summary-head-previous">ปี <span data-year-offset="{{ $previousOffset }}">{{ $previous_label }}</span></th>
                                <th colspan="2" scope="colgroup" class="summary-group summary-head-current">ปี <span data-year-offset="{{ $currentOffset }}">{{ $current_label }}</span></th>
                                <th colspan="2" scope="colgroup" class="summary-group">ผลต่าง</th>
                            </tr>
                            <tr>
                                <th scope="col" class="summary-head-previous">ยอด (บาท)</th>
                                <th scope="col" class="summary-head-previous">สัดส่วน</th>
                                <th scope="col" class="summary-head-current">ยอด (บาท)</th>
                                <th scope="col" class="summary-head-current">สัดส่วน</th>
                                <th scope="col">ยอด (บาท)</th>
                                <th scope="col">% การเปลี่ยน</th>
                            </tr>
                        </thead>
                        <tbody id="summary-body">
                            <tr><td colspan="7" class="summary-idle">กรุณาเลือกสาขาเพื่อแสดงข้อมูล</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('extra_js')
<script src="{{ asset('static/budget_app/vendor/tom-select/tom-select.complete.min.js') }}"></script>
<script src="{{ asset('static/budget_app/js/fullscreen_panel.js') }}?v=20261222_02"></script>
<script src="{{ asset('static/budget_app/js/summary_menu.js') }}?v=20261222_01"></script>
<script src="{{ asset('static/budget_app/js/summary.js') }}?v=20261218_02" data-api-url="{{ route('api_summary_data') }}" data-export-url="{{ route('api_summary_export') }}" id="summary-script"></script>
@endsection
