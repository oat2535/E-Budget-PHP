@extends('layouts.app')

@section('title', 'Item Master - E-Budget')

@section('extra_css')
<link rel="stylesheet" href="{{ asset('static/budget_app/css/summary_menu.css') }}?v=20261223_01" />
<link rel="stylesheet" href="{{ asset('static/budget_app/css/add_budget.css') }}?v=20261223_05" />
<link rel="stylesheet" href="{{ asset('static/budget_app/vendor/tom-select/tom-select.bootstrap5.min.css') }}">
<link rel="stylesheet" href="{{ asset('static/budget_app/css/admin_item_master.css') }}?v=20261225_02" />
@endsection

@section('content')
<header class="page-header page-header-dark im-hero">
    <div class="container-fluid px-4">
        <div class="page-header-content pt-4">
            <div class="row align-items-center justify-content-between">
                <div class="col-auto mt-2">
                    <div class="im-eyebrow">ADMIN</div>
                    <h1 class="page-header-title">
                        <div class="page-header-icon"><i data-feather="database"></i></div>
                        Item Master
                    </h1>
                    <div class="page-header-subtitle">รายการตำแหน่งและสินทรัพย์ที่ผู้ใช้เลือกในเอกสารงบประมาณ</div>
                    {{-- Same two rows as the Add Budget menu: a group, then its sub-categories (admin_item_master.js
                         switches them in the browser; the list is loaded once). VET is current on load. --}}
                    @php
                        $imGroups = collect(\App\Services\ItemMasterService::GROUPS)->values();
                        $imFirst = $sub_categories[0] ?? null;
                    @endphp
                    <nav class="ab-menu" id="im-tabs" aria-label="หมวดย่อย">
                        <div class="bd-tabs" data-im-row="groups">
                            @foreach($imGroups as $group)
                            @php $on = $imFirst && $imFirst['group'] === $group['key']; @endphp
                            <button type="button" class="bd-tab ab-tab ab-tab--{{ $group['key'] }} {{ $on ? 'active' : '' }}"
                                    data-group="{{ $group['key'] }}" aria-pressed="{{ $on ? 'true' : 'false' }}">{{ $group['label'] }}</button>
                            @endforeach
                        </div>
                        @foreach($imGroups as $group)
                        <div class="ab-forms ab-group--{{ $group['key'] }}" data-im-row="subs" data-group="{{ $group['key'] }}" role="tablist"
                             aria-label="หมวดย่อย {{ $group['label'] }}" @if(! $imFirst || $imFirst['group'] !== $group['key']) hidden @endif>
                            @foreach($sub_categories as $sub)
                            @continue($sub['group'] !== $group['key'])
                            @php $on = $imFirst && $imFirst['id'] === $sub['id']; @endphp
                            <button type="button" class="ab-form im-sub {{ $on ? 'active' : '' }}" role="tab" data-sub="{{ $sub['id'] }}" title="{{ $sub['name'] }}"
                                    aria-selected="{{ $on ? 'true' : 'false' }}" aria-controls="im-table">
                                <i data-feather="{{ $sub['icon'] }}" aria-hidden="true"></i><span class="im-sub-label">{{ $sub['label'] }}</span>
                                <span class="im-sub-count" data-count="{{ $sub['id'] }}">0</span>
                            </button>
                            @endforeach
                        </div>
                        @endforeach
                    </nav>
                </div>
                <div class="col-12 col-xl-auto mt-3 mt-xl-0">
                    <button type="button" id="im-add" class="btn btn-light shadow-sm fw-semibold" disabled>
                        <i class="fas fa-plus me-1" aria-hidden="true"></i> เพิ่ม Item
                    </button>
                </div>
            </div>
        </div>
    </div>
</header>

<div class="container-fluid px-4 mt-n5 im-page">
    <div class="row g-3 mb-3" id="im-stats" aria-live="polite">
        @foreach([
            ['key' => 'total', 'label' => 'รายการทั้งหมด', 'icon' => 'layers', 'tone' => 'primary'],
            ['key' => 'manpower', 'label' => 'กำลังคน (VET + NON VET)', 'icon' => 'users', 'tone' => 'info'],
            ['key' => 'asset', 'label' => 'สินทรัพย์', 'icon' => 'package', 'tone' => 'success'],
            ['key' => 'unused', 'label' => 'ยังไม่มีเอกสารใช้', 'icon' => 'inbox', 'tone' => 'muted'],
        ] as $stat)
        <div class="col-6 col-xl-3">
            <div class="card im-stat im-stat-{{ $stat['tone'] }} h-100">
                <div class="card-body">
                    <span class="im-stat-icon"><i data-feather="{{ $stat['icon'] }}" aria-hidden="true"></i></span>
                    <div>
                        <div class="im-stat-label">{{ $stat['label'] }}</div>
                        <div class="im-stat-value" data-stat="{{ $stat['key'] }}">–</div>
                    </div>
                </div>
            </div>
        </div>
        @endforeach
    </div>

    <div class="card shadow-sm mb-4 im-card">
        <div class="card-body">
            <div class="im-toolbar">
                <div class="input-group im-search">
                    <span class="input-group-text"><i class="fas fa-search" aria-hidden="true"></i></span>
                    <label for="im-search" class="visually-hidden">ค้นหา</label>
                    <input type="search" id="im-search" class="form-control" placeholder="ค้นหาชื่อรายการ…" autocomplete="off">
                </div>
                <div class="im-toolbar-meta">
                    <span id="im-showing" class="im-showing"></span>
                    <button type="button" id="im-refresh" class="btn btn-sm btn-outline-secondary" title="โหลดข้อมูลล่าสุด">
                        <i class="fas fa-sync-alt" aria-hidden="true"></i><span class="visually-hidden">รีเฟรช</span>
                    </button>
                </div>
            </div>

            <div class="im-table-wrap">
                <table class="table im-table mb-0" id="im-table" aria-describedby="im-showing">
                    <thead id="im-thead"></thead>
                    <tbody id="im-tbody">
                        <tr><td class="im-state"><span class="spinner-border spinner-border-sm me-2" role="status"></span>กำลังโหลดข้อมูล…</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

{{-- Add / edit --}}
<div class="modal fade" id="im-modal" tabindex="-1" aria-labelledby="im-modal-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form class="modal-content im-modal" id="im-form" novalidate>
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="im-modal-title">เพิ่ม Item</h5>
                    <div class="im-modal-sub" id="im-modal-sub"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="ปิด"></button>
            </div>
            <div class="modal-body">
                <div id="im-usage-note" class="alert im-note d-none" role="note"></div>

                <div class="row g-3">
                    <div class="col-md-5">
                        <label for="im-f-sub" class="form-label">หมวดย่อย <span class="text-danger">*</span></label>
                        {{-- Tom Select (EbSelect) like the dropdowns on other pages, grouped as in the header menu. --}}
                        <select id="im-f-sub" name="sub_category_id" class="form-select">
                            @foreach($imGroups as $group)
                            <optgroup label="{{ $group['label'] }}">
                                @foreach($sub_categories as $sub)
                                @continue($sub['group'] !== $group['key'])
                                <option value="{{ $sub['id'] }}" data-kind="{{ $sub['kind'] }}">{{ $sub['label'] }}</option>
                                @endforeach
                            </optgroup>
                            @endforeach
                        </select>
                        <div class="invalid-feedback" data-error="sub_category_id"></div>
                    </div>
                    <div class="col-md-7">
                        <label for="im-f-name" class="form-label">ชื่อรายการ <span class="text-danger">*</span></label>
                        <input type="text" id="im-f-name" name="item_name" class="form-control" maxlength="255" autocomplete="off">
                        <div class="invalid-feedback" data-error="item_name"></div>
                        <div id="im-rename-note" class="form-text im-rename-note d-none"></div>
                    </div>
                </div>

                <div class="im-fields" data-kind="vet">
                    <div class="im-fields-title">ค่าตอบแทน VET</div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="im-f-vet-salary" class="form-label">ค่าแรงรายชั่วโมง (บาท) <span class="text-danger">*</span></label>
                            <input type="text" inputmode="decimal" id="im-f-vet-salary" name="salary" class="form-control im-amount">
                            <div class="invalid-feedback" data-error="salary"></div>
                        </div>
                        <div class="col-md-6">
                            <label for="im-f-shift" class="form-label">ค่าเวรโดยประมาณ (บาท) <span class="text-danger">*</span></label>
                            <input type="text" inputmode="decimal" id="im-f-shift" name="estimated_shift_allowance" class="form-control im-amount">
                            <div class="invalid-feedback" data-error="estimated_shift_allowance"></div>
                        </div>
                    </div>
                </div>

                <div class="im-fields" data-kind="non_vet">
                    <div class="im-fields-title">ค่าตอบแทน NON VET (ต่อเดือน)</div>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label for="im-f-nv-salary" class="form-label">เงินเดือน (บาท) <span class="text-danger">*</span></label>
                            <input type="text" inputmode="decimal" id="im-f-nv-salary" name="salary" class="form-control im-amount">
                            <div class="invalid-feedback" data-error="salary"></div>
                        </div>
                        <div class="col-md-4">
                            <label for="im-f-allowance" class="form-label">ค่าตำแหน่ง (บาท) <span class="text-danger">*</span></label>
                            <input type="text" inputmode="decimal" id="im-f-allowance" name="position_allowance" class="form-control im-amount">
                            <div class="invalid-feedback" data-error="position_allowance"></div>
                        </div>
                        <div class="col-md-4">
                            <label for="im-f-total" class="form-label">รวม (คำนวณให้)</label>
                            <input type="text" id="im-f-total" class="form-control im-amount im-total" readonly tabindex="-1">
                        </div>
                    </div>
                </div>

                <div class="im-fields" data-kind="asset">
                    <div class="im-fields-title">ข้อมูลสินทรัพย์</div>
                    <div class="row g-3">
                        <div class="col-md-5">
                            <label for="im-f-price" class="form-label">ราคาซื้อ (บาท) <span class="text-danger">*</span></label>
                            <input type="text" inputmode="decimal" id="im-f-price" name="purchase_price" class="form-control im-amount">
                            <div class="invalid-feedback" data-error="purchase_price"></div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">ยกเลิก</button>
                <button type="submit" class="btn btn-primary" id="im-save">
                    <span class="spinner-border spinner-border-sm me-1 d-none" role="status" aria-hidden="true"></span>
                    บันทึก
                </button>
            </div>
        </form>
    </div>
</div>

@php
    $imConfig = [
        'urls' => [
            'list' => route('api_admin_item_master_list'),
            'store' => route('api_admin_item_master_store'),
            'item' => url('/api/admin/item-master'),
        ],
        'subCategories' => $sub_categories,
    ];
@endphp
<script type="application/json" id="im-config">@json($imConfig)</script>
@endsection

@section('extra_js')
<script src="{{ asset('static/budget_app/vendor/tom-select/tom-select.complete.min.js') }}" defer></script>
<script src="{{ asset('static/budget_app/js/admin_item_master.js') }}?v=20261225_02" defer></script>
@endsection
