<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Month-by-month breakdown of one budget area for the Summary sub-pages
 * (VET / NON VET / FIX ASSET / EXPENSE), mirroring the pivot sheets of the branch budget workbook.
 *
 * Every page is a list of sections with the same shape, so one renderer and one Excel builder serve all four.
 */
class BudgetBreakdownService
{
    public const EMPTY_LABEL = '–';

    /**
     * Where each section reads from. `labels` are the row label expressions (outermost group first),
     * `measures` the monthly figures summed per row, `month` the month column (default md.month).
     */
    public const SOURCES = [
        'vet' => [
            'from' => 'ebudget_vet_manpower v INNER JOIN ebudget_monthly_detail md ON md.vet_budget_id = v.id',
            'labels' => ['v.position_name'],
            'measures' => ['headcount' => 'md.headcount', 'cost' => 'md.cost'],
        ],
        'non_vet' => [
            'from' => 'ebudget_non_vet_manpower v INNER JOIN ebudget_monthly_detail md ON md.non_vet_budget_id = v.id',
            'labels' => ['v.position_name'],
            'measures' => [
                'headcount' => 'md.headcount',
                'cost' => 'COALESCE(md.salary, 0) + COALESCE(md.position_allowance, 0)',
            ],
        ],
        'adjustment' => [
            'from' => 'ebudget_position_adjustment v INNER JOIN ebudget_monthly_detail md ON md.position_adj_id = v.id',
            // Same label as the workbook ("new // old" level); fall back to the position names when both are blank.
            'labels' => ["COALESCE(NULLIF(CONCAT_WS(' // ', NULLIF(TRIM(v.new_description), ''), NULLIF(TRIM(v.old_description), '')), ''), CONCAT_WS(' -> ', v.old_position_name, v.new_position_name))"],
            'measures' => ['headcount' => 'md.headcount', 'cost' => 'md.cost'],
        ],
        'fix_asset' => [
            'from' => null, // the seven asset tables as one relation, see fixAssetFrom()
            'month' => 'v.month',
            'labels' => ['v.category', 'v.item_name', 'v.description'],
            'measures' => ['cost' => 'v.cost', 'depreciation' => 'v.cumulative_depreciation'],
        ],
        'expense' => [
            'from' => 'ebudget_gl_entry v INNER JOIN ebudget_gl_entry_monthly_detail md ON md.gl_entry_id = v.id'
                .' LEFT JOIN master_data_ebudget_general_ledger_master glm ON glm.gl_code = v.general_ledger_code',
            'labels' => ["COALESCE(NULLIF(TRIM(glm.gl_name), ''), v.general_ledger_code)", 'v.detail_note'],
            'measures' => ['amount' => 'md.amount'],
        ],
    ];

    /** Asset category names as the workbook shows them, keyed by DashboardService::FIX_ASSET_SOURCES tag. */
    private const ASSET_CATEGORIES = [
        'MED' => 'Medical Equipment',
        'COMP' => 'Computer Equipment',
        'FURN' => 'Furniture',
        'TOOL' => 'Tools & Equipment',
        'CAR' => 'CAR',
        'RENO' => 'Renovate',
        'SOFT' => 'Software',
    ];

    public const REPORTS = [
        'vet' => [
            'title' => 'VET Manpower',
            'menu' => 'VET',
            'sections' => [
                ['key' => 'vet_count', 'title' => 'จำนวนชั่วโมง', 'source' => 'vet', 'measure' => 'headcount', 'unit' => 'count', 'unit_label' => 'ชั่วโมง', 'label_headers' => ['ตำแหน่ง']],
                ['key' => 'vet_cost', 'title' => 'งบประมาณ', 'source' => 'vet', 'measure' => 'cost', 'unit' => 'money', 'unit_label' => 'บาท', 'label_headers' => ['ตำแหน่ง']],
            ],
            'kpis' => [
                ['section' => 'vet_cost', 'label' => 'งบประมาณรวมทั้งปี', 'value' => 'total'],
                ['section' => 'vet_count', 'label' => 'จำนวนชั่วโมงที่เพิ่ม', 'value' => 'total'],
            ],
        ],
        'non-vet' => [
            'title' => 'NON VET Manpower',
            'menu' => 'NON VET',
            'sections' => [
                ['key' => 'non_vet_count', 'title' => 'NON VET Manpower · จำนวนคน', 'source' => 'non_vet', 'measure' => 'headcount', 'unit' => 'count', 'unit_label' => 'คน', 'label_headers' => ['ตำแหน่ง']],
                ['key' => 'non_vet_cost', 'title' => 'NON VET Manpower · งบประมาณ', 'source' => 'non_vet', 'measure' => 'cost', 'unit' => 'money', 'unit_label' => 'บาท', 'label_headers' => ['ตำแหน่ง']],
                ['key' => 'adjustment_count', 'title' => 'Position Adjustment · จำนวนคน', 'source' => 'adjustment', 'measure' => 'headcount', 'unit' => 'count', 'unit_label' => 'คน', 'label_headers' => ['ระดับใหม่ // ระดับเดิม']],
                ['key' => 'adjustment_cost', 'title' => 'Position Adjustment · งบประมาณ', 'source' => 'adjustment', 'measure' => 'cost', 'unit' => 'money', 'unit_label' => 'บาท', 'label_headers' => ['ระดับใหม่ // ระดับเดิม']],
            ],
            'kpis' => [
                ['section' => 'non_vet_cost', 'label' => 'งบ NON VET Manpower', 'value' => 'total'],
                ['section' => 'non_vet_count', 'label' => 'จำนวนคนที่เพิ่ม', 'value' => 'total'],
                ['section' => 'adjustment_cost', 'label' => 'งบ Position Adjustment', 'value' => 'total'],
                ['section' => 'adjustment_count', 'label' => 'จำนวนคนที่ปรับตำแหน่ง', 'value' => 'total'],
            ],
        ],
        'fix-asset' => [
            'title' => 'Fix Asset',
            'menu' => 'FIX ASSET',
            'sections' => [
                ['key' => 'asset_cost', 'title' => 'งบประมาณรายเดือน (มูลค่าซื้อ)', 'source' => 'fix_asset', 'measure' => 'cost', 'unit' => 'money', 'unit_label' => 'บาท', 'label_headers' => ['รายละเอียด', 'รายละเอียดเพิ่มเติม']],
                ['key' => 'asset_depreciation', 'title' => 'ค่าเสื่อมสะสม/เดือน', 'source' => 'fix_asset', 'measure' => 'depreciation', 'unit' => 'money', 'unit_label' => 'บาท', 'label_headers' => ['รายละเอียด', 'รายละเอียดเพิ่มเติม']],
            ],
            'kpis' => [
                ['section' => 'asset_cost', 'label' => 'มูลค่าซื้อรวมทั้งปี', 'value' => 'total'],
                ['section' => 'asset_depreciation', 'label' => 'ค่าเสื่อมรวมทั้งปี', 'value' => 'total'],
                ['section' => 'asset_cost', 'label' => 'จำนวนรายการ', 'value' => 'items'],
            ],
        ],
        'expense' => [
            'title' => 'Expense (GL Entry)',
            'menu' => 'EXPENSE',
            'sections' => [
                ['key' => 'expense_amount', 'title' => 'งบประมาณรายเดือน', 'source' => 'expense', 'measure' => 'amount', 'unit' => 'money', 'unit_label' => 'บาท', 'label_headers' => ['รายละเอียด']],
            ],
            'kpis' => [
                ['section' => 'expense_amount', 'label' => 'งบประมาณรวมทั้งปี', 'value' => 'total'],
                ['section' => 'expense_amount', 'label' => 'จำนวนบัญชี GL', 'value' => 'groups'],
                ['section' => 'expense_amount', 'label' => 'จำนวนรายการ', 'value' => 'items'],
            ],
        ],
    ];

    /** @return string[] report slugs in menu order */
    public static function slugs(): array
    {
        return array_keys(self::REPORTS);
    }

    /**
     * @param  array  $branch  resolved branch from DashboardService::validateDashboardBranch()
     * @param  int  $year  budget year as stored (labels add SummaryService::LABEL_YEAR_OFFSET)
     */
    public static function build(string $report, array $branch, int $year, ?string $costCenter = null): array
    {
        $config = self::REPORTS[$report];
        $codes = array_values(array_unique(array_map(fn ($c) => strtoupper(trim($c)), $branch['branch_codes'])));

        // One query per source, shared by the sections that read it.
        $itemsBySource = [];
        foreach (array_unique(array_column($config['sections'], 'source')) as $source) {
            $itemsBySource[$source] = self::fetchSource($source, $codes, $year, $costCenter);
        }

        $sections = [];
        foreach ($config['sections'] as $section) {
            $depth = count(self::SOURCES[$section['source']]['labels']);
            $items = array_map(fn (array $item) => [
                'labels' => $item['labels'],
                'months' => $item['measures'][$section['measure']],
            ], $itemsBySource[$section['source']]);

            $sections[] = [
                'key' => $section['key'],
                'title' => $section['title'],
                'unit' => $section['unit'],
                'unit_label' => $section['unit_label'],
                'label_headers' => $section['label_headers'],
                'grouped' => $depth > 1,
                'rows' => self::assemble($items, $depth),
            ];
        }

        return [
            'report' => $report,
            'title' => $config['title'],
            'branch' => ['code' => $branch['code'], 'name' => $branch['name'] ?? $branch['code']],
            'cost_center' => $costCenter,
            'budget_year' => $year,
            'year_label' => $year + SummaryService::LABEL_YEAR_OFFSET,
            'sections' => $sections,
            'kpis' => self::kpis($config['kpis'], $sections),
        ];
    }

    /**
     * Sorts the items, groups them by their first label when there is more than one label
     * (a band row, the items, then a subtotal) and closes with a grand total.
     *
     * @param  array<int, array{labels: array<int, ?string>, months: float[]}>  $items
     */
    public static function assemble(array $items, int $depth): array
    {
        if ($items === []) {
            return [];
        }

        $items = array_map(fn (array $item) => [
            'labels' => array_map([self::class, 'label'], array_slice(array_pad($item['labels'], $depth, null), 0, $depth)),
            'months' => array_map(fn ($v) => round((float) $v, 2), array_pad(array_values($item['months']), 12, 0.0)),
        ], $items);

        $compare = self::labelComparator();
        usort($items, function (array $a, array $b) use ($compare) {
            foreach ($a['labels'] as $i => $label) {
                $cmp = $compare($label, $b['labels'][$i]);
                if ($cmp !== 0) {
                    return $cmp;
                }
            }

            return 0;
        });

        $rows = [];
        $grand = array_fill(0, 12, 0.0);

        if ($depth === 1) {
            foreach ($items as $item) {
                $rows[] = self::row('item', $item['labels'], $item['months']);
                $grand = self::addMonths($grand, $item['months']);
            }
        } else {
            $groups = [];
            foreach ($items as $item) {
                $groups[$item['labels'][0]][] = $item;
            }
            foreach ($groups as $name => $members) {
                $rows[] = ['type' => 'group', 'labels' => [(string) $name], 'months' => null, 'total' => null];
                $subtotal = array_fill(0, 12, 0.0);
                foreach ($members as $item) {
                    $rows[] = self::row('item', array_slice($item['labels'], 1), $item['months']);
                    $subtotal = self::addMonths($subtotal, $item['months']);
                }
                $rows[] = self::row('subtotal', ['รวม '.$name], $subtotal);
                $grand = self::addMonths($grand, $subtotal);
            }
        }

        $rows[] = self::row('total', ['รวมทั้งหมด'], $grand);

        return $rows;
    }

    /** @return array<int, array{labels: array, measures: array<string, float[]>}> */
    private static function fetchSource(string $source, array $branchCodes, int $year, ?string $costCenter): array
    {
        $spec = self::SOURCES[$source];
        $params = [];

        $labelSelect = [];
        foreach ($spec['labels'] as $i => $expr) {
            $labelSelect[] = "{$expr} AS l{$i}";
        }
        $measureSelect = [];
        foreach ($spec['measures'] as $name => $expr) {
            $measureSelect[] = "SUM(COALESCE({$expr}, 0)) AS m_{$name}";
        }
        $groupBy = implode(', ', array_merge(range(1, count($spec['labels'])), [count($spec['labels']) + 1]));

        $branchMarks = implode(', ', array_fill(0, count($branchCodes), '?'));
        $where = "UPPER(TRIM(v.base_branch_id)) IN ({$branchMarks}) AND v.budget_year = ? AND COALESCE(v.status, '') <> 'CANCELLED'";
        array_push($params, ...$branchCodes);
        $params[] = $year;

        if ($costCenter !== null) {
            $variants = DashboardService::costCenterNameVariants($costCenter);
            $where .= ' AND v.cost_center_name IN ('.implode(', ', array_fill(0, count($variants), '?')).')';
            array_push($params, ...$variants);
        }

        $from = $source === 'fix_asset' ? self::fixAssetFrom() : $spec['from'];
        $month = $spec['month'] ?? 'md.month';

        $sql = 'SELECT '.implode(', ', $labelSelect).", {$month} AS month_num, ".implode(', ', $measureSelect)
            ." FROM {$from} WHERE {$where} AND {$month} BETWEEN 1 AND 12 GROUP BY {$groupBy}";

        $items = [];
        foreach (DB::connection('pgsql')->select($sql, $params) as $r) {
            $labels = [];
            foreach (array_keys($spec['labels']) as $i) {
                $labels[] = $r->{"l{$i}"};
            }
            $key = json_encode(array_map([self::class, 'label'], $labels));
            if (! isset($items[$key])) {
                $items[$key] = ['labels' => $labels, 'measures' => []];
                foreach (array_keys($spec['measures']) as $name) {
                    $items[$key]['measures'][$name] = array_fill(0, 12, 0.0);
                }
            }
            foreach (array_keys($spec['measures']) as $name) {
                $items[$key]['measures'][$name][(int) $r->month_num - 1] += (float) $r->{"m_{$name}"};
            }
        }

        return array_values($items);
    }

    /** The seven asset tables as one relation, each tagged with its category. */
    private static function fixAssetFrom(): string
    {
        $legs = [];
        foreach (DashboardService::FIX_ASSET_SOURCES as [$tag, $modelClass, $fkCol]) {
            $table = (new $modelClass)->getTable();
            $category = self::ASSET_CATEGORIES[$tag];
            $legs[] = "SELECT '{$category}'::text AS category, a.item_name::text AS item_name, a.description::text AS description,"
                .' a.base_branch_id, a.budget_year, a.status, a.cost_center_name, md.month, md.cost, md.cumulative_depreciation'
                ." FROM {$table} a INNER JOIN ebudget_monthly_detail md ON md.{$fkCol} = a.id";
        }

        return '('.implode(' UNION ALL ', $legs).') v';
    }

    private static function kpis(array $specs, array $sections): array
    {
        $byKey = array_column($sections, null, 'key');
        $kpis = [];
        foreach ($specs as $spec) {
            $section = $byKey[$spec['section']];
            $rows = $section['rows'];
            $value = match ($spec['value']) {
                'groups' => count(array_filter($rows, fn ($r) => $r['type'] === 'group')),
                'items' => count(array_filter($rows, fn ($r) => $r['type'] === 'item')),
                default => $rows === [] ? 0.0 : end($rows)['total'],
            };
            $kpis[] = [
                'label' => $spec['label'],
                'value' => $value,
                'unit' => $spec['value'] === 'total' ? $section['unit'] : 'count',
                'unit_label' => $spec['value'] === 'total' ? $section['unit_label'] : 'รายการ',
            ];
        }

        return $kpis;
    }

    private static function row(string $type, array $labels, array $months): array
    {
        $months = array_map(fn ($v) => round($v, 2), $months);

        return ['type' => $type, 'labels' => $labels, 'months' => $months, 'total' => round(array_sum($months), 2)];
    }

    private static function addMonths(array $a, array $b): array
    {
        foreach ($b as $i => $v) {
            $a[$i] += $v;
        }

        return $a;
    }

    /**
     * Excel's pivot order: Latin labels first, then Thai in dictionary order (เครื่อง… under ค),
     * when the intl extension is installed; otherwise a natural, case-insensitive byte order.
     */
    private static function labelComparator(): \Closure
    {
        if (class_exists(\Collator::class)) {
            $collator = new \Collator('th_TH@colReorder=latn-thai');
            $collator->setAttribute(\Collator::NUMERIC_COLLATION, \Collator::ON);

            return fn (string $a, string $b) => $collator->compare($a, $b);
        }

        return fn (string $a, string $b) => strnatcasecmp($a, $b);
    }

    public static function label(?string $value): string
    {
        $value = trim((string) $value);

        return ($value === '' || $value === '(blank)') ? self::EMPTY_LABEL : $value;
    }
}
