<?php

namespace App\Http\Controllers\Concerns;

use App\Models\SystemSetting;
use App\Services\BudgetRoleService;
use App\Services\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Access rules and the branch / cost center / budget year filters shared by the Dashboard and Summary pages. */
trait ResolvesDashboardFilters
{
    /** Lowest and highest budget year (the year a budget is prepared) a request may ask for. */
    private const MIN_BUDGET_YEAR = 2000;

    private const MAX_BUDGET_YEAR = 2100;

    /**
     * View data for the budget year dropdown: every year that has budget data plus the system year.
     * A requested year outside that list falls back to the system year.
     */
    private function yearViewData(Request $request): array
    {
        $budgetYears = DashboardService::getDashboardBudgetYears();
        $requested = $this->requestedYear($request);
        $selectedYear = in_array($requested, $budgetYears, true) ? $requested : $this->systemBudgetYear();

        return ['budget_years' => $budgetYears, 'selected_year' => $selectedYear];
    }

    /**
     * The budget year an API call asks for; no year means the system year.
     * Checked by shape and range only, so the year list is not queried on every call.
     *
     * @return array{0: ?int, 1: ?JsonResponse} [budget year, error response]
     */
    private function resolveYearFilter(Request $request): array
    {
        $year = $this->requestedYear($request);
        if ($year === null) {
            return [$this->systemBudgetYear(), null];
        }
        if ($year < self::MIN_BUDGET_YEAR || $year > self::MAX_BUDGET_YEAR) {
            return [null, $this->filterError('ปีงบประมาณไม่ถูกต้อง', 400)];
        }

        return [$year, null];
    }

    /** The `year` query value: null when absent or blank, 0 when it is not a plain whole number. */
    private function requestedYear(Request $request): ?int
    {
        $raw = $request->query('year');
        if ($raw === null || (is_string($raw) && trim($raw) === '')) {
            return null;
        }

        return is_string($raw) && ctype_digit(trim($raw)) ? (int) trim($raw) : 0;
    }

    private function systemBudgetYear(): int
    {
        return (int) SystemSetting::current()->active_budget_year;
    }

    /** View data for the branch and cost center dropdowns. Aborts when the user may not see the page. */
    private function filterViewData(Request $request): array
    {
        if (! BudgetRoleService::canAccessDashboard($request)) {
            abort(403, 'ไม่มีสิทธิ์ในการเข้าถึงแดชบอร์ด');
        }

        $allowedBranches = DashboardService::getAllowedBranchesForDashboard($request);
        $allowedCodes = array_column($allowedBranches, 'code');
        $requestedBranch = strtoupper(trim((string) $request->query('branch', '')));
        $selectedBranch = ($requestedBranch && in_array($requestedBranch, $allowedCodes, true)) ? $requestedBranch : '';

        $allowedCostCenters = BudgetRoleService::getAllowedCostCentersForDashboard($request);
        $selectedCostCenter = (string) $request->query('cost_center', '');
        $costCenterNames = array_column($allowedCostCenters, 'name');
        if ($selectedCostCenter !== '' && ! in_array($selectedCostCenter, $costCenterNames, true) && strtoupper($selectedCostCenter) !== 'ALL') {
            $selectedCostCenter = '';
        }
        if ($selectedCostCenter === '' && count($allowedCostCenters) === 1) {
            $selectedCostCenter = $allowedCostCenters[0]['name'];
        }

        return [
            'allowed_branches' => $allowedBranches,
            'selected_branch' => $selectedBranch,
            'is_single_branch_locked' => count($allowedBranches) === 1,
            'can_view_all_branches' => DashboardService::canViewAllBranchesDashboard($request),
            'allowed_cost_centers' => $allowedCostCenters,
            'selected_cost_center' => $selectedCostCenter,
        ];
    }

    /** @return array{0: ?array, 1: ?JsonResponse} [branch, error response] */
    private function resolveBranchFilter(Request $request): array
    {
        if (! BudgetRoleService::canAccessDashboard($request)) {
            return [null, $this->filterError('ไม่มีสิทธิ์ในการเข้าถึงแดชบอร์ด', 403)];
        }

        [$branch, $message, $status] = DashboardService::validateDashboardBranch($request, $request->query('branch'));

        return $message ? [null, $this->filterError($message, $status)] : [$branch, null];
    }

    /** @return array{0: ?string, 1: ?JsonResponse} [cost center name or null for all, error response] */
    private function resolveCostCenterFilter(Request $request): array
    {
        $requested = trim((string) $request->query('cost_center', ''));
        if ($requested === '' || strtoupper($requested) === 'ALL') {
            return [null, null];
        }

        foreach (BudgetRoleService::getAllowedCostCentersForDashboard($request) as $cc) {
            if (strcasecmp($cc['name'], $requested) === 0 || strcasecmp($cc['code'], $requested) === 0) {
                return [$cc['name'], null];
            }
        }

        return [null, $this->filterError('ท่านไม่มีสิทธิ์เข้าดูข้อมูล Cost Center นี้', 403)];
    }

    private function filterError(string $message, int $status): JsonResponse
    {
        return response()->json(['status' => 'error', 'message' => $message], $status);
    }
}
