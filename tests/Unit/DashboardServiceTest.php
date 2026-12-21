<?php

namespace Tests\Unit;

use App\Models\GlActualTemplateRow;
use App\Models\SystemSetting;
use App\Services\BudgetRoleService;
use App\Services\DashboardService;
use Tests\TestCase;

class DashboardServiceTest extends TestCase
{
    public function test_get_all_branches(): void
    {
        $all = DashboardService::getAllBranches();
        $tlph = DashboardService::getTlphBranches();

        $this->assertNotEmpty($all);
        $this->assertSame($tlph, $all);

        $map = array_column($all, 'name', 'code');
        $this->assertArrayHasKey('HO', $map);
        $this->assertArrayHasKey('PM', $map);
        $this->assertArrayHasKey('R5', $map);
        $this->assertArrayHasKey('AP', $map);
        $this->assertArrayHasKey('BN', $map);
        $this->assertArrayHasKey('TK', $map);
        $this->assertSame('ทองหล่อฉลองภูเก็ต สาขาเกาะแก้ว', $map['TK']);
    }

    public function test_get_tlph_branches(): void
    {
        $tlph = DashboardService::getTlphBranches();
        $this->assertNotEmpty($tlph);
        $codes = array_column($tlph, 'code');
        $this->assertContains('PM', $codes);
        $this->assertContains('R5', $codes);
    }

    public function test_get_dashboard_budget_years(): void
    {
        $years = DashboardService::getDashboardBudgetYears();
        $this->assertNotEmpty($years);
        $activeYear = (int) SystemSetting::current()->active_budget_year;
        $this->assertContains($activeYear, $years);
    }

    public function test_pnl_summary_constants(): void
    {
        $this->assertContains('FH101', DashboardService::PNL_SUMMARY_CODES);
        $this->assertContains('FH2', DashboardService::PNL_SUMMARY_CODES);
        $this->assertContains('FH3', DashboardService::PNL_SUMMARY_CODES);
        $this->assertContains('FH1-H3', DashboardService::PNL_SUMMARY_CODES);
        $this->assertContains('SP-B', DashboardService::PNL_SUMMARY_CODES);
        $this->assertContains('H6', DashboardService::PNL_SUMMARY_CODES);
        $this->assertContains('H8', DashboardService::PNL_SUMMARY_CODES);
        $this->assertContains('FH8', DashboardService::PNL_SUMMARY_CODES);
    }

    private function months(float $value): array
    {
        return array_fill(0, 12, $value);
    }

    private function template(int $months, array $actuals): array
    {
        return [
            'months' => $months,
            'by_code' => array_map(fn ($v) => ['actual_value' => $v, 'growth_rate' => 0.0], $actuals),
        ];
    }

    private function rowsByCode(array $budgetByGl, bool $projectTax = false): array
    {
        $outline = GlActualTemplateRow::orderBy('row_order')->get()->toArray();
        $rows = DashboardService::buildRows($outline, $budgetByGl, ['by_code' => [], 'by_row_order' => []], $projectTax);

        return array_column($rows, null, 'general_ledger_code');
    }

    public function test_project_branches_projects_each_branch_with_its_own_actuals(): void
    {
        $result = DashboardService::projectBranches(
            ['AP', 'SN', 'PM'],
            ['PM' => ['41100001' => $this->months(5), '60700003' => $this->months(7)]],
            ['AP' => $this->template(10, ['60700003' => 100.0]), 'SN' => $this->template(5, ['60700003' => 100.0])],
            true
        );

        // AP 100/10 + SN 100/5 + PM documents (no template)
        $this->assertEqualsWithDelta(37.0, $result['by_gl']['60700003'][0], 0.0001);
        $this->assertEqualsWithDelta(5.0, $result['by_gl']['41100001'][11], 0.0001);
        $this->assertSame(['AP', 'SN'], $result['projected_branches']);
        $this->assertSame(['PM'], $result['documents_only_branches']);
    }

    public function test_project_branches_shows_documents_only_when_projection_is_off(): void
    {
        $result = DashboardService::projectBranches(
            ['AP'],
            ['AP' => ['60700003' => $this->months(7)]],
            ['AP' => $this->template(10, ['60700003' => 100.0])],
            false
        );

        $this->assertEqualsWithDelta(7.0, $result['by_gl']['60700003'][0], 0.0001);
        $this->assertSame([], $result['projected_branches']);
    }

    public function test_percent_columns_are_shares_of_total_revenue(): void
    {
        $rows = $this->rowsByCode([
            '41100001' => $this->months(150),
            '41100002' => $this->months(50),
            '60700003' => $this->months(20),
        ]);

        $this->assertSame(75.0, $rows['41100001']['pct_jan']);
        $this->assertSame(100.0, $rows['FH101']['pct_jan']);
        $this->assertSame(10.0, $rows['60700003']['pct_jan']);
        $this->assertSame(10.0, $rows['FH308']['pct_dec']);
    }

    public function test_interest_line_is_deducted_in_totals_but_not_in_months(): void
    {
        $rows = $this->rowsByCode([
            '41100001' => $this->months(100),
            'H7' => $this->months(2),
            '61500002' => $this->months(3),
        ]);

        $this->assertSame(2.0, $rows['H7']['january']);
        $this->assertSame(24.0, $rows['H7']['total']);
        $this->assertSame(3.0, $rows['FH7']['january']);
        $this->assertSame(60.0, $rows['FH7']['total']);
        $this->assertSame(97.0, $rows['H8']['january']);
        $this->assertSame(1140.0, $rows['H8']['total']);
        $this->assertSame(1140.0, $rows['FH8']['total']);
        $this->assertSame(0.0, $rows['H7']['pct_jan']);
        // H6 and H8 are profit lines even though the outline types them as headers
        $this->assertSame(100.0, $rows['H6']['pct_jan']);
        $this->assertSame(97.0, $rows['H8']['pct_jan']);
    }

    public function test_yearly_percent_is_the_row_total_over_total_revenue(): void
    {
        $months = $this->months(0);
        $months[0] = 600.0;

        // revenue total 1200, interest total 24
        $rows = $this->rowsByCode([
            '41100001' => $this->months(75),
            '41100002' => $this->months(25),
            '60700003' => $months,
            'H7' => $this->months(2),
        ]);

        $this->assertSame(75.0, $rows['41100001']['pct_total']);
        $this->assertSame(100.0, $rows['FH101']['pct_total']);
        // from the yearly totals, not an average of the monthly percentages
        $this->assertSame(50.0, $rows['60700003']['pct_total']);
        $this->assertSame(2.0, $rows['H7']['pct_total']);
        $this->assertSame(2.0, $rows['FH7']['pct_total']);
    }

    public function test_yearly_percent_of_cost_lines_uses_their_own_revenue(): void
    {
        $rows = $this->rowsByCode([
            '41100001' => $this->months(60),
            '41200003' => $this->months(20),
            '41100002' => $this->months(120),
            '51000002' => $this->months(8),
            '51000003' => $this->months(30),
            '51000004' => $this->months(-4),
            '52000008' => $this->months(12),
        ]);

        // revenue total per month is 200
        $this->assertSame(10.0, $rows['51000002']['pct_total']);
        $this->assertSame(-5.0, $rows['51000004']['pct_total']);
        $this->assertSame(25.0, $rows['51000003']['pct_total']);
        $this->assertSame(20.0, $rows['52000008']['pct_total']);
        // monthly columns stay on total revenue
        $this->assertSame(4.0, $rows['51000002']['pct_jan']);
    }

    public function test_corporate_tax_is_twenty_percent_of_monthly_profit_before_tax(): void
    {
        $revenue = $this->months(100);
        $revenue[1] = -50.0; // a loss month: the tax cell stays blank

        $rows = $this->rowsByCode([
            '41100001' => $revenue,
            'H7' => $this->months(2),
            '61500002' => $this->months(3),
            '61700001' => $this->months(999), // documents are ignored when the tax is projected
        ], true);

        // H8 per month = revenue - interest rows (the H7 header is deducted in yearly totals only)
        $this->assertSame(19.4, $rows['61700001']['january']);
        // a negative profit before tax leaves the month blank, amount and percentage alike
        $this->assertNull($rows['61700001']['february']);
        $this->assertNull($rows['61700001']['pct_feb']);
        $this->assertSame(19.4, $rows['61700001']['march']);
        // yearly tax = sum of the taxed months, not 20% of the yearly profit net of the interest header
        $this->assertEqualsWithDelta(0.2 * 11 * 97, $rows['61700001']['total'], 0.01);
        $this->assertEqualsWithDelta($rows['H8']['total'] - $rows['61700001']['total'], $rows['FH8']['total'], 0.01);
        // a blank month is a month without tax: net profit equals profit before tax
        $this->assertSame($rows['H8']['february'], $rows['FH8']['february']);
        $this->assertSame(round($rows['H8']['january'] - 19.4, 2), $rows['FH8']['january']);
    }

    public function test_corporate_tax_shows_zero_when_profit_before_tax_is_exactly_zero(): void
    {
        $rows = $this->rowsByCode([
            '41100001' => $this->months(100),
            '61500002' => $this->months(100),
        ], true);

        $this->assertSame(0.0, $rows['61700001']['january']);
        $this->assertSame(0.0, $rows['61700001']['pct_jan']);
    }

    public function test_corporate_tax_keeps_documents_when_projection_is_off(): void
    {
        $rows = $this->rowsByCode([
            '41100001' => $this->months(100),
            '61700001' => $this->months(7),
        ]);

        $this->assertSame(7.0, $rows['61700001']['january']);
        $this->assertSame(93.0, $rows['FH8']['january']);
    }

    public function test_yearly_percent_is_zero_without_revenue(): void
    {
        $rows = $this->rowsByCode(['60700003' => $this->months(10)]);

        $this->assertSame(0.0, $rows['60700003']['pct_total']);
    }
}
