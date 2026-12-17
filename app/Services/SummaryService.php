<?php

namespace App\Services;

/**
 * Year-on-year comparison (the workbook's "สรุป" sheet): this year's budget against last year's
 * GL Actual baseline. Both come from the Dashboard rows; nothing is re-derived here.
 */
class SummaryService
{
    /** The stored budget year is the year it was prepared in; it is shown as the year it plans for. */
    public const LABEL_YEAR_OFFSET = 1;

    private const REVENUE_CODE = 'FH101';

    /** Summary lines after the revenue accounts: section => [section title, row codes]. */
    private const SECTIONS = [
        'revenue' => ['รายได้', [self::REVENUE_CODE]],
        'cost' => ['ต้นทุนขายและค่าใช้จ่ายในการขาย', ['FH201', 'FH202', 'FH203', 'FH2']],
        'admin' => ['ค่าใช้จ่ายในการบริหาร', [
            'FH301', 'FH302', 'FH303', 'FH304', 'FH305', 'FH306', 'FH307',
            'FH308', 'FH309', 'FH310', 'FH311', 'FH312', 'FH313', 'FH3',
        ]],
        'depreciation' => ['กำไรก่อนและหลังค่าเสื่อมราคา', ['FH1-H3', 'FH410', 'FH401', 'SP-B']],
        'net' => ['ค่าใช้จ่ายระหว่างกัน ดอกเบี้ย และภาษี', ['FH5', 'H6', 'FH7', '61700001', 'FH8']],
    ];

    private const PROFIT_CODES = ['FH1-H3', 'SP-B', 'H6', 'FH8'];

    /** Section totals, emphasised on screen; the other lines read as their breakdown. */
    private const TOTAL_CODES = [self::REVENUE_CODE, 'FH2', 'FH3'];

    public static function build(array $branchInfo, int $budgetYear, ?string $costCenter = null): array
    {
        $dashboard = DashboardService::buildDashboardData($branchInfo, $budgetYear, $costCenter);

        return array_merge([
            'branch' => $branchInfo,
            'cost_center' => $costCenter,
            'budget_year' => $budgetYear,
            'current_label' => $budgetYear + self::LABEL_YEAR_OFFSET,
            'previous_label' => $budgetYear - 1 + self::LABEL_YEAR_OFFSET,
            'projection' => $dashboard['projection'],
            // Actuals are not split by cost center, so they cannot be set against one.
        ], self::compare($dashboard['rows'], ! $dashboard['projection']['cost_center_filtered']));
    }

    /**
     * @param  array  $rows  Dashboard rows of the budget year
     * @param  bool  $comparable  false when the baseline does not cover the same scope as the budget
     * @return array{has_previous: bool, sections: array<string, string>, rows: list<array>}
     */
    public static function compare(array $rows, bool $comparable = true): array
    {
        $byCode = array_column($rows, null, 'general_ledger_code');

        $hasPrevious = false;
        foreach ($comparable ? $rows : [] as $row) {
            if ((float) $row['annualized_value'] !== 0.0) {
                $hasPrevious = true;
                break;
            }
        }

        $revenueChange = $hasPrevious
            ? self::changePct(self::total($byCode, self::REVENUE_CODE), self::baseline($byCode, self::REVENUE_CODE))
            : null;

        $lines = [];
        foreach (self::outline($rows, $byCode, $hasPrevious) as [$section, $code]) {
            $source = $byCode[$code];
            $isProfit = in_array($code, self::PROFIT_CODES, true);
            // Accounts listed above the revenue total are revenue (discounts are negative revenue).
            $kind = $section === 'revenue' || $isProfit ? 'income' : 'expense';

            $line = [
                'code' => $code,
                'label' => $source['gl_name'],
                'section' => $section,
                'kind' => $kind,
                'type' => $isProfit ? 'result' : (in_array($code, self::TOTAL_CODES, true) ? 'subtotal' : 'item'),
                'previous' => null,
                'current' => ['amount' => (float) $source['total'], 'pct' => (float) $source['pct_total']],
                'diff' => null,
                'change_pct' => null,
                'favorable' => null,
                'watch' => false,
            ];

            if ($hasPrevious) {
                $line['previous'] = [
                    'amount' => (float) $source['annualized_value'],
                    'pct' => (float) $source['sales_ratio'],
                ];
                $diff = round($line['current']['amount'] - $line['previous']['amount'], 2);
                $line['diff'] = $diff;
                $line['change_pct'] = self::changePct($line['current']['amount'], $line['previous']['amount']);
                $line['favorable'] = $diff === 0.0 ? null : ($kind === 'income' ? $diff > 0 : $diff < 0);
                $line['watch'] = $kind === 'expense'
                    && $line['change_pct'] !== null
                    && $revenueChange !== null
                    && $line['change_pct'] > $revenueChange;
            }

            $lines[] = $line;
        }

        return [
            'has_previous' => $hasPrevious,
            'sections' => array_map(fn (array $section) => $section[0], self::SECTIONS),
            'rows' => $lines,
        ];
    }

    /** @return list<array{string, string}> [section, row code] in display order */
    private static function outline(array $rows, array $byCode, bool $hasPrevious): array
    {
        $lines = [];

        // Revenue accounts are whatever the outline lists above the revenue total.
        foreach ($rows as $row) {
            $code = $row['general_ledger_code'];
            if ($code === self::REVENUE_CODE) {
                break;
            }
            $used = self::total($byCode, $code) !== 0.0 || ($hasPrevious && self::baseline($byCode, $code) !== 0.0);
            if ($row['row_type'] === 'gl' && $used) {
                $lines[] = ['revenue', $code];
            }
        }

        foreach (self::SECTIONS as $section => [, $codes]) {
            foreach ($codes as $code) {
                if (isset($byCode[$code])) {
                    $lines[] = [$section, $code];
                }
            }
        }

        return $lines;
    }

    private static function total(array $rowsByCode, string $code): float
    {
        return (float) ($rowsByCode[$code]['total'] ?? 0);
    }

    /** The "12" column of the Dashboard's GL Actual baseline. */
    private static function baseline(array $rowsByCode, string $code): float
    {
        return (float) ($rowsByCode[$code]['annualized_value'] ?? 0);
    }

    /** Change over the previous amount, signed as the workbook computes it; null when there is no base. */
    private static function changePct(float $current, float $previous): ?float
    {
        return $previous === 0.0 ? null : round(($current - $previous) * 100 / $previous, 2);
    }
}
