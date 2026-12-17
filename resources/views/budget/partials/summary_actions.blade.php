{{-- Page header actions shared by every Summary report page (summary.js / summary_breakdown.js / fullscreen_panel.js). --}}
<div class="d-flex flex-wrap gap-2">
    <button type="button" id="btn-summary-refresh" class="btn btn-light btn-sm shadow-sm fw-semibold" disabled>
        <i class="fas fa-sync-alt me-1"></i> รีเฟรชข้อมูล
    </button>
    <button type="button" id="btn-summary-export" class="btn btn-success btn-sm shadow-sm fw-semibold" disabled>
        <i class="fas fa-file-excel me-1"></i> Export Excel (.xlsx)
    </button>
    <button type="button" class="btn btn-light btn-sm shadow-sm fw-semibold" data-eb-fullscreen-toggle="summary-report" aria-pressed="false" title="เปิดดูรายงานแบบเต็มหน้าจอ">
        <i class="fas fa-expand me-1"></i> เต็มหน้าจอ
    </button>
</div>
