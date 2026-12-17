{{--
    Top bar of #summary-report, shown only while the report is fullscreen (fullscreen_panel.js).
    $title: report name, $subtitle: year line (an HtmlString holding the [data-year-offset] spans).
--}}
<div class="summary-fs-bar">
    <div class="summary-fs-title">
        <i class="fas fa-chart-pie me-1" aria-hidden="true"></i>Summary · {{ $title }}
        <span class="summary-fs-subtitle">{{ $subtitle }}</span>
    </div>
    <div class="summary-fs-filters d-none" data-eb-fullscreen-slot role="group" aria-label="ตัวกรองข้อมูล"></div>
    <button type="button" class="btn btn-primary btn-sm fw-semibold summary-fs-exit" data-eb-fullscreen-toggle="summary-report" aria-pressed="false" title="ย่อหน้าจอกลับปกติ (Esc)">
        <i class="fas fa-compress me-1" aria-hidden="true"></i>ย่อหน้าจอ (Esc)
    </button>
</div>
