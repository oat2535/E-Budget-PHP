{{-- Page header actions shared by every Summary report page (summary.js / summary_breakdown.js).
     The fullscreen button lives in the filter card instead (partials/summary_fullscreen_button). --}}
<div class="d-flex flex-wrap gap-2">
    <button type="button" id="btn-summary-refresh" class="btn btn-light btn-sm shadow-sm fw-semibold" disabled>
        <i class="fas fa-sync-alt me-1"></i> รีเฟรชข้อมูล
    </button>
    <button type="button" id="btn-summary-export" class="btn btn-success btn-sm shadow-sm fw-semibold" disabled>
        <i class="fas fa-file-excel me-1"></i> Export Excel (.xlsx)
    </button>
</div>
