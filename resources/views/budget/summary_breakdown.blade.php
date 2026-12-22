@extends('layouts.app')

@section('title', 'E-Budget Summary · '.$report_title)

@section('extra_css')
<link rel="stylesheet" href="{{ asset('static/budget_app/vendor/tom-select/tom-select.bootstrap5.min.css') }}" />
<link rel="stylesheet" href="{{ asset('static/budget_app/css/fullscreen_panel.css') }}?v=20261218_01" />
<link rel="stylesheet" href="{{ asset('static/budget_app/css/summary_menu.css') }}?v=20261222_02" />
<link rel="stylesheet" href="{{ asset('static/budget_app/css/summary.css') }}?v=20261222_03" />
<link rel="stylesheet" href="{{ asset('static/budget_app/css/summary_breakdown.css') }}?v=20261218_01" />
@endsection

@section('content')
@php
    // Follows the year dropdown: summary_menu.js rewrites each [data-year-offset] as year + offset.
    $yearLine = new \Illuminate\Support\HtmlString(
        'ปีงบประมาณ <span data-year-offset="'.\App\Services\SummaryService::LABEL_YEAR_OFFSET.'">'.e($year_label).'</span>'
    );
@endphp
<header class="page-header page-header-dark summary-hero">
    <div class="container-fluid px-4">
        <div class="page-header-content pt-4">
            <div class="row align-items-center justify-content-between">
                <div class="col-auto mt-2">
                    <h1 class="page-header-title">
                        <div class="page-header-icon"><i data-feather="pie-chart"></i></div>
                        Summary · {{ $report_title }}
                    </h1>
                    <div class="page-header-subtitle">{{ $yearLine }}</div>
                </div>
                <div class="col-12 col-xl-auto mt-3 mt-xl-0">
                    @include('budget.partials.summary_actions')
                </div>
            </div>
            @include('budget.partials.summary_menu', ['active' => $report])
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
                        @include('budget.partials.summary_fullscreen_button')
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div id="summary-report" class="summary-report" data-eb-fullscreen>
        @include('budget.partials.summary_fullscreen_bar', ['active' => $report, 'subtitle' => $yearLine])

        <div id="summary-error" class="alert alert-danger d-none" role="alert"></div>

        <div id="bd-kpis" class="row g-3 mb-3" aria-live="polite"></div>

        <div class="position-relative">
            <div id="summary-loading" class="summary-loading bd-loading d-none">
                <div class="spinner-border text-primary" role="status"><span class="visually-hidden">กำลังโหลด</span></div>
            </div>
            <div id="bd-sections">
                <div class="card shadow-sm mb-4"><div class="card-body bd-idle">กรุณาเลือกสาขาเพื่อแสดงข้อมูล</div></div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('extra_js')
<script src="{{ asset('static/budget_app/vendor/tom-select/tom-select.complete.min.js') }}"></script>
<script src="{{ asset('static/budget_app/js/fullscreen_panel.js') }}?v=20261222_02"></script>
<script src="{{ asset('static/budget_app/js/summary_menu.js') }}?v=20261222_01"></script>
<script src="{{ asset('static/budget_app/js/summary_breakdown.js') }}?v=20261218_02" id="summary-script"
    data-api-url="{{ route('api_summary_breakdown_data', $report) }}"
    data-export-url="{{ route('api_summary_breakdown_export', $report) }}"
    data-report="{{ $report_menu }}"></script>
@endsection
