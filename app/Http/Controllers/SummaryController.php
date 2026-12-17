<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesDashboardFilters;
use App\Models\SystemSetting;
use App\Services\BudgetRoleService;
use App\Services\SummaryService;
use App\Services\XlsxExportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The Summary landing page (menu buttons only, no figures) and the OVERVIEW page:
 * year-on-year budget comparison. Same access rules and filters as the Dashboard: the chosen budget
 * year (system year by default) is compared with the year before it.
 */
class SummaryController extends Controller
{
    use ResolvesDashboardFilters;

    /** Lets the user pick a Summary menu; nothing is queried until one is opened. */
    public function home(Request $request): Response
    {
        if (! BudgetRoleService::canAccessDashboard($request)) {
            abort(403, 'ไม่มีสิทธิ์ในการเข้าถึงแดชบอร์ด');
        }

        return response()
            ->view('budget.summary_home', [
                'year_label' => (int) SystemSetting::current()->active_budget_year + SummaryService::LABEL_YEAR_OFFSET,
            ])
            ->header('Cache-Control', 'no-cache, no-store, must-revalidate');
    }

    public function index(Request $request): Response
    {
        $yearData = $this->yearViewData($request);
        $year = $yearData['selected_year'];

        return response()
            ->view('budget.summary', $this->filterViewData($request) + $yearData + [
                'current_label' => $year + SummaryService::LABEL_YEAR_OFFSET,
                'previous_label' => $year - 1 + SummaryService::LABEL_YEAR_OFFSET,
            ])
            ->header('Cache-Control', 'no-cache, no-store, must-revalidate');
    }

    public function data(Request $request): JsonResponse
    {
        [$summary, $error] = $this->summaryOrError($request);

        return $error ?? response()->json(['status' => 'ok'] + $summary);
    }

    public function export(Request $request): Response|JsonResponse
    {
        [$summary, $error] = $this->summaryOrError($request);
        if ($error) {
            return $error;
        }

        $branch = preg_replace('/[^A-Za-z0-9_-]/', '', $summary['branch']['code']) ?: 'branch';
        $costCenter = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $summary['cost_center']);
        $filename = 'Summary_'.$branch.($costCenter === '' ? '' : "_{$costCenter}")."_{$summary['current_label']}.xlsx";

        return response(XlsxExportService::buildSummaryXlsx($summary), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control' => 'no-store',
        ]);
    }

    /** @return array{0: ?array, 1: ?JsonResponse} */
    private function summaryOrError(Request $request): array
    {
        [$branch, $error] = $this->resolveBranchFilter($request);
        if ($error) {
            return [null, $error];
        }

        [$costCenter, $error] = $this->resolveCostCenterFilter($request);
        if ($error) {
            return [null, $error];
        }

        [$year, $error] = $this->resolveYearFilter($request);
        if ($error) {
            return [null, $error];
        }

        return [SummaryService::build($branch, $year, $costCenter), null];
    }
}
