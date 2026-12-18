{{--
    Enter-fullscreen button of every Summary page, at the right end of the filter card (beside the branch,
    cost center and year selects). Normal size so it lines up with the selects; btn-primary to pair with the
    exit button in partials/summary_fullscreen_bar. It sits outside the moved filter block on purpose:
    fullscreen_panel.js returns focus here when the report leaves fullscreen.
--}}
<button type="button" class="btn btn-primary btn-sm fw-semibold shadow-sm summary-fs-enter" data-eb-fullscreen-toggle="summary-report" aria-pressed="false" title="เปิดดูรายงานแบบเต็มหน้าจอ">
    <i class="fas fa-expand me-1" aria-hidden="true"></i>เต็มหน้าจอ
</button>
