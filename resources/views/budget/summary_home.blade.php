@extends('layouts.app')

@section('title', 'E-Budget Summary')

@section('extra_css')
<link rel="stylesheet" href="{{ asset('static/budget_app/css/summary_menu.css') }}?v=20261222_02" />
<link rel="stylesheet" href="{{ asset('static/budget_app/css/summary.css') }}?v=20261222_03" />
@endsection

@php
    // Landing page only: no figures are loaded until a menu is opened.
    $summaryCards = [
        ['label' => 'DASHBOARD', 'url' => route('budget_dashboard'), 'icon' => 'bar-chart-2',
         'text' => 'ตารางสรุปกำไรขาดทุน (P&L) รายเดือน ตามบัญชี GL ของสาขา'],
        ['label' => 'OVERVIEW', 'url' => route('budget_summary_overview'), 'icon' => 'pie-chart',
         'text' => 'เปรียบเทียบงบประมาณปี '.$year_label.' กับปีก่อน ตามหมวดรายได้ ต้นทุน และค่าใช้จ่าย'],
        ['label' => 'VET', 'url' => route('budget_summary_breakdown', 'vet'), 'icon' => 'heart',
         'text' => 'จำนวนชั่วโมงและงบประมาณ VET Manpower รายเดือน แยกตามตำแหน่ง'],
        ['label' => 'NON VET', 'url' => route('budget_summary_breakdown', 'non-vet'), 'icon' => 'users',
         'text' => 'จำนวนคนและงบประมาณ NON VET Manpower และ Position Adjustment รายเดือน'],
        ['label' => 'FIX ASSET', 'url' => route('budget_summary_breakdown', 'fix-asset'), 'icon' => 'package',
         'text' => 'มูลค่าซื้อและค่าเสื่อมสะสมรายเดือน แยกตามประเภททรัพย์สิน'],
        ['label' => 'EXPENSE', 'url' => route('budget_summary_breakdown', 'expense'), 'icon' => 'file-text',
         'text' => 'งบค่าใช้จ่าย (GL Entry) รายเดือน แยกตามบัญชี GL'],
    ];
@endphp

@section('content')
<header class="page-header page-header-dark summary-hero">
    <div class="container-fluid px-4">
        <div class="page-header-content pt-4">
            <h1 class="page-header-title mt-2">
                <div class="page-header-icon"><i data-feather="pie-chart"></i></div>
                Summary
            </h1>
            <div class="page-header-subtitle">ปีงบประมาณ {{ $year_label }}</div>
            @include('budget.partials.summary_menu', ['active' => null])
        </div>
    </div>
</header>

<div class="container-fluid px-4 mt-n5">
    <div class="card shadow-sm mb-4">
        <div class="card-body">
            <p class="summary-home-hint mb-3"><i class="fas fa-hand-pointer me-1"></i> กรุณาเลือกเมนูที่ต้องการดูข้อมูล</p>
            <div class="row g-3">
                @foreach($summaryCards as $card)
                <div class="col-12 col-md-6 col-xl-4 col-xxl-2">
                    <a class="summary-home-card" href="{{ $card['url'] }}">
                        <span class="summary-home-icon"><i data-feather="{{ $card['icon'] }}"></i></span>
                        <span class="summary-home-title">{{ $card['label'] }}</span>
                        <span class="summary-home-text">{{ $card['text'] }}</span>
                    </a>
                </div>
                @endforeach
            </div>
        </div>
    </div>
</div>
@endsection
