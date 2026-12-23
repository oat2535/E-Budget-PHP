@extends('layouts.app')

@section('title', 'E-Budget Summary')

@section('extra_css')
<link rel="stylesheet" href="{{ asset('static/budget_app/css/summary_menu.css') }}?v=20261223_01" />
<link rel="stylesheet" href="{{ asset('static/budget_app/css/summary.css') }}?v=20261223_01" />
@endsection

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

{{-- Landing page only: no figures are loaded until a menu button is opened. --}}
<div class="container-fluid px-4 mt-n5">
    <div class="card shadow-sm mb-4">
        <div class="card-body">
            <div class="summary-home-empty" data-summary-empty>
                <span class="summary-home-empty-icon" aria-hidden="true"><i data-feather="mouse-pointer"></i></span>
                <h2 class="summary-home-empty-title">ยังไม่ได้เลือกเมนู</h2>
                <p class="summary-home-empty-text">กดปุ่มเมนูด้านบน เช่น DASHBOARD หรือ OVERVIEW เพื่อดูข้อมูลงบประมาณปี {{ $year_label }}</p>
            </div>
        </div>
    </div>
</div>
@endsection
