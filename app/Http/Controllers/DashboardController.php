<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesDashboardFilters;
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
        return response()
            ->view('budget.dashboard', $this->filterViewData($request) + $this->yearViewData($request))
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

        [$budgetYear, $error] = $this->resolveYearFilter($request);
        if ($error) {
            return [null, null, $error];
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
