<?php

namespace Tests\Unit;

use App\Services\SummaryService;
use PHPUnit\Framework\TestCase;

class SummaryServiceTest extends TestCase
{
    /**
     * Minimal dashboard rows. Each value is [budget total, % of revenue, GL baseline "12", GL baseline % of sales].
     */
    private function rows(array $values): array
    {
        $outline = [
            ['41100001', 'gl'], ['41200004', 'gl'], ['41300002', 'gl'], ['FH101', 'subtotal'],
            ['51000001', 'gl'], ['FH201', 'subtotal'], ['FH2', 'subtotal'], ['FH3', 'subtotal'],
            ['61100003', 'gl'], ['FH8', 'subtotal'],
        ];

        return array_map(fn (array $row) => [
            'general_ledger_code' => $row[0],
            'gl_name' => "name {$row[0]}",
            'row_type' => $row[1],
            'total' => $values[$row[0]][0] ?? 0.0,
            'pct_total' => $values[$row[0]][1] ?? 0.0,
            'annualized_value' => $values[$row[0]][2] ?? 0.0,
            'sales_ratio' => $values[$row[0]][3] ?? 0.0,
        ], $outline);
    }

    private function byCode(array $result): array
    {
        return array_column($result['rows'], null, 'code');
    }

    private function compared(): array
    {
        return SummaryService::compare($this->rows([
            '41100001' => [1300, 104, 1100, 110],
            '41300002' => [-50, -4, -100, -10],
            'FH101' => [1250, 100, 1000, 100],
            'FH2' => [600, 48, 400, 40],
            'FH3' => [300, 24, 320, 32],
            'FH8' => [-100, -8, -200, -20],
        ]));
    }

    public function test_compares_amount_share_and_change_between_years(): void
    {
        $result = $this->compared();
        $revenue = $this->byCode($result)['FH101'];

        $this->assertTrue($result['has_previous']);
        $this->assertSame(['amount' => 1000.0, 'pct' => 100.0], $revenue['previous']);
        $this->assertSame(['amount' => 1250.0, 'pct' => 100.0], $revenue['current']);
        $this->assertSame(250.0, $revenue['diff']);
        $this->assertSame(25.0, $revenue['change_pct']);
    }

    public function test_favorable_depends_on_whether_the_line_earns_or_costs(): void
    {
        $rows = $this->byCode($this->compared());

        $this->assertTrue($rows['FH101']['favorable']);
        $this->assertFalse($rows['FH2']['favorable']);   // cost went up
        $this->assertTrue($rows['FH3']['favorable']);    // cost went down
        $this->assertTrue($rows['FH8']['favorable']);    // smaller loss
        $this->assertTrue($rows['41300002']['favorable']); // smaller discount
    }

    public function test_change_percent_follows_the_workbook_for_a_negative_base(): void
    {
        $net = $this->byCode($this->compared())['FH8'];

        // Workbook: diff / previous = 100 / -200
        $this->assertSame(-50.0, $net['change_pct']);
    }

    public function test_flags_costs_growing_faster_than_revenue(): void
    {
        $rows = $this->byCode($this->compared());

        $this->assertTrue($rows['FH2']['watch']);    // +50% against revenue +25%
        $this->assertFalse($rows['FH3']['watch']);
        $this->assertFalse($rows['FH101']['watch']);
        $this->assertFalse($rows['FH8']['watch']);
    }

    public function test_lists_revenue_accounts_with_amounts_followed_by_the_summary_lines(): void
    {
        $codes = array_column($this->compared()['rows'], 'code');

        // 41200004 is zero in both years; 51000001 and 61100003 are detail accounts.
        $this->assertSame(['41100001', '41300002', 'FH101', 'FH201', 'FH2', 'FH3', 'FH8'], $codes);
    }

    public function test_only_section_totals_and_profit_lines_are_emphasised(): void
    {
        $types = array_column($this->compared()['rows'], 'type', 'code');

        $this->assertSame(
            ['41100001' => 'item', '41300002' => 'item', 'FH101' => 'subtotal', 'FH201' => 'item', 'FH2' => 'subtotal', 'FH3' => 'subtotal', 'FH8' => 'result'],
            $types
        );
    }

    public function test_previous_year_comes_from_the_gl_actual_baseline_columns(): void
    {
        // Share is the template's own "สัดส่วน/ยอดขาย", not one re-derived from the amounts.
        $result = SummaryService::compare($this->rows(['FH101' => [1250, 100, 1000, 100], 'FH2' => [600, 48, 400, 37]]));

        $this->assertSame(['amount' => 400.0, 'pct' => 37.0], $this->byCode($result)['FH2']['previous']);
    }

    public function test_change_percent_is_empty_when_the_previous_amount_is_zero(): void
    {
        $result = SummaryService::compare($this->rows(['FH101' => [500, 100, 400, 100], 'FH2' => [100, 20, 0, 0]]));
        $cost = $this->byCode($result)['FH2'];

        $this->assertSame(100.0, $cost['diff']);
        $this->assertNull($cost['change_pct']);
        $this->assertFalse($cost['watch']);
    }

    public function test_without_a_baseline_only_the_current_year_is_reported(): void
    {
        $result = SummaryService::compare($this->rows(['FH101' => [500, 100]]));

        $this->assertOnlyCurrentYear($result);
    }

    public function test_a_baseline_that_cannot_be_compared_is_left_out(): void
    {
        // e.g. a cost center filter: the actuals are for the whole branch.
        $result = SummaryService::compare($this->rows(['FH101' => [500, 100, 400, 100]]), comparable: false);

        $this->assertOnlyCurrentYear($result);
    }

    private function assertOnlyCurrentYear(array $result): void
    {
        $revenue = $this->byCode($result)['FH101'];

        $this->assertFalse($result['has_previous']);
        $this->assertNull($revenue['previous']);
        $this->assertSame(500.0, $revenue['current']['amount']);
        $this->assertNull($revenue['diff']);
        $this->assertNull($revenue['change_pct']);
        $this->assertNull($revenue['favorable']);
    }
}
