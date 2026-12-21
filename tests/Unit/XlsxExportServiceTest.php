<?php

namespace Tests\Unit;

use App\Services\XlsxExportService;
use PHPUnit\Framework\TestCase;
use ZipArchive;

class XlsxExportServiceTest extends TestCase
{
    public function test_blank_month_cells_are_exported_as_empty_cells(): void
    {
        $row = ['row_order' => 1, 'general_ledger_code' => '61700001', 'gl_name' => 'tax', 'row_type' => 'gl',
            'january' => 19.4, 'february' => null, 'total' => 19.4, 'pct_jan' => 1.5, 'pct_feb' => null];

        $bytes = XlsxExportService::buildDashboardXlsx(['budget_year' => 2027, 'branch' => ['code' => 'SN', 'name' => 'x'], 'rows' => [$row]]);

        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($path, $bytes);
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path) === true);
        $sheet = '';
        for ($i = 0; $i < $zip->numFiles; $i++) {
            if (str_contains($zip->getNameIndex($i), 'worksheets/sheet1.xml')) {
                $sheet = $zip->getFromIndex($i);
            }
        }
        $zip->close();
        unlink($path);

        // January is column I, February column J
        $this->assertMatchesRegularExpression('/<c r="I2" s="\\d+"><v>19\\.40<\\/v><\\/c>/', $sheet);
        $this->assertMatchesRegularExpression('/<c r="J2" s="\\d+"\\/>/', $sheet);
        $this->assertDoesNotMatchRegularExpression('/<c r="J2" s="\\d+"><v>/', $sheet);
    }

    public function test_build_dashboard_xlsx_generates_valid_zip(): void
    {
        $payload = [
            'budget_year' => 2026,
            'branch' => [
                'code' => 'PM',
                'name' => 'สาขาประดิษฐ์มนูธรรม',
            ],
            'gl_actual_document' => [
                'actual_year' => 2025,
                'actual_month_count' => 9,
                'growth_pct_1' => 10,
                'growth_pct_2' => 5,
                'growth_pct_3' => 2,
            ],
            'rows' => [
                [
                    'row_order' => 1,
                    'general_ledger_code' => 'H1',
                    'gl_name' => 'รายได้',
                    'row_type' => 'header',
                    'is_header' => true,
                    'is_subtotal' => false,
                    'actual_value' => 0, 'per_month_value' => 0, 'annualized_value' => 0,
                    'sales_ratio' => 0, 'growth_rate' => 0,
                    'january' => 0, 'february' => 0, 'march' => 0, 'april' => 0, 'may' => 0, 'june' => 0,
                    'july' => 0, 'august' => 0, 'september' => 0, 'october' => 0, 'november' => 0, 'december' => 0,
                    'total' => 0,
                    'pct_jan' => 0, 'pct_feb' => 0, 'pct_mar' => 0, 'pct_apr' => 0, 'pct_may' => 0, 'pct_jun' => 0,
                    'pct_jul' => 0, 'pct_aug' => 0, 'pct_sep' => 0, 'pct_oct' => 0, 'pct_nov' => 0, 'pct_dec' => 0,
                ],
                [
                    'row_order' => 2,
                    'general_ledger_code' => '41100001',
                    'gl_name' => 'รายได้ค่ารักษา OPD/IPD',
                    'row_type' => 'gl',
                    'is_header' => false,
                    'is_subtotal' => false,
                    'actual_value' => 250000.00, 'per_month_value' => 27777.78, 'annualized_value' => 333333.36,
                    'sales_ratio' => 100.00, 'growth_rate' => -1.00,
                    'january' => 100000.50, 'february' => 120000.00, 'march' => 110000.00, 'april' => 0, 'may' => 0, 'june' => 0,
                    'july' => 0, 'august' => 0, 'september' => 0, 'october' => 0, 'november' => 0, 'december' => 0,
                    'total' => 330000.50,
                    'pct_jan' => 0, 'pct_feb' => 0, 'pct_mar' => 0, 'pct_apr' => 0, 'pct_may' => 0, 'pct_jun' => 0,
                    'pct_jul' => 0, 'pct_aug' => 0, 'pct_sep' => 0, 'pct_oct' => 0, 'pct_nov' => 0, 'pct_dec' => 0,
                    'pct_total' => 61.88,
                ],
            ],
        ];

        $xlsxBytes = XlsxExportService::buildDashboardXlsx($payload);
        $this->assertNotEmpty($xlsxBytes);

        // Standard ZIP header: PK\x03\x04
        $this->assertStringStartsWith("PK\x03\x04", $xlsxBytes);

        // Open in ZipArchive and verify OOXML parts
        $tmpFile = tempnam(sys_get_temp_dir(), 'xlsx_test_');
        file_put_contents($tmpFile, $xlsxBytes);

        $zip = new ZipArchive();
        $res = $zip->open($tmpFile);
        $this->assertTrue($res === true);

        $this->assertNotFalse($zip->locateName('[Content_Types].xml'));
        $this->assertNotFalse($zip->locateName('xl/workbook.xml'));
        $this->assertNotFalse($zip->locateName('xl/worksheets/sheet1.xml'));
        $this->assertNotFalse($zip->locateName('xl/styles.xml'));

        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('41100001', $sheetXml);
        $this->assertStringContainsString('330000.50', $sheetXml);
        foreach (['Jan', 'Dec', 'Total', '% Jan', '% Dec', '% Total'] as $header) {
            $this->assertStringContainsString("<t>{$header}</t>", $sheetXml);
        }
        $this->assertStringContainsString('<v>61.88</v>', $sheetXml);

        $zip->close();
        @unlink($tmpFile);
    }

    public function test_summary_xlsx_keeps_signed_numbers_and_leaves_missing_figures_blank(): void
    {
        $line = fn (array $override) => $override + [
            'label' => 'บรรทัด', 'section' => 'revenue', 'type' => 'item',
            'previous' => ['amount' => 100.0, 'pct' => 50.0],
            'current' => ['amount' => -627231.4, 'pct' => -1.59],
            'diff' => -627331.4, 'change_pct' => -12.5,
        ];

        $sheet = $this->sheetXml(XlsxExportService::buildSummaryXlsx([
            'previous_label' => 2026,
            'current_label' => 2027,
            'sections' => ['revenue' => 'รายได้'],
            'rows' => [
                $line(['label' => 'หัก รับคืน & อื่นๆ']),
                $line(['previous' => null, 'diff' => null, 'change_pct' => null, 'type' => 'subtotal']),
            ],
        ]));

        foreach (['รายละเอียด', 'ปี 2026', 'ปี 2027', 'ผลต่าง', 'รายได้', 'หัก รับคืน &amp; อื่นๆ'] as $text) {
            $this->assertStringContainsString("<t>{$text}</t>", $sheet);
        }
        // Row 3 is the section band, rows 4 and 5 the lines. Percentages are stored as fractions.
        $this->assertMatchesRegularExpression('#<c r="D4" s="\d+"><v>-627231.4</v></c>#', $sheet);
        $this->assertMatchesRegularExpression('#<c r="G4" s="\d+"><v>-0.125</v></c>#', $sheet);
        $this->assertMatchesRegularExpression('#<c r="B5" s="\d+"/>#', $sheet);
        $this->assertMatchesRegularExpression('#<c r="F5" s="\d+"/>#', $sheet);
        $this->assertStringContainsString('<mergeCell ref="B1:C1"/>', $sheet);
    }

    public function test_breakdown_xlsx_stacks_sections_with_real_numbers_and_group_bands(): void
    {
        $months = fn (array $values) => array_replace(array_fill(0, 12, 0.0), $values);
        $sheet = $this->sheetXml(XlsxExportService::buildBreakdownXlsx([
            'title' => 'Fix Asset',
            'branch' => ['code' => 'SN', 'name' => 'สาขาสาทรนราธิวาส'],
            'cost_center' => null,
            'year_label' => 2027,
            'sections' => [
                [
                    'title' => 'ค่าเสื่อมสะสม/เดือน', 'unit' => 'money', 'unit_label' => 'บาท',
                    'label_headers' => ['รายละเอียด', 'รายละเอียดเพิ่มเติม'], 'grouped' => true,
                    'rows' => [
                        ['type' => 'group', 'labels' => ['Renovate'], 'months' => null, 'total' => null],
                        ['type' => 'item', 'labels' => ['OTHER', 'ICU / Rehab & Lobby'], 'months' => $months([0 => 1458.33]), 'total' => 1458.33],
                        ['type' => 'subtotal', 'labels' => ['รวม Renovate'], 'months' => $months([0 => 1458.33]), 'total' => 1458.33],
                        ['type' => 'total', 'labels' => ['รวมทั้งหมด'], 'months' => $months([0 => 1458.33]), 'total' => 1458.33],
                    ],
                ],
                [
                    'title' => 'จำนวนคน', 'unit' => 'count', 'unit_label' => 'คน',
                    'label_headers' => ['ตำแหน่ง'], 'grouped' => false,
                    'rows' => [
                        ['type' => 'item', 'labels' => ['เจ้าหน้าที่ OPD'], 'months' => $months([1 => 1, 3 => -1]), 'total' => 0.0],
                        ['type' => 'total', 'labels' => ['รวมทั้งหมด'], 'months' => $months([1 => 1, 3 => -1]), 'total' => 0.0],
                    ],
                ],
            ],
        ]));

        foreach (['ค่าเสื่อมสะสม/เดือน (บาท)', 'จำนวนคน (คน)', 'Renovate', 'รวม Renovate', 'ICU / Rehab &amp; Lobby', 'Jan', 'Dec', 'Total'] as $text) {
            $this->assertStringContainsString("<t>{$text}</t>", $sheet);
        }
        $this->assertStringContainsString('<v>1458.33</v>', $sheet);
        $this->assertStringContainsString('<v>-1</v>', $sheet);
        $this->assertStringContainsString('state="frozen"', $sheet);
    }

    private function sheetXml(string $xlsxBytes): string
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'xlsx_test_');
        file_put_contents($tmpFile, $xlsxBytes);
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($tmpFile) === true);
        $this->assertNotFalse(simplexml_load_string($zip->getFromName('xl/styles.xml')));
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertNotFalse(simplexml_load_string($sheet));
        $zip->close();
        @unlink($tmpFile);

        return $sheet;
    }
}
