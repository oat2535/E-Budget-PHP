@extends('layouts.app')

@section('title', 'E-Budget Summary · '.$report_title)

@section('extra_css')
<link rel="stylesheet" href="{{ asset('static/budget_app/vendor/tom-select/tom-select.bootstrap5.min.css') }}" />
<link rel="stylesheet" href="{{ asset('static/budget_app/css/summary.css') }}?v=20261217_02" />
<link rel="stylesheet" href="{{ asset('static/budget_app/css/summary_breakdown.css') }}?v=20261217_03" />
@endsection

@section('content')
<header class="page-header page-header-dark summary-hero">
    <div class="container-fluid px-4">
        <div class="page-header-content pt-4">
            <div class="row align-items-center justify-content-between">
                <div class="col-auto mt-2">
                    <h1 class="page-header-title">
                        <div class="page-header-icon"><i data-feather="pie-chart"></i></div>
                        Summary · {{ $report_title }}
                    </h1>
                    <div class="page-header-subtitle">ปีงบประมาณ {{ $year_label }}</div>
                </div>
                <div class="col-12 col-xl-auto mt-3 mt-xl-0">
                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" id="btn-summary-refresh" class="btn btn-light btn-sm shadow-sm fw-semibold" disabled>
                            <i class="fas fa-sync-alt me-1"></i> รีเฟรชข้อมูล
                        </button>
                        <button type="button" id="btn-summary-export" class="btn btn-success btn-sm shadow-sm fw-semibold" disabled>
                            <i class="fas fa-file-excel me-1"></i> Export Excel (.xlsx)
                        </button>
                    </div>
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
                <div class="col-12 col-md-5 col-lg-4">
                    <label for="summary-branch" class="form-label fw-semibold small mb-1">สาขา (TLPH) <span class="text-danger">*</span></label>
                    @if(! $allowed_branches)
                        <div class="alert alert-warning py-1 px-2 mb-0 small">บัญชีของท่านยังไม่ได้ตั้งค่าสาขา TLPH ในระบบ iMedX</div>
                    @elseif($is_single_branch_locked)
                        <input type="hidden" id="summary-branch" value="{{ $allowed_branches[0]['code'] }}" />
                        <div class="form-control-plaintext fw-semibold">
                            <i class="fas fa-hospital-alt text-primary me-1"></i>{{ $allowed_branches[0]['code'] }} — {{ $allowed_branches[0]['name'] }}
                        </div>
                    @else
                        <select id="summary-branch" class="form-select">
                            <option value="">-- กรุณาเลือกสาขา --</option>
                            @foreach($allowed_branches as $b)
                            <option value="{{ $b['code'] }}" @selected($b['code'] === $selected_branch)>
                                {{ ($b['is_all'] ?? false) ? $b['name'] : $b['code'].' — '.$b['name'] }}
                            </option>
                            @endforeach
                        </select>
                    @endif
                </div>
                <div class="col-12 col-md-4 col-lg-3">
                    <label for="summary-cost-center" class="form-label fw-semibold small mb-1">Cost Center <span class="text-muted fw-normal">(ศูนย์ต้นทุน)</span></label>
                    <select id="summary-cost-center" class="form-select">
                        @if(count($allowed_cost_centers) > 1)
                            <option value="ALL">-- ทั้งหมดตามสิทธิ์ --</option>
                        @endif
                        @foreach($allowed_cost_centers as $cc)
                        <option value="{{ $cc['name'] }}" @selected($cc['name'] === $selected_cost_center)>{{ $cc['name'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-3 col-lg-5 text-md-end">
                    <span class="bd-legend">“–” = ไม่มีรายการในเดือนนั้น · Total = รวม 12 เดือน</span>
                </div>
            </div>
        </div>
    </div>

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
@endsection

@section('extra_js')
<script src="{{ asset('static/budget_app/vendor/tom-select/tom-select.complete.min.js') }}"></script>
<script src="{{ asset('static/budget_app/js/summary_menu.js') }}?v=20261217_01"></script>
<script src="{{ asset('static/budget_app/js/summary_breakdown.js') }}?v=20261217_03" id="summary-script"
    data-api-url="{{ route('api_summary_breakdown_data', $report) }}"
    data-export-url="{{ route('api_summary_breakdown_export', $report) }}"
    data-report="{{ $report_menu }}"></script>
@endsection
