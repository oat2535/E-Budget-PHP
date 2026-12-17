<?php

namespace App\Http\Controllers\Concerns;

use App\Services\BudgetRoleService;
use App\Services\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Access rules and the branch / cost center filters shared by the Dashboard and Summary pages. */
trait ResolvesDashboardFilters
{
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
