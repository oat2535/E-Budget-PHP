<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesDashboardFilters;
use App\Services\BudgetBreakdownService;
use App\Services\SummaryService;
use App\Services\XlsxExportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Summary sub-pages (VET / NON VET / FIX ASSET / EXPENSE): one budget area month by month.
 * Same access rules and filters as the Summary page, including the budget year (system year by default).
 * The {report} route parameter is limited to BudgetBreakdownService::slugs().
 */
class SummaryBreakdownController extends Controller
{
    use ResolvesDashboardFilters;

    public function index(Request $request, string $report): Response
    {
        $config = BudgetBreakdownService::REPORTS[$report];
        $yearData = $this->yearViewData($request);

        return response()
            ->view('budget.summary_breakdown', $this->filterViewData($request) + $yearData + [
                'report' => $report,
                'report_title' => $config['title'],
                'report_menu' => $config['menu'],
                'year_label' => $yearData['selected_year'] + SummaryService::LABEL_YEAR_OFFSET,
            ])
            ->header('Cache-Control', 'no-cache, no-store, must-revalidate');
    }

    public function data(Request $request, string $report): JsonResponse
    {
        [$breakdown, $error] = $this->breakdownOrError($request, $report);

        return $error ?? response()->json(['status' => 'ok'] + $breakdown);
    }

    public function export(Request $request, string $report): Response|JsonResponse
    {
        [$breakdown, $error] = $this->breakdownOrError($request, $report);
        if ($error) {
            return $error;
        }

        $branch = preg_replace('/[^A-Za-z0-9_-]/', '', $breakdown['branch']['code']) ?: 'branch';
        $costCenter = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $breakdown['cost_center']);
        $filename = 'Summary_'.strtoupper($report).'_'.$branch
            .($costCenter === '' ? '' : "_{$costCenter}")."_{$breakdown['year_label']}.xlsx";

        return response(XlsxExportService::buildBreakdownXlsx($breakdown), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control' => 'no-store',
        ]);
    }

    /** @return array{0: ?array, 1: ?JsonResponse} */
    private function breakdownOrError(Request $request, string $report): array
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

        return [BudgetBreakdownService::build($report, $branch, $year, $costCenter), null];
    }
}
