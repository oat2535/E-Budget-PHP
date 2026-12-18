@extends('layouts.manual')

@section('title', 'คู่มือการใช้งาน - E-Budget')

@section('extra_css')
<link href="{{ asset('static/budget_app/css/manual.css') }}?v=20261218_02" rel="stylesheet" />
@endsection

@section('content')
<header class="page-header page-header-dark bg-gradient-primary-to-secondary pb-10">
    <div class="container-fluid px-4">
        <div class="page-header-content pt-4">
            <div class="row align-items-center justify-content-between">
                <div class="col-auto mt-4">
                    <h1 class="page-header-title">
                        <div class="page-header-icon"><i data-feather="book-open"></i></div>
                        คู่มือการใช้งาน
                    </h1>
                    <div class="page-header-subtitle">วิธีใช้งาน E-Budget ทีละขั้นตอน แสดงเฉพาะหัวข้อที่ท่านมีสิทธิ์ใช้งาน</div>
                </div>
            </div>
        </div>
    </div>
</header>

<div class="container-fluid px-4 mt-n10 manual-page">
    <div class="row g-4">
        {{-- Table of contents + search (manual.js). Sticky on wide screens, hidden when printing. --}}
        <aside class="col-lg-3 manual-aside">
            <div class="card shadow-sm manual-toc-card">
                <div class="card-body">
                    <label for="manual-search" class="visually-hidden">ค้นหาในคู่มือ</label>
                    <div class="input-group input-group-sm manual-search">
                        <span class="input-group-text"><i data-feather="search" aria-hidden="true"></i></span>
                        <input type="search" id="manual-search" class="form-control" placeholder="ค้นหาในคู่มือ…" autocomplete="off" aria-controls="manual-sections">
                    </div>
                    <nav id="manual-toc" class="manual-toc" aria-label="สารบัญคู่มือ">
                        <ol class="manual-toc-list">
                            @foreach($sections as $section)
                            <li class="manual-toc-item" data-toc-section="{{ $section['id'] }}">
                                <a class="manual-toc-link manual-toc-section" href="#{{ $section['id'] }}">
                                    <i data-feather="{{ $section['icon'] }}" aria-hidden="true"></i><span>{{ $section['title'] }}</span>
                                </a>
                                @if($section['headings'])
                                <ol class="manual-toc-sub">
                                    @foreach($section['headings'] as $heading)
                                    <li data-toc-heading="{{ $heading['id'] }}"><a class="manual-toc-link" href="#{{ $heading['id'] }}">{{ $heading['text'] }}</a></li>
                                    @endforeach
                                </ol>
                                @endif
                            </li>
                            @endforeach
                        </ol>
                    </nav>
                </div>
            </div>
        </aside>

        <div class="col-lg-9" id="manual-sections">
            <div id="manual-no-results" class="card shadow-sm manual-empty mb-4" role="status" hidden>
                <div class="card-body"><i data-feather="search" aria-hidden="true"></i> ไม่พบหัวข้อที่ตรงกับคำค้น ลองใช้คำอื่น เช่น ชื่อปุ่มหรือชื่อหน้า</div>
            </div>
            @foreach($sections as $section)
            <section id="{{ $section['id'] }}" class="card shadow-sm mb-4 manual-section" aria-labelledby="{{ $section['id'] }}-title">
                <div class="card-header">
                    <h2 id="{{ $section['id'] }}-title" class="manual-section-title">
                        <span class="manual-section-icon"><i data-feather="{{ $section['icon'] }}" aria-hidden="true"></i></span>
                        {{ $section['title'] }}
                    </h2>
                </div>
                <div class="card-body manual-content">
                    {{-- Raw output is safe only because the source is our own Markdown in resources/manual,
                         rendered with html_input=strip and allow_unsafe_links=false (UserManualService).
                         Never feed user input through this path. --}}
                    {!! $section['html'] !!}
                </div>
            </section>
            @endforeach
        </div>
    </div>
</div>
@endsection

@section('extra_js')
<script src="{{ asset('static/budget_app/js/manual.js') }}?v=20261218_02" defer></script>
@endsection
