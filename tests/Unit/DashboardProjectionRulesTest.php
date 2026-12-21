<?php

namespace Tests\Unit;

use App\Services\DashboardProjectionRules;
use PHPUnit\Framework\TestCase;

/**
 * Synthetic figures only. Actuals cover 10 months, so D = actual / 10.
 */
class DashboardProjectionRulesTest extends TestCase
{
    private function actual(float $value, float $growthPct = 0.0): array
    {
        return ['actual_value' => $value, 'growth_rate' => $growthPct];
    }

    private function flat(float $value): array
    {
        return array_fill(0, 12, $value);
    }

    private function project(array $docs, array $actuals): array
    {
        return DashboardProjectionRules::project($docs, $actuals, 10);
    }

    /** Actual revenue total = 1000; projected monthly revenue total = 200 + 50 + 10 = 260. */
    private function revenueFixture(): array
    {
        return [
            'docs' => ['41100001' => $this->flat(200), '41100002' => $this->flat(50)],
            'actuals' => [
                '41100001' => $this->actual(600),
                '41100002' => $this->actual(300),
                '41200003' => $this->actual(100),
            ],
        ];
    }

    private function assertMonths(float $expected, array $result, string $gl): void
    {
        $this->assertArrayHasKey($gl, $result);
        foreach ($result[$gl] as $month) {
            $this->assertEqualsWithDelta($expected, $month, 0.0001, "GL {$gl}");
        }
    }

    public function test_document_only_gl_keeps_document_amounts(): void
    {
        $docs = ['41100001' => $this->flat(200), '99999999' => $this->flat(7)];
        $result = $this->project($docs, ['41100001' => $this->actual(600, 50)]);

        $this->assertMonths(200, $result, '41100001');
        $this->assertMonths(7, $result, '99999999');
    }

    public function test_average_gl_uses_actual_per_month_and_ignores_documents(): void
    {
        $result = $this->project(['41200003' => $this->flat(999)], ['41200003' => $this->actual(100)]);

        $this->assertMonths(10, $result, '41200003');
    }

    public function test_growth_gl_ignores_documents_unless_rule_adds_them(): void
    {
        $result = $this->project(
            ['60700003' => $this->flat(999), '60100001' => $this->flat(5)],
            ['60700003' => $this->actual(1000, 10), '60100001' => $this->actual(2000, 5)],
        );

        $this->assertMonths(110, $result, '60700003');
        $this->assertMonths(215, $result, '60100001');
    }

    public function test_growth_gls_that_add_documents_in_the_workbook(): void
    {
        $result = $this->project(
            ['60700016' => $this->flat(5), '61300006' => $this->flat(3)],
            ['60700016' => $this->actual(1000, 10), '61300006' => $this->actual(500)],
        );

        $this->assertMonths(115, $result, '60700016');
        $this->assertMonths(53, $result, '61300006');
    }

    public function test_leasehold_amortisation_is_not_projected(): void
    {
        $result = $this->project(['61300001' => $this->flat(4)], ['61300001' => $this->actual(1000, 10)]);

        $this->assertMonths(4, $result, '61300001');
    }

    public function test_cost_of_goods_and_discount_follow_their_revenue_bases(): void
    {
        $f = $this->revenueFixture();
        $f['actuals'] += [
            '51000002' => $this->actual(150, -1),
            '51000003' => $this->actual(180, -1),
            '51000004' => $this->actual(-10),
        ];
        $result = $this->project($f['docs'], $f['actuals']);

        // PH: (150 - 10) / (600 + 100) = 20% - 1% of (200 + 10)
        $this->assertMonths(210 * 0.19, $result, '51000002');
        // PC: 180 / 300 = 60% - 1% of 50
        $this->assertMonths(50 * 0.59, $result, '51000003');
        // discount: -10 / (600 + 100) of total revenue 260; petshop is not in its base
        $this->assertMonths(260 * (-10 / 700), $result, '51000004');
    }

    public function test_revenue_share_gls(): void
    {
        $f = $this->revenueFixture();
        $f['actuals'] += [
            '52000003' => $this->actual(20),
            '52000017' => $this->actual(30),
            '61400001' => $this->actual(100),
            'H7' => $this->actual(5),
        ];
        $f['docs'] += ['52000003' => $this->flat(999), '52000017' => $this->flat(4)];
        $result = $this->project($f['docs'], $f['actuals']);

        $this->assertMonths(260 * 0.02, $result, '52000003');
        $this->assertMonths(260 * 0.03 + 4, $result, '52000017');
        $this->assertMonths(26, $result, '61400001');
        $this->assertMonths(1.3, $result, 'H7');
    }

    public function test_medical_gls_are_based_on_opd_revenue(): void
    {
        $f = $this->revenueFixture();
        $f['actuals'] += ['52000008' => $this->actual(120), '52000014' => $this->actual(10)];
        $f['docs'] += ['52000008' => $this->flat(3)];
        $result = $this->project($f['docs'], $f['actuals']);

        // doctor fee: ratio over OPD actual (120 / 600), applied to OPD budget
        $this->assertMonths(200 * 0.2 + 3, $result, '52000008');
        // others: ratio over total revenue (10 / 1000), applied to OPD budget
        $this->assertMonths(200 * 0.01, $result, '52000014');
    }

    public function test_rate_gls_apply_growth_rate_to_total_revenue(): void
    {
        $f = $this->revenueFixture();
        $f['actuals'] += ['60200001' => $this->actual(500, 2), '60300002' => $this->actual(500, 1)];
        $f['docs'] += ['60200001' => $this->flat(999), '60300002' => $this->flat(6)];
        $result = $this->project($f['docs'], $f['actuals']);

        $this->assertMonths(5.2, $result, '60200001');
        $this->assertMonths(2.6 + 6, $result, '60300002');
    }

    public function test_zero_revenue_actual_gives_zero_instead_of_dividing_by_zero(): void
    {
        $result = $this->project([], ['52000003' => $this->actual(20), '51000002' => $this->actual(20)]);

        $this->assertMonths(0, $result, '52000003');
        $this->assertMonths(0, $result, '51000002');
    }

    public function test_without_actual_months_documents_are_returned_unchanged(): void
    {
        $docs = ['60700003' => $this->flat(9)];

        $this->assertSame($docs, DashboardProjectionRules::project($docs, ['60700003' => $this->actual(100)], 0));
    }
}
