<?php

namespace App\Services;

/**
 * Monthly projection rules of the "Budget ปี 2027" reference workbook.
 *
 * D = actual / actual months, F = actual ratio to a revenue base, G = growth rate.
 * GL codes not listed here show their budget documents only.
 */
class DashboardProjectionRules
{
    private const OPD = '41100001';

    private const PETSHOP = '41100002';

    private const PET_HOSPITAL_OTHER = '41200003';

    private const REVENUE_CODES = [
        '41100001', '41200001', '41100002', '41200004', '41200002',
        '41200003', '41300001', '41300002', '42000001', '42000019',
    ];

    /** D every month. */
    private const AVERAGE = ['41200003', '41300001', '41300002', '42000001', '42000019'];

    /** total revenue × (F + G). H7 is the interest line. */
    private const REVENUE_SHARE = [
        '52000003', '52000004', '52000005', '52000006', '52000007', '52000015',
        '60100003', '60100004', '60100012', '60100013', '61400001', 'H7',
    ];

    private const REVENUE_SHARE_PLUS_DOCS = ['52000017', '52000001', '60100007'];

    /** OPD revenue × (F + G) + documents; F is over total revenue except the doctor fee. */
    private const OPD_SHARE_PLUS_DOCS = ['52000008', '52000010', '52000011', '52000014', '61300010'];

    private const DOCTOR_FEE = '52000008';

    /** total revenue × G. */
    private const REVENUE_RATE = ['60200001', '60200002', '60200003', '60300001', '60300005'];

    private const REVENUE_RATE_PLUS_DOCS = ['60300002'];

    /** D × (1 + G) + documents. */
    private const GROWTH_PLUS_DOCS = [
        '52000009', '52000012', '52000016',
        '60100001', '60100002', '60100005', '60100008', '60100019',
        '60600001', '60600002', '60600003', '60600004', '60600005', '60600006', '60600007',
        '60700004', '60700007', '60700008', '60700012', '60700014', '60700017',
        '60800001', '60800002', '60800003', '60900001',
        '61100004', '61100005', '61100006', '61200001', '61200002',
        '61300002', '61300004', '61300005', '61300007', '61300008', '61300011', '61300012', '61300013',
    ];

    /** D × (1 + G). */
    private const GROWTH = [
        '42000005', '52000013',
        '60100009', '60100010', '60100011', '60100014', '60100015',
        '60100020', '60100021', '60100022', '60200004',
        '60500001', '60500002', '60500003',
        '60700001', '60700002', '60700003', '60700005', '60700006',
        '60700009', '60700010', '60700013', '60700015', '60700016',
        '61000001', '61000002', '61000003', '61000004', '61000005',
        '61100007', '61200003', '61200004', '61200005',
        '61300001', '61300006', '61300009', '61300014', '61300015', '61300016',
        '61400002',
        '61500002', '61500003', '61500004', '61500005', '61500007', '61500008',
    ];

    /**
     * @param  array<string, float[]>  $docsByGl  12 monthly document amounts per GL
     * @param  array<string, array{actual_value: float, growth_rate: float}>  $actualsByCode  growth_rate in percent
     * @return array<string, float[]> unrounded monthly amounts per GL
     */
    public static function project(array $docsByGl, array $actualsByCode, int $actualMonths): array
    {
        if ($actualMonths <= 0) {
            return $docsByGl;
        }

        $zero = array_fill(0, 12, 0.0);
        $docs = fn ($code) => $docsByGl[$code] ?? $zero;
        $actual = fn ($code) => (float) ($actualsByCode[$code]['actual_value'] ?? 0);
        $actualSum = fn (array $codes) => array_sum(array_map($actual, $codes));
        $growth = fn ($code) => (float) ($actualsByCode[$code]['growth_rate'] ?? 0) / 100;
        $ratio = fn (float $value, float $base) => $base != 0.0 ? $value / $base : 0.0;
        $scale = fn (array $months, float $rate) => array_map(fn ($v) => $v * $rate, $months);
        $add = fn (array $a, array $b) => array_map(fn ($x, $y) => $x + $y, $a, $b);
        $average = fn ($code) => $actual($code) / $actualMonths;

        $out = $docsByGl;

        foreach (self::AVERAGE as $code) {
            $out[$code] = array_fill(0, 12, $average($code));
        }

        // Revenue lines are final from here on; every ratio below is based on them.
        $revenue = $zero;
        foreach (self::REVENUE_CODES as $code) {
            $revenue = $add($revenue, $out[$code] ?? $zero);
        }
        $actualRevenue = $actualSum(self::REVENUE_CODES);
        $share = fn ($code) => $ratio($actual($code), $actualRevenue) + $growth($code);

        $out['51000002'] = $scale(
            $add($docsByGl[self::OPD] ?? $zero, $out[self::PET_HOSPITAL_OTHER]),
            $ratio($actualSum(['51000002', '51000004']), $actualSum([self::OPD, self::PET_HOSPITAL_OTHER])) + $growth('51000002')
        );
        $out['51000003'] = $scale(
            $docs(self::PETSHOP),
            $ratio($actual('51000003'), $actual(self::PETSHOP)) + $growth('51000003')
        );
        $out['51000004'] = $scale(
            $revenue,
            $ratio($actual('51000004'), $actualSum(['41100001', '41200001', '41200004', '41200002', '41200003'])) + $growth('51000004')
        );

        foreach (self::REVENUE_SHARE as $code) {
            $out[$code] = $scale($revenue, $share($code));
        }
        foreach (self::REVENUE_SHARE_PLUS_DOCS as $code) {
            $out[$code] = $add($scale($revenue, $share($code)), $docs($code));
        }
        foreach (self::OPD_SHARE_PLUS_DOCS as $code) {
            $rate = $code === self::DOCTOR_FEE
                ? $ratio($actual($code), $actual(self::OPD)) + $growth($code)
                : $share($code);
            $out[$code] = $add($scale($docs(self::OPD), $rate), $docs($code));
        }
        foreach (self::REVENUE_RATE as $code) {
            $out[$code] = $scale($revenue, $growth($code));
        }
        foreach (self::REVENUE_RATE_PLUS_DOCS as $code) {
            $out[$code] = $add($scale($revenue, $growth($code)), $docs($code));
        }
        foreach (self::GROWTH as $code) {
            $out[$code] = array_fill(0, 12, $average($code) * (1 + $growth($code)));
        }
        foreach (self::GROWTH_PLUS_DOCS as $code) {
            $out[$code] = $add(array_fill(0, 12, $average($code) * (1 + $growth($code))), $docs($code));
        }

        return $out;
    }
}
