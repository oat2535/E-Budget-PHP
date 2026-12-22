@extends('layouts.app')


@section('title', 'E-Budget Branch Dashboard')

@section('extra_css')
<link rel="stylesheet" href="{{ asset('static/budget_app/vendor/tom-select/tom-select.bootstrap5.min.css') }}" />
<link rel="stylesheet" href="{{ asset('static/budget_app/css/fullscreen_panel.css') }}?v=20261218_01" />
<link rel="stylesheet" href="{{ asset('static/budget_app/css/summary_menu.css') }}?v=20261222_04" />
<link rel="stylesheet" href="{{ asset('static/budget_app/css/dashboard.css') }}?v=20261222_04" />
@endsection

@section('content')
<header class="page-header page-header-dark dashboard-hero-header">
    <div class="container-fluid px-4">
        <div class="page-header-content pt-4">
            <div class="row align-items-center justify-content-between">
                <div class="col-auto mt-2">
                    <h1 class="page-header-title">
                        <div class="page-header-icon"><i data-feather="bar-chart-2"></i></div>
                        E-Budget Branch Dashboard
                    </h1>
                    {{-- The Dashboard is the first Summary menu; the same buttons switch to the other Summary pages. --}}
                    @include('budget.partials.summary_menu', ['active' => 'dashboard'])
                </div>
                <div class="col-12 col-xl-auto mt-3 mt-xl-0">
                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" id="btn-dashboard-refresh" class="btn btn-light btn-sm shadow-sm fw-semibold" {{ (!$allowed_branches || (!$is_single_branch_locked && !$selected_branch)) ? 'disabled' : '' }}>
                            <i class="fas fa-sync-alt me-1"></i> รีเฟรชข้อมูล
                        </button>
                        <button type="button" id="btn-dashboard-export" class="btn btn-success btn-sm shadow-sm fw-semibold" {{ !$selected_branch ? 'disabled' : '' }}>
                            <i class="fas fa-file-excel me-1"></i> Export Excel (.xlsx)
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</header>

<div class="container-fluid px-4 mt-n5">
    <!-- Branch Filter Card (TLPH Branches Only, No Status Filter) -->
    <div class="card shadow-sm mb-3">
        <div class="card-body py-3">
            <div class="row g-3 align-items-end">
                {{-- Branch / Cost Center / Year: fullscreen_panel.js moves this block into the table header while fullscreen. --}}
                <div id="dashboard-filter-fields" class="col-12 col-lg-9" data-eb-fullscreen-fields="dashboard-matrix-card">
                <div class="row g-3 align-items-end">
                <div class="col-12 col-md-4 eb-filter-field">
                    <label for="dashboard-branch-select" class="form-label fw-semibold small mb-1" title="สาขา (TLPH)">
                        <i class="fas fa-hospital-alt eb-fs-icon" aria-hidden="true"></i>
                        <span class="eb-fs-label-text">
                            สาขา (TLPH) <span class="text-danger">*</span>
                            <span class="text-muted fw-normal">
                                {{ $can_view_all_branches ? '(เลือกดูรายสาขา หรือทุกสาขา)' : '(เลือกดูได้ครั้งละ 1 สาขา)' }}
                            </span>
                        </span>
                    </label>
                    @if(!$allowed_branches)
                        <input type="hidden" id="dashboard-branch-locked" value="" />
                        <div class="alert alert-warning py-1 px-2 mb-0 small">
                            บัญชีของท่านยังไม่ได้ตั้งค่าสาขา TLPH ในระบบ iMedX
                        </div>
                    @elseif($is_single_branch_locked)
                        @php
                            $only_branch = $allowed_branches[0] ?? null;
                            $only_code = is_array($only_branch) ? ($only_branch['code'] ?? '') : ($only_branch->code ?? '');
                            $only_name = is_array($only_branch) ? ($only_branch['name'] ?? '') : ($only_branch->name ?? '');
                        @endphp
                        <input type="hidden" id="dashboard-branch-locked" value="{{ $only_code }}" data-branch-label="{{ $only_code }} — {{ $only_name }}" />
                        <div class="single-branch-badge">
                            <i class="fas fa-hospital-alt text-primary"></i>
                            <span>{{ $only_code }} — {{ $only_name }}</span>
                        </div>
                    @else
                        <select id="dashboard-branch-select" class="form-select">
                            <option value="" {{ !$selected_branch ? 'selected' : '' }}>-- กรุณาเลือกสาขา --</option>
                            @foreach($allowed_branches as $b)
                            @php
                                $bCode = is_array($b) ? ($b['code'] ?? '') : ($b->code ?? '');
                                $bName = is_array($b) ? ($b['name'] ?? '') : ($b->name ?? '');
                                $bIsAll = is_array($b) ? ($b['is_all'] ?? false) : ($b->is_all ?? false);
                            @endphp
                            <option value="{{ $bCode }}" {{ $bCode == $selected_branch ? 'selected' : '' }}>
                                {{ $bIsAll ? $bName : ($bCode . ' — ' . $bName) }}
                            </option>
                            @endforeach
                        </select>
                    @endif
                </div>

                <div class="col-12 col-md-4 eb-filter-field">
                    <label for="dashboard-cost-center-select" class="form-label fw-semibold small mb-1" title="Cost Center (ศูนย์ต้นทุน)">
                        <i class="fas fa-sitemap eb-fs-icon" aria-hidden="true"></i>
                        <span class="eb-fs-label-text">Cost Center <span class="text-muted fw-normal">(ศูนย์ต้นทุน)</span></span>
                    </label>
                    <select id="dashboard-cost-center-select" class="form-select">
                        @if(count($allowed_cost_centers) > 1)
                            <option value="ALL" {{ ($selected_cost_center ?? '') === 'ALL' || !($selected_cost_center ?? '') ? 'selected' : '' }}>-- ทั้งหมดตามสิทธิ์ --</option>
                        @endif
                        @foreach($allowed_cost_centers as $cc)
                            <option value="{{ $cc['name'] }}" {{ ($selected_cost_center ?? '') === $cc['name'] ? 'selected' : '' }}>
                                {{ $cc['name'] }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12 col-md-4 eb-filter-field eb-filter-field--narrow">
                    <label for="dashboard-year-select" class="form-label fw-semibold small mb-1" title="ปีงบประมาณ">
                        <i class="fas fa-calendar-alt eb-fs-icon" aria-hidden="true"></i>
                        <span class="eb-fs-label-text">ปีงบประมาณ</span>
                    </label>
                    <select id="dashboard-year-select" class="form-select">
                        @foreach($budget_years as $yr)
                        <option value="{{ $yr ?? '' }}" {{ $yr == $selected_year ? 'selected' : '' }}>{{ $yr ?? '' }}</option>
                        @endforeach
                    </select>
                </div>
                </div>
                </div>

                <div class="col-12 col-lg-3">
                    <div id="dashboard-meta-strip" class="d-flex flex-wrap align-items-center gap-1 justify-content-lg-end"></div>
                </div>
            </div>
        </div>
    </div>

    <div id="dashboard-error-banner" class="alert alert-danger d-none mb-3" role="alert"></div>

    <!-- Main P&L Matrix Card -->
    <div class="card shadow-sm mb-4" id="dashboard-matrix-card" data-eb-fullscreen>
        <div class="card-header py-2 px-3">
            <div class="row g-2 align-items-center justify-content-between">
                {{-- Fullscreen only: the Summary menu, so switching pages keeps fullscreen. --}}
                <div class="col-12 dashboard-fs-menu">
                    @include('budget.partials.summary_menu', ['active' => 'dashboard', 'keep_fullscreen' => 'dashboard-matrix-card'])
                </div>
                <div class="col-12 col-xl-auto d-flex flex-wrap align-items-center gap-2">
                    <span class="fw-bold text-primary me-1"><i class="fas fa-table me-1"></i>ตารางสรุป P&amp;L ตาม GL Code</span>
                    {{-- Column preset buttons hidden --}}
                    <span id="dashboard-row-count" class="badge bg-light text-dark border small">{{ $selected_branch ? 'กำลังเตรียม...' : 'รอเลือกสาขา' }}</span>
                </div>

                {{-- Fullscreen only: fullscreen_panel.js moves #dashboard-filter-fields in here. --}}
                <div id="dashboard-fs-filter-slot" class="col-12 d-none" data-eb-fullscreen-slot role="group" aria-label="ตัวกรองข้อมูล"></div>

                <div class="col-12 col-xl-auto d-flex flex-wrap align-items-center gap-2">
                    <select id="dashboard-row-filter" class="form-select form-select-sm" style="width: auto; min-width: 190px;">
                        <option value="all">แสดงทั้งหมด (181 บรรทัด)</option>
                        <option value="nonzero">เฉพาะรายการที่มีตัวเลข + สรุป</option>
                        <option value="summary">เฉพาะบรรทัดหัวข้อและสรุป P&amp;L</option>
                    </select>
                    <div class="input-group input-group-sm" style="width: 240px;">
                        <span class="input-group-text"><i class="fas fa-search"></i></span>
                        <input type="text" id="dashboard-search-input" class="form-control" placeholder="ค้นหา GL Code / ชื่อบัญชี..." />
                    </div>
                    <button type="button" id="btn-dashboard-fullscreen" class="btn btn-outline-primary btn-sm fw-semibold" data-eb-fullscreen-toggle="dashboard-matrix-card" title="เปิดดูตารางแบบเต็มหน้าจอ" data-fs-title-enter="เปิดดูตารางแบบเต็มหน้าจอ" data-fs-title-exit="ย่อหน้าจอกลับปกติ (Esc)" aria-pressed="false">
                        <span data-fs-label="enter"><i class="fas fa-expand me-1"></i>เต็มหน้าจอ</span>
                        <span data-fs-label="exit" class="d-none"><i class="fas fa-compress me-1"></i>ย่อหน้าจอ (Esc)</span>
                    </button>
                </div>
            </div>
        </div>

        <div class="card-body p-0 position-relative">
            <div id="dashboard-loading" class="d-none position-absolute top-0 start-0 w-100 h-100 d-flex align-items-center justify-content-center dashboard-loading-overlay">
                <div class="text-center">
                    <div class="spinner-border text-primary mb-2" role="status"></div>
                    <div class="small fw-semibold text-primary">กำลังคำนวณข้อมูลสาขา...</div>
                </div>
            </div>

            <div id="dashboard-top-scroll" class="dashboard-top-scroll d-none" aria-hidden="true">
                <div id="dashboard-top-scroll-spacer" class="dashboard-top-scroll-spacer"></div>
            </div>

            <div id="dashboard-table-scroll" class="dashboard-table-scroll preset-full">
                <table class="table table-sm dashboard-matrix-table">
                    <thead id="dashboard-table-head"></thead>
                    <tbody id="dashboard-table-body">
                        <tr>
                            <td colspan="24" class="dashboard-idle-cell">
                                <div class="dashboard-idle-banner text-muted">
                                    {{ $selected_branch ? 'กำลังเตรียมข้อมูล Dashboard...' : 'กรุณาเลือกสาขาเพื่อแสดงข้อมูลในตาราง' }}
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script id="dashboard-config" type="application/json">
{
    "selected_branch": "{{ addslashes($selected_branch ?? '') }}",
    "selected_year": {{ $selected_year ?? 0 }},
    "selected_cost_center": "{{ addslashes($selected_cost_center ?? '') }}",
    "data_api_url": "{{ route('api_dashboard_data') }}",
    "export_api_url": "{{ route('api_dashboard_export') }}"
}
</script>
@endsection

@section('extra_js')
<script src="{{ asset('static/budget_app/vendor/tom-select/tom-select.complete.min.js') }}"></script>
<script src="{{ asset('static/budget_app/js/fullscreen_panel.js') }}?v=20261222_02"></script>
<script src="{{ asset('static/budget_app/js/dashboard.js') }}?v=20261221_01"></script>
<script src="{{ asset('static/budget_app/js/summary_menu.js') }}?v=20261222_01"></script>
@endsection
