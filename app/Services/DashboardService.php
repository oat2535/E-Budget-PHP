<?php

namespace App\Services;

use App\Models\BudgetPlanItem;
use App\Models\Car;
use App\Models\ComputerEquipment;
use App\Models\Furniture;
use App\Models\GeneralLedgerMaster;
use App\Models\GlActualTemplate;
use App\Models\GlActualTemplateRow;
use App\Models\GlEntry;
use App\Models\MedicalEquipment;
use App\Models\NonVetManpower;
use App\Models\PositionAdjustment;
use App\Models\Renovate;
use App\Models\Revenue;
use App\Models\Software;
use App\Models\SystemSetting;
use App\Models\ToolsEquipment;
use App\Models\VetManpower;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    public const MONTH_KEYS = [
        'january', 'february', 'march', 'april', 'may', 'june',
        'july', 'august', 'september', 'october', 'november', 'december',
    ];

    public const PCT_KEYS = [
        'pct_jan', 'pct_feb', 'pct_mar', 'pct_apr', 'pct_may', 'pct_jun',
        'pct_jul', 'pct_aug', 'pct_sep', 'pct_oct', 'pct_nov', 'pct_dec',
    ];

    public const ACTUAL_FIELD_KEYS = [
        'actual_value', 'per_month_value', 'annualized_value', 'sales_ratio', 'growth_rate',
    ];

    public const SECTION_LEAF_BLOCKS = [
        ['FH101', 3, 12],
        ['FH201', 16, 18],
        ['FH202', 21, 32],
        ['FH203', 35, 35],
        ['FH301', 40, 57],
        ['FH302', 60, 62],
        ['FH303', 65, 68],
        ['FH304', 71, 73],
        ['FH305', 76, 78],
        ['FH306', 81, 83],
        ['FH307', 86, 92],
        ['FH308', 95, 105],
        ['FH309', 108, 110],
        ['FH310', 113, 115],
        ['FH311', 118, 126],
        ['FH312', 129, 135],
        ['FH313', 138, 140],
        ['FH410', 145, 158],
        ['FH401', 161, 162],
        ['FH5', 166, 167],
        ['FH7', 172, 177],
    ];

    /** Interest line: its own header row, deducted in yearly totals only (as the reference workbook does). */
    public const INTEREST_ROW_CODE = 'H7';
    /** Yearly % lines the workbook measures against their own revenue instead of total revenue. */
    public const YEARLY_PCT_BASES = [
        '51000002' => ['41100001', '41200003'],
        '51000003' => ['41100002'],
        '51000004' => ['41100001', '41200003'],
        '52000008' => ['41100001'],
    ];

    /** Corporate income tax line: a flat share of the profit before tax of each month, as the workbook computes it. */
    public const CORPORATE_TAX_CODE = '61700001';
    public const CORPORATE_TAX_RATE = 0.20;

    public const PNL_SUMMARY_CODES = ['FH101', 'FH2', 'FH3', 'FH1-H3', 'SP-B', 'H6', 'H8', 'FH8'];

    public const FIX_ASSET_SOURCES = [
        ['MED', MedicalEquipment::class, 'med_equip_id'],
        ['COMP', ComputerEquipment::class, 'comp_equip_id'],
        ['FURN', Furniture::class, 'furniture_equip_id'],
        ['TOOL', ToolsEquipment::class, 'tools_equip_id'],
        ['CAR', Car::class, 'car_equip_id'],
        ['RENO', Renovate::class, 'renovate_equip_id'],
        ['SOFT', Software::class, 'software_equip_id'],
    ];

    public static function round2($val): float
    {
        if ($val === null || $val === '') {
            return 0.0;
        }
        return round((float) $val, 2);
    }

    /**
     * Load all TLPH sub-branches from `base_sub_branch` (branch_id_id = 'TLPH').
     * Used across Add Budget, Edit Document, GL Actual Template, and Dashboard filters.
     */
    public static function getAllBranches(): array
    {
        return self::getTlphBranches();
    }

    public static function canViewAllBranchesDashboard(Request $request): bool
    {
        $user = $request->user();
        if (! $user) {
            return false;
        }
        $info = $request->session()->get('branch_info') ?? BudgetRoleService::getBranchInfoFromImedx($user->username);
        return BudgetRoleService::isPrivilegedUserAccount($user, $request)
            || (! empty($info['is_executive_view_only']));
    }

    public static function getTlphBranches(): array
    {
        $branches = [];
        try {
            $rows = DB::connection('pgsql')->select("
                SELECT sub_branch_id, sub_branch_name
                FROM base_sub_branch
                WHERE branch_id_id = 'TLPH'
                ORDER BY sub_branch_id
            ");
            if (! empty($rows)) {
                foreach ($rows as $r) {
                    $code = trim((string) ($r->sub_branch_id ?? ''));
                    $name = trim((string) ($r->sub_branch_name ?? ''));
                    if ($code !== '' && $name !== '') {
                        $branches[] = ['code' => $code, 'name' => $name];
                    }
                }
                return $branches;
            }
        } catch (\Throwable $e) {
            // fallback
        }

        foreach (BudgetRoleService::GL_ACTUAL_TEMPLATE_BRANCHES as [$code, $name]) {
            if (! str_starts_with($code, 'MY-')) {
                $branches[] = ['code' => $code, 'name' => $name];
            }
        }
        return $branches;
    }

    public static function getAllowedBranchesForDashboard(Request $request): array
    {
        if (! BudgetRoleService::canAccessDashboard($request)) {
            return [];
        }

        $user = $request->user();
        $info = $request->session()->get('branch_info') ?? BudgetRoleService::getBranchInfoFromImedx($user->username);

        $tlphBranches = self::getTlphBranches();
        $tlphMap = [];
        $tlphOrder = [];
        foreach ($tlphBranches as $idx => $b) {
            $tlphMap[$b['code']] = $b;
            $tlphOrder[$b['code']] = $idx;
        }

        $canViewAll = BudgetRoleService::isPrivilegedUserAccount($user, $request)
            || (! empty($info['is_executive_view_only']));

        if ($canViewAll) {
            return array_merge([
                ['code' => 'ALL', 'name' => 'ทุกสาขา (TLPH ทั้งหมด)', 'is_all' => true],
            ], $tlphBranches);
        }

        $rawCodes = $info['branches'] ?? [];
        $seen = [];
        $cleanCodes = [];
        foreach ($rawCodes as $c) {
            $code = strtoupper(trim((string) $c));
            if ($code !== '' && isset($tlphMap[$code]) && ! isset($seen[$code])) {
                $seen[$code] = true;
                $cleanCodes[] = $code;
            }
        }

        if (empty($cleanCodes)) {
            return [];
        }

        $result = [];
        foreach ($cleanCodes as $code) {
            $result[] = [
                'code' => $code,
                'name' => $tlphMap[$code]['name'] ?? $code,
            ];
        }

        usort($result, function ($a, $b) use ($tlphOrder) {
            $ordA = $tlphOrder[$a['code']] ?? 999;
            $ordB = $tlphOrder[$b['code']] ?? 999;
            return $ordA <=> $ordB;
        });

        return $result;
    }

    public static function validateDashboardBranch(Request $request, ?string $rawBranch): array
    {
        $allowed = self::getAllowedBranchesForDashboard($request);
        if (empty($allowed)) {
            return [null, 'บัญชีของท่านไม่มีสิทธิ์เข้าใช้งาน Dashboard หรือยังไม่ได้ตั้งค่าสาขาในกลุ่ม TLPH', 403];
        }

        $user = $request->user();
        $canViewAll = BudgetRoleService::isPrivilegedUserAccount($user, $request)
            || (! empty($request->session()->get('branch_info')['is_executive_view_only']));

        $branchCode = strtoupper(trim((string) $rawBranch));
        if ($branchCode === '') {
            $msg = $canViewAll ? 'กรุณาเลือกสาขาที่ต้องการดูข้อมูล' : 'กรุณาเลือกสาขาที่ต้องการดูข้อมูล (ดูได้ครั้งละ 1 สาขาเท่านั้น)';
            return [null, $msg, 400];
        }

        if (str_contains($branchCode, ',') || str_contains($branchCode, ';') || str_contains($branchCode, ' ')) {
            return [null, 'กรุณาเลือกดูรายสาขา หรือเลือก "ทุกสาขา" จากตัวเลือกที่กำหนดเท่านั้น', 400];
        }

        $allowedMap = [];
        foreach ($allowed as $b) {
            $allowedMap[$b['code']] = $b;
        }

        if ($branchCode === 'ALL') {
            if (! $canViewAll || ! isset($allowedMap['ALL'])) {
                return [null, 'สิทธิ์ของท่านอนุญาตให้เลือกดูได้ทีละ 1 สาขาเท่านั้น (ไม่รองรับการดูทุกสาขารวม)', 400];
            }
            $tlphCodes = [];
            foreach ($allowed as $b) {
                if ($b['code'] !== 'ALL') {
                    $tlphCodes[] = $b['code'];
                }
            }
            if (empty($tlphCodes)) {
                return [null, 'ไม่พบรายชื่อสาขาในกลุ่ม TLPH สำหรับแสดงผลรวม', 400];
            }
            $resolved = $allowedMap['ALL'];
            $resolved['branch_codes'] = $tlphCodes;
            return [$resolved, null, 200];
        }

        if (! isset($allowedMap[$branchCode])) {
            return [null, "ท่านไม่มีสิทธิ์เข้าดูข้อมูล Dashboard ของสาขา {$branchCode}", 403];
        }

        $resolved = $allowedMap[$branchCode];
        $resolved['is_all'] = false;
        $resolved['branch_codes'] = [$branchCode];
        return [$resolved, null, 200];
    }

    /** How long the years found in the budget tables are cached; they change about once a year. */
    private const DATA_YEARS_CACHE_SECONDS = 600;

    /**
     * Budget years for the year dropdowns (Dashboard, Summary), newest first.
     * The system year is always included live; the years found in the budget tables come from a short cache,
     * because scanning 14 tables on every page load is slow and the list rarely changes.
     */
    public static function getDashboardBudgetYears(): array
    {
        $settings = SystemSetting::loadSetting();
        $years = [(int) $settings->active_budget_year, ...self::budgetYearsInData()];

        $years = array_unique($years);
        rsort($years);
        return $years;
    }

    /** @return int[] */
    private static function budgetYearsInData(): array
    {
        $cached = Cache::get('ebudget_dashboard_data_years');
        if (is_array($cached)) {
            return $cached;
        }

        $tables = [
            'ebudget_vet_manpower', 'ebudget_non_vet_manpower', 'ebudget_position_adjustment',
            'ebudget_medical_equipment', 'ebudget_computer_equipment', 'ebudget_furniture',
            'ebudget_tools_equipment', 'ebudget_car', 'ebudget_renovate', 'ebudget_software',
            'ebudget_gl_entry', 'ebudget_revenue', 'ebudget_budget_plan_item', 'ebudget_gl_actual_template',
        ];

        $unionSql = implode(' UNION ', array_map(fn($t) => "SELECT DISTINCT budget_year FROM {$t} WHERE budget_year IS NOT NULL", $tables));

        try {
            $years = array_map(fn ($r) => (int) $r->budget_year, DB::connection('pgsql')->select($unionSql));
        } catch (\Throwable $e) {
            return []; // Not cached, so the next page load tries again.
        }

        Cache::put('ebudget_dashboard_data_years', $years, self::DATA_YEARS_CACHE_SECONDS);
        return $years;
    }

    /**
     * Names a cost center may be stored under on budget documents: as given, its canonical
     * master name, and the short prefix before "(" (older documents keep only that).
     *
     * @return string[]
     */
    public static function costCenterNameVariants(string $costCenter): array
    {
        $raw = trim($costCenter);
        $canonical = BudgetService::resolveCanonicalCostCenterName($raw);
        $shortPrefix = str_contains($raw, '(') ? trim(explode('(', $raw)[0]) : null;

        return array_values(array_unique(array_filter([$raw, $canonical, $shortPrefix])));
    }

    public static function buildMonthlyBudgetSqlAndParams(array $branchCodes, int $budgetYear, ?string $costCenter = null): array
    {
        $codes = array_values(array_unique(array_filter(array_map('trim', $branchCodes))));
        $inCodes = implode("','", array_map(fn($c) => strtoupper($c), $codes));
        $branchClause = "UPPER(TRIM(v.base_branch_id)) IN ('{$inCodes}')";

        $ccFilterClause = '';
        if ($costCenter !== null && $costCenter !== '' && strtoupper(trim($costCenter)) !== 'ALL') {
            $safeItems = implode("','", array_map('addslashes', self::costCenterNameVariants($costCenter)));
            $ccFilterClause = "AND v.cost_center_name IN ('{$safeItems}')";
        }

        $subqueries = [];
        $params = [];

        $addLeg = function ($glExpr, $amtExpr, $fromClause, $glNotNullExpr) use (&$subqueries, &$params, $branchClause, $budgetYear, $ccFilterClause) {
            $subqueries[] = "
                SELECT UPPER(TRIM(v.base_branch_id)) AS branch_code,
                       TRIM({$glExpr}) AS gl_code,
                       md.month AS month_num,
                       {$amtExpr} AS amt
                {$fromClause}
                WHERE {$branchClause}
                  AND v.budget_year = ?
                  AND COALESCE(v.status, '') <> 'CANCELLED'
                  {$ccFilterClause}
                  AND {$glNotNullExpr} IS NOT NULL
                  AND TRIM({$glNotNullExpr}) <> ''
            ";
            $params[] = $budgetYear;
        };

        // 1. Vet Manpower
        $addLeg('v.general_ledger_code', 'COALESCE(md.cost, 0)', 'FROM ebudget_vet_manpower v INNER JOIN ebudget_monthly_detail md ON md.vet_budget_id = v.id', 'v.general_ledger_code');

        // 2a/2b. Non-Vet Manpower
        $addLeg('v.salary_general_ledger_code', 'COALESCE(md.salary, 0)', 'FROM ebudget_non_vet_manpower v INNER JOIN ebudget_monthly_detail md ON md.non_vet_budget_id = v.id', 'v.salary_general_ledger_code');
        $addLeg('v.position_allowance_general_ledger_code', 'COALESCE(md.position_allowance, 0)', 'FROM ebudget_non_vet_manpower v INNER JOIN ebudget_monthly_detail md ON md.non_vet_budget_id = v.id', 'v.position_allowance_general_ledger_code');

        // 3a/3b. Position Adjustment
        $addLeg(
            'v.salary_general_ledger_code',
            'CASE WHEN (COALESCE(v.new_salary, 0) - COALESCE(v.old_salary, 0)) + (COALESCE(v.new_allowance, 0) - COALESCE(v.old_allowance, 0)) <> 0 THEN COALESCE(md.cost, 0) * (COALESCE(v.new_salary, 0) - COALESCE(v.old_salary, 0)) / ((COALESCE(v.new_salary, 0) - COALESCE(v.old_salary, 0)) + (COALESCE(v.new_allowance, 0) - COALESCE(v.old_allowance, 0))) ELSE 0 END',
            'FROM ebudget_position_adjustment v INNER JOIN ebudget_monthly_detail md ON md.position_adj_id = v.id',
            'v.salary_general_ledger_code'
        );
        $addLeg(
            'v.allowance_general_ledger_code',
            'CASE WHEN (COALESCE(v.new_salary, 0) - COALESCE(v.old_salary, 0)) + (COALESCE(v.new_allowance, 0) - COALESCE(v.old_allowance, 0)) <> 0 THEN COALESCE(md.cost, 0) * (COALESCE(v.new_allowance, 0) - COALESCE(v.old_allowance, 0)) / ((COALESCE(v.new_salary, 0) - COALESCE(v.old_salary, 0)) + (COALESCE(v.new_allowance, 0) - COALESCE(v.old_allowance, 0))) ELSE 0 END',
            'FROM ebudget_position_adjustment v INNER JOIN ebudget_monthly_detail md ON md.position_adj_id = v.id',
            'v.allowance_general_ledger_code'
        );

        // 4-10. Seven Fix Asset tables
        foreach (self::FIX_ASSET_SOURCES as [$tag, $modelClass, $fkCol]) {
            $tbl = (new $modelClass)->getTable();
            $addLeg(
                'v.general_ledger_code',
                'CASE WHEN COALESCE(gl.depreciation, 0) > 0 THEN COALESCE(md.cumulative_depreciation, 0) ELSE COALESCE(md.cost, 0) END',
                "FROM {$tbl} v INNER JOIN ebudget_monthly_detail md ON md.{$fkCol} = v.id LEFT JOIN master_data_ebudget_general_ledger_master gl ON gl.gl_code = v.general_ledger_code",
                'v.general_ledger_code'
            );
        }

        // 11. GL Entry
        $addLeg('v.general_ledger_code', 'CASE WHEN COALESCE(v.depreciation, 0) > 0 THEN COALESCE(md.cumulative_amount, 0) ELSE COALESCE(md.amount, 0) END', 'FROM ebudget_gl_entry v INNER JOIN ebudget_gl_entry_monthly_detail md ON md.gl_entry_id = v.id', 'v.general_ledger_code');

        // 12. Revenue
        $addLeg('v.general_ledger_code', 'CASE WHEN COALESCE(v.depreciation, 0) > 0 THEN COALESCE(md.cumulative_amount, 0) ELSE COALESCE(md.amount, 0) END', 'FROM ebudget_revenue v INNER JOIN ebudget_revenue_monthly_detail md ON md.revenue_entry_id = v.id', 'v.general_ledger_code');

        // 13. Budget Plan Item
        $addLeg('v.general_ledger_code', 'COALESCE(md.amount, 0)', 'FROM ebudget_budget_plan_item v INNER JOIN ebudget_budget_plan_monthly_detail md ON md.plan_item_id = v.id', 'v.general_ledger_code');

        $unionBody = implode("\nUNION ALL\n", $subqueries);
        $monthPivots = [];
        for ($m = 1; $m <= 12; $m++) {
            $col = self::MONTH_KEYS[$m - 1];
            $monthPivots[] = "ROUND(SUM(CASE WHEN u.month_num = {$m} THEN u.amt ELSE 0 END), 2) AS {$col}";
        }
        $monthPivotsStr = implode(",\n", $monthPivots);

        $sql = "
            SELECT u.branch_code,
                   u.gl_code,
                   {$monthPivotsStr}
            FROM ({$unionBody}) u
            GROUP BY u.branch_code, u.gl_code
        ";

        return [$sql, $params];
    }

    /** @return array<string, array<string, float[]>> branch code => GL code => 12 months */
    public static function fetchBudgetByBranchAndGl(array $branchCodes, int $budgetYear, ?string $costCenter = null): array
    {
        [$sql, $params] = self::buildMonthlyBudgetSqlAndParams($branchCodes, $budgetYear, $costCenter);
        $rows = DB::connection('pgsql')->select($sql, $params);

        $byBranch = [];
        foreach ($rows as $r) {
            $gl = trim((string) ($r->gl_code ?? ''));
            if ($gl === '') {
                continue;
            }
            $months = [];
            foreach (self::MONTH_KEYS as $k) {
                $months[] = (float) ($r->$k ?? 0);
            }
            $byBranch[(string) $r->branch_code][$gl] = $months;
        }

        return $byBranch;
    }

    public static function fetchGlActualTemplateForBranch(array $branchCodes, int $budgetYear): array
    {
        $codes = array_values(array_unique(array_filter(array_map('trim', $branchCodes))));
        if (empty($codes)) {
            return ['document' => null, 'by_code' => [], 'by_row_order' => [], 'branches' => []];
        }

        $inCodes = implode("','", array_map(fn($c) => strtoupper($c), $codes));

        $headers = DB::connection('pgsql')->select("
            SELECT DISTINCT ON (base_branch_id)
                   base_branch_id, document_no, status, actual_month_count,
                   growth_pct_1, growth_pct_2, growth_pct_3
            FROM ebudget_gl_actual_template
            WHERE UPPER(TRIM(base_branch_id)) IN ('{$inCodes}')
              AND budget_year = ?
              AND COALESCE(status, '') <> 'CANCELLED'
            ORDER BY base_branch_id ASC,
                     CASE WHEN status = 'APPROVED' THEN 0 ELSE 1 END,
                     modify_date DESC NULLS LAST,
                     create_date DESC NULLS LAST,
                     id DESC
        ", [$budgetYear]);

        if (empty($headers)) {
            return ['document' => null, 'by_code' => [], 'by_row_order' => [], 'branches' => []];
        }

        $docPairs = [];
        foreach ($headers as $h) {
            $docPairs[] = "('" . addslashes($h->base_branch_id) . "', '" . addslashes($h->document_no) . "')";
        }
        $pairsStr = implode(',', $docPairs);

        $rows = DB::connection('pgsql')->select("
            SELECT base_branch_id, row_order, code, row_type,
                   COALESCE(actual_value, 0) AS actual_value,
                   COALESCE(per_month_value, 0) AS per_month_value,
                   COALESCE(annualized_value, 0) AS annualized_value,
                   COALESCE(sales_ratio, 0) AS sales_ratio,
                   COALESCE(growth_rate, 0) AS growth_rate
            FROM ebudget_gl_actual_template
            WHERE budget_year = ?
              AND COALESCE(status, '') <> 'CANCELLED'
              AND (base_branch_id, document_no) IN ({$pairsStr})
            ORDER BY row_order ASC, base_branch_id ASC
        ", [$budgetYear]);

        $branches = [];
        foreach ($headers as $h) {
            $branches[strtoupper(trim($h->base_branch_id))] = ['months' => (int) ($h->actual_month_count ?? 0), 'by_code' => []];
        }
        foreach ($rows as $r) {
            $code = trim((string) ($r->code ?? ''));
            if ($code !== '') {
                $branches[strtoupper(trim($r->base_branch_id))]['by_code'][$code] = [
                    'actual_value' => (float) $r->actual_value,
                    'growth_rate' => (float) $r->growth_rate,
                    'sales_ratio' => (float) $r->sales_ratio,
                ];
            }
        }

        if (count($headers) === 1) {
            $h = $headers[0];
            $byCode = [];
            $byRowOrder = [];
            foreach ($rows as $r) {
                $entry = [
                    'actual_value' => self::round2($r->actual_value),
                    'per_month_value' => self::round2($r->per_month_value),
                    'annualized_value' => self::round2($r->annualized_value),
                    'sales_ratio' => self::round2($r->sales_ratio),
                    'growth_rate' => self::round2($r->growth_rate),
                ];
                if ($r->code) {
                    $byCode[trim((string) $r->code)] = $entry;
                }
                if ($r->row_order !== null) {
                    $byRowOrder[(int) $r->row_order] = $entry;
                }
            }
            $docMeta = [
                'document_no' => $h->document_no,
                'status' => $h->status,
                'actual_month_count' => (int) ($h->actual_month_count ?? 0),
                'growth_pct_1' => self::round2($h->growth_pct_1),
                'growth_pct_2' => self::round2($h->growth_pct_2),
                'growth_pct_3' => self::round2($h->growth_pct_3),
            ];
            return ['document' => $docMeta, 'by_code' => $byCode, 'by_row_order' => $byRowOrder, 'branches' => $branches];
        }

        // Consolidated multi-branch
        $aggByOrd = [];
        $branchFh101 = [];
        foreach ($rows as $r) {
            $ordNum = (int) $r->row_order;
            $codeClean = trim((string) ($r->code ?? ''));
            $act = self::round2($r->actual_value);
            $perM = self::round2($r->per_month_value);
            $ann = self::round2($r->annualized_value);
            $gr = self::round2($r->growth_rate);

            if ($codeClean === 'FH101') {
                $branchFh101[$r->base_branch_id] = abs($act);
            }

            if (! isset($aggByOrd[$ordNum])) {
                $aggByOrd[$ordNum] = [
                    'code' => $codeClean,
                    'row_type' => $r->row_type,
                    'actual_value' => 0.0,
                    'per_month_value' => 0.0,
                    'annualized_value' => 0.0,
                    'gr_weighted_num' => 0.0,
                    'gr_weight_den' => 0.0,
                    'gr_vals' => [],
                ];
            }

            $aggByOrd[$ordNum]['actual_value'] += $act;
            $aggByOrd[$ordNum]['per_month_value'] += $perM;
            $aggByOrd[$ordNum]['annualized_value'] += $ann;

            $w = abs($act);
            if ($w > 0.0) {
                $aggByOrd[$ordNum]['gr_weighted_num'] += $gr * $w;
                $aggByOrd[$ordNum]['gr_weight_den'] += $w;
            }
            if ($gr != 0.0) {
                $aggByOrd[$ordNum]['gr_vals'][] = $gr;
            }
        }

        $fh101Total = 0.0;
        foreach ($aggByOrd as $slot) {
            if ($slot['code'] === 'FH101') {
                $fh101Total = self::round2($slot['actual_value']);
                break;
            }
        }

        $byCode = [];
        $byRowOrder = [];
        foreach ($aggByOrd as $ordNum => $slot) {
            $actSum = self::round2($slot['actual_value']);
            $perMSum = self::round2($slot['per_month_value']);
            $annSum = self::round2($slot['annualized_value']);

            $isCalcHeader = in_array($slot['code'], ['H6', 'H7', 'H8'], true);
            if ($fh101Total != 0.0 && ($slot['row_type'] !== 'header' || $isCalcHeader)) {
                $sr = self::round2(($actSum * 100.0) / $fh101Total);
            } else {
                $sr = 0.0;
            }

            if ($slot['gr_weight_den'] > 0.0) {
                $gr = self::round2($slot['gr_weighted_num'] / $slot['gr_weight_den']);
            } elseif (! empty($slot['gr_vals'])) {
                $gr = self::round2(array_sum($slot['gr_vals']) / count($slot['gr_vals']));
            } else {
                $gr = 0.0;
            }

            $entry = [
                'actual_value' => $actSum,
                'per_month_value' => $perMSum,
                'annualized_value' => $annSum,
                'sales_ratio' => $sr,
                'growth_rate' => $gr,
            ];
            if ($slot['code']) {
                $byCode[$slot['code']] = $entry;
            }
            $byRowOrder[$ordNum] = $entry;
        }

        $docMeta = [
            'document_no' => 'รวม ' . count($headers) . ' สาขา TLPH',
            'status' => 'CONSOLIDATED',
            'actual_month_count' => max(array_map(fn($h) => (int) ($h->actual_month_count ?? 0), $headers)),
            'growth_pct_1' => self::round2(array_sum(array_map(fn($h) => (float) $h->growth_pct_1, $headers)) / count($headers)),
            'growth_pct_2' => self::round2(array_sum(array_map(fn($h) => (float) $h->growth_pct_2, $headers)) / count($headers)),
            'growth_pct_3' => self::round2(array_sum(array_map(fn($h) => (float) $h->growth_pct_3, $headers)) / count($headers)),
        ];

        return ['document' => $docMeta, 'by_code' => $byCode, 'by_row_order' => $byRowOrder, 'branches' => $branches];
    }

    /**
     * Sum the branches' monthly amounts, projecting each branch from its own actuals.
     * A branch without a usable GL Actual Template keeps its documents as they are.
     */
    public static function projectBranches(array $branchCodes, array $docsByBranch, array $templatesByBranch, bool $projectionEnabled): array
    {
        $byGl = [];
        $projected = [];
        $documentsOnly = [];

        foreach ($branchCodes as $rawCode) {
            $branch = strtoupper(trim($rawCode));
            $months = $docsByBranch[$branch] ?? [];
            $template = $templatesByBranch[$branch] ?? null;

            if ($projectionEnabled && $template !== null && $template['months'] > 0) {
                $months = DashboardProjectionRules::project($months, $template['by_code'], $template['months']);
                $projected[] = $branch;
            } else {
                $documentsOnly[] = $branch;
            }

            foreach ($months as $gl => $values) {
                if (! isset($byGl[$gl])) {
                    $byGl[$gl] = array_values($values);
                    continue;
                }
                foreach ($values as $m => $value) {
                    $byGl[$gl][$m] += $value;
                }
            }
        }

        return ['by_gl' => $byGl, 'projected_branches' => $projected, 'documents_only_branches' => $documentsOnly];
    }

    public static function buildDashboardData(array $branchInfo, int $budgetYear, ?string $costCenter = null): array
    {
        $targetCodes = $branchInfo['branch_codes'] ?? [$branchInfo['code']];
        $outline = GlActualTemplateRow::orderBy('row_order')->get()->toArray();
        $actualBundle = self::fetchGlActualTemplateForBranch($targetCodes, $budgetYear);

        // Actuals are not split by cost center, so a filtered view cannot be projected.
        $costCenterFiltered = $costCenter !== null && $costCenter !== '' && strtoupper(trim($costCenter)) !== 'ALL';
        $projection = self::projectBranches(
            $targetCodes,
            self::fetchBudgetByBranchAndGl($targetCodes, $budgetYear, $costCenter),
            $actualBundle['branches'],
            ! $costCenterFiltered
        );

        return [
            'branch' => $branchInfo,
            'budget_year' => $budgetYear,
            'cost_center' => $costCenter,
            'gl_actual_document' => $actualBundle['document'],
            'projection' => [
                'cost_center_filtered' => $costCenterFiltered,
                'projected_branches' => $projection['projected_branches'],
                'documents_only_branches' => $projection['documents_only_branches'],
            ],
            'rows' => self::buildRows(
                $outline,
                $projection['by_gl'],
                $actualBundle,
                // The tax is an estimate, so it follows the projection: documents only means documents only.
                ! $costCenterFiltered && $projection['documents_only_branches'] === []
            ),
        ];
    }

    /** Lay the monthly amounts onto the outline and derive section totals, P&L lines and % of revenue. */
    public static function buildRows(array $outline, array $budgetByGl, array $actualBundle, bool $projectTax = false): array
    {
        $footerOrderByCode = [];
        foreach ($outline as $r) {
            if ($r['code'] && $r['row_type'] === 'subtotal') {
                $footerOrderByCode[$r['code']] = (int) $r['row_order'];
            }
        }

        $leafToFooter = [];
        foreach (self::SECTION_LEAF_BLOCKS as [$footerCode, $startOrd, $endOrd]) {
            $footerOrd = $footerOrderByCode[$footerCode] ?? null;
            if ($footerOrd === null) {
                continue;
            }
            for ($ordNum = $startOrd; $ordNum <= $endOrd; $ordNum++) {
                $leafToFooter[$ordNum] = $footerOrd;
            }
        }

        $rowMonths = [];
        $rowActuals = [];
        $byCodeMeta = [];

        foreach ($outline as $item) {
            $ordNum = (int) $item['row_order'];
            $code = trim((string) ($item['code'] ?? ''));
            $rowType = $item['row_type'];
            if ($code !== '') {
                $byCodeMeta[$code] = $ordNum;
            }

            $actSrc = $actualBundle['by_code'][$code] ?? ($actualBundle['by_row_order'][$ordNum] ?? null);
            if ($actSrc) {
                $rowActuals[$ordNum] = $actSrc;
            } else {
                $rowActuals[$ordNum] = array_fill_keys(self::ACTUAL_FIELD_KEYS, 0.0);
            }

            if (($rowType === 'gl' && $code !== '') || $code === self::INTEREST_ROW_CODE) {
                $rowMonths[$ordNum] = $budgetByGl[$code] ?? array_fill(0, 12, 0.0);
            } else {
                $rowMonths[$ordNum] = array_fill(0, 12, 0.0);
            }
        }

        // Section leaf aggregation
        $sectionSums = [];
        foreach ($outline as $item) {
            $ordNum = (int) $item['row_order'];
            if ($item['row_type'] !== 'gl') {
                continue;
            }
            $footerOrd = $leafToFooter[$ordNum] ?? null;
            if ($footerOrd !== null) {
                if (! isset($sectionSums[$footerOrd])) {
                    $sectionSums[$footerOrd] = array_fill(0, 12, 0.0);
                }
                for ($m = 0; $m < 12; $m++) {
                    $sectionSums[$footerOrd][$m] += $rowMonths[$ordNum][$m];
                }
            }
        }

        foreach ($sectionSums as $footerOrd => $monthsList) {
            $rowMonths[$footerOrd] = $monthsList;
        }

        $monthsOf = function ($codeKey) use (&$byCodeMeta, &$rowMonths) {
            $ord = $byCodeMeta[$codeKey] ?? null;
            return $ord !== null ? $rowMonths[$ord] : array_fill(0, 12, 0.0);
        };

        $setMonths = function ($codeKey, $values) use (&$byCodeMeta, &$rowMonths) {
            $ord = $byCodeMeta[$codeKey] ?? null;
            if ($ord !== null) {
                $rowMonths[$ord] = $values;
            }
        };

        // Kept unrounded until output so that rounding errors do not accumulate.
        $addM = fn($a, $b) => array_map(fn($x, $y) => $x + $y, $a, $b);
        $subM = fn($a, $b) => array_map(fn($x, $y) => $x - $y, $a, $b);

        // FH2 = FH201 + FH202 + FH203
        $fh2 = $addM($addM($monthsOf('FH201'), $monthsOf('FH202')), $monthsOf('FH203'));
        $setMonths('FH2', $fh2);

        // FH3 = SUM(FH301..FH313)
        $fh3 = array_fill(0, 12, 0.0);
        for ($i = 301; $i <= 313; $i++) {
            $fh3 = $addM($fh3, $monthsOf("FH{$i}"));
        }
        $setMonths('FH3', $fh3);

        // FH1-H3 (EBITDA) = FH101 - FH2 - FH3
        $fh101 = $monthsOf('FH101');
        $ebitda = $subM($subM($fh101, $fh2), $fh3);
        $setMonths('FH1-H3', $ebitda);

        // SP-B = FH1-H3 - FH410 - FH401
        $spB = $subM($subM($ebitda, $monthsOf('FH410')), $monthsOf('FH401'));
        $setMonths('SP-B', $spB);

        // H6 = SP-B - FH5
        $h6 = $subM($spB, $monthsOf('FH5'));
        $setMonths('H6', $h6);

        // H8 = H6 + 42000005 - FH7
        $h8 = $subM($addM($h6, $monthsOf('42000005')), $monthsOf('FH7'));
        $setMonths('H8', $h8);

        // 61700001 = 20% of the monthly profit before tax; the workbook ignores any document on this GL.
        // A month with a loss has no tax: its cells stay blank, and it counts as 0 in the totals and in FH8.
        $blankMonthsByCode = [];
        if ($projectTax) {
            $blankMonths = array_map(fn ($v) => self::round2($v) < 0, $h8);
            $setMonths(
                self::CORPORATE_TAX_CODE,
                array_map(fn ($v, $blank) => $blank ? 0.0 : $v * self::CORPORATE_TAX_RATE, $h8, $blankMonths)
            );
            $blankMonthsByCode[self::CORPORATE_TAX_CODE] = $blankMonths;
        }

        // FH8 = H8 - 61700001
        $fh8 = $subM($h8, $monthsOf('61700001'));
        $setMonths('FH8', $fh8);

        $interestTotal = array_sum($monthsOf(self::INTEREST_ROW_CODE));
        $totalAdjustments = ['FH7' => $interestTotal, 'H8' => -$interestTotal, 'FH8' => -$interestTotal];
        $revenue = $monthsOf('FH101');
        $revenueTotal = array_sum($revenue);

        $outputRows = [];
        foreach ($outline as $item) {
            $ordNum = (int) $item['row_order'];
            $code = trim((string) ($item['code'] ?? ''));
            $rowType = $item['row_type'];
            $months = $rowMonths[$ordNum];
            $budgetTotal = self::round2(array_sum($months) + ($totalAdjustments[$code] ?? 0));
            $actuals = $rowActuals[$ordNum];

            $yearlyBase = isset(self::YEARLY_PCT_BASES[$code])
                ? array_sum(array_map(fn ($c) => array_sum($monthsOf($c)), self::YEARLY_PCT_BASES[$code]))
                : $revenueTotal;

            $blank = $blankMonthsByCode[$code] ?? array_fill(0, 12, false);

            $pcts = [];
            for ($m = 0; $m < 12; $m++) {
                // H6/H8 are header rows with amounts; the workbook leaves only the interest line without a %.
                $pcts[] = $blank[$m] ? null : ($code !== self::INTEREST_ROW_CODE && $revenue[$m] != 0.0
                    ? self::round2(($months[$m] * 100.0) / $revenue[$m])
                    : 0.0);
            }

            $annVal = $actuals['annualized_value'];
            $diffVsActual = self::round2($budgetTotal - $annVal);

            $hasNonzero = ($actuals['actual_value'] != 0.0)
                || ($actuals['per_month_value'] != 0.0)
                || ($actuals['annualized_value'] != 0.0)
                || ($budgetTotal != 0.0);
            if (! $hasNonzero) {
                foreach ($months as $mVal) {
                    if ($mVal != 0.0) {
                        $hasNonzero = true;
                        break;
                    }
                }
            }

            $rowDict = [
                'row_order' => $ordNum,
                'general_ledger_code' => $code,
                'gl_name' => $item['label'] ?? '',
                'row_type' => $rowType,
                'is_pnl_summary' => in_array($code, self::PNL_SUMMARY_CODES, true),
                'has_nonzero' => $hasNonzero,
                'actual_value' => $actuals['actual_value'],
                'per_month_value' => $actuals['per_month_value'],
                'annualized_value' => $actuals['annualized_value'],
                'sales_ratio' => $actuals['sales_ratio'],
                'growth_rate' => $actuals['growth_rate'],
                'total' => $budgetTotal,
                'diff_vs_actual' => $diffVsActual,
                // Taken from the yearly totals, so the interest line has one too.
                'pct_total' => $yearlyBase != 0.0 ? self::round2(($budgetTotal * 100.0) / $yearlyBase) : 0.0,
            ];

            for ($m = 0; $m < 12; $m++) {
                $rowDict[self::MONTH_KEYS[$m]] = $blank[$m] ? null : self::round2($months[$m]);
                $rowDict[self::PCT_KEYS[$m]] = $pcts[$m];
            }

            $outputRows[] = $rowDict;
        }

        return $outputRows;
    }
}
