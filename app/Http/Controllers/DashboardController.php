<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesDashboardFilters;
use App\Models\SystemSetting;
use App\Services\DashboardService;
use App\Services\XlsxExportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class DashboardController extends Controller
{
    use ResolvesDashboardFilters;

    public function index(Request $request): View|Response
    {
        $filters = $this->filterViewData($request);

        $budgetYears = DashboardService::getDashboardBudgetYears();
        $selectedYear = (int) SystemSetting::current()->active_budget_year;
        $requestedYear = $request->query('year');
        if ($requestedYear && is_numeric($requestedYear) && in_array((int) $requestedYear, $budgetYears, true)) {
            $selectedYear = (int) $requestedYear;
        }

        return response()
            ->view('budget.dashboard', $filters + [
                'budget_years' => $budgetYears,
                'selected_year' => $selectedYear,
            ])
            ->header('Cache-Control', 'no-cache, no-store, must-revalidate')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0');
    }

    private function resolveDashboardPayloadOrError(Request $request): array
    {
        [$branchDict, $error] = $this->resolveBranchFilter($request);
        if ($error) {
            return [null, null, $error];
        }

        $rawYear = $request->query('year');
        if ($rawYear === null || trim((string) $rawYear) === '') {
            $budgetYear = (int) SystemSetting::current()->active_budget_year;
        } else {
            if (! is_numeric($rawYear)) {
                return [null, null, $this->filterError('ปีงบประมาณไม่ถูกต้อง', 400)];
            }
            $budgetYear = (int) $rawYear;
        }

        [$costCenter, $error] = $this->resolveCostCenterFilter($request);
        if ($error) {
            return [null, null, $error];
        }

        $payload = DashboardService::buildDashboardData($branchDict, $budgetYear, $costCenter);
        return [$branchDict, $budgetYear, $payload];
    }

    public function data(Request $request): JsonResponse
    {
        [$branchDict, $budgetYear, $result] = $this->resolveDashboardPayloadOrError($request);
        if ($result instanceof JsonResponse) {
            return $result;
        }

        return response()->json(array_merge(['status' => 'ok'], $result));
    }

    public function export(Request $request): Response|JsonResponse
    {
        [$branchDict, $budgetYear, $result] = $this->resolveDashboardPayloadOrError($request);
        if ($result instanceof JsonResponse) {
            return $result;
        }

        $xlsxBytes = XlsxExportService::buildDashboardXlsx($result);

        $safeBranch = preg_replace('/[^A-Za-z0-9_-]/', '', $branchDict['code']) ?: 'branch';
        $safeCostCenter = ! empty($result['cost_center']) ? '_' . preg_replace('/[^A-Za-z0-9_-]/', '', $result['cost_center']) : '';
        $filename = "Dashboard_{$safeBranch}{$safeCostCenter}_{$budgetYear}.xlsx";

        return response($xlsxBytes, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control' => 'no-store',
        ]);
    }
}
