{{--
    Branch + Cost Center + Budget Year for the Summary pages. fullscreen_panel.js moves this block into the
    report's fullscreen bar (#summary-report) and back, so the same selects keep working.
    On the page the labels show in full; in the bar each field becomes an icon-prefixed group.
--}}
<div id="summary-filter-fields" class="col-12 col-md-9 col-lg-7" data-eb-fullscreen-fields="summary-report">
    <div class="row g-3 align-items-end">
        <div class="col-12 col-md-5 eb-filter-field">
            <label for="summary-branch" class="form-label fw-semibold small mb-1" title="สาขา (TLPH)">
                <i class="fas fa-hospital-alt eb-fs-icon" aria-hidden="true"></i>
                <span class="eb-fs-label-text">สาขา (TLPH) <span class="text-danger">*</span></span>
            </label>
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
        <div class="col-12 col-md-4 eb-filter-field">
            <label for="summary-cost-center" class="form-label fw-semibold small mb-1" title="Cost Center (ศูนย์ต้นทุน)">
                <i class="fas fa-sitemap eb-fs-icon" aria-hidden="true"></i>
                <span class="eb-fs-label-text">Cost Center <span class="text-muted fw-normal">(ศูนย์ต้นทุน)</span></span>
            </label>
            <select id="summary-cost-center" class="form-select">
                @if(count($allowed_cost_centers) > 1)
                    <option value="ALL">-- ทั้งหมดตามสิทธิ์ --</option>
                @endif
                @foreach($allowed_cost_centers as $cc)
                <option value="{{ $cc['name'] }}" @selected($cc['name'] === $selected_cost_center)>{{ $cc['name'] }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-12 col-md-3 eb-filter-field eb-filter-field--narrow">
            <label for="summary-year" class="form-label fw-semibold small mb-1" title="ปีงบประมาณ (ปีที่จัดทำงบ)">
                <i class="fas fa-calendar-alt eb-fs-icon" aria-hidden="true"></i>
                <span class="eb-fs-label-text">ปีงบประมาณ</span>
            </label>
            <select id="summary-year" class="form-select">
                @foreach($budget_years as $yr)
                <option value="{{ $yr }}" @selected($yr === $selected_year)>{{ $yr }}</option>
                @endforeach
            </select>
        </div>
    </div>
</div>
