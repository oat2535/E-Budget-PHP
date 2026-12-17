<?php

namespace Tests\Unit;

use App\Services\BudgetBreakdownService;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

class BudgetBreakdownServiceTest extends TestCase
{
    private function months(array $values): array
    {
        return array_replace(array_fill(0, 12, 0.0), $values);
    }

    public function test_every_report_has_titled_sections_with_a_known_unit(): void
    {
        $this->assertSame(['vet', 'non-vet', 'fix-asset', 'expense'], BudgetBreakdownService::slugs());

        foreach (BudgetBreakdownService::REPORTS as $slug => $report) {
            $this->assertNotEmpty($report['title'], $slug);
            $this->assertNotEmpty($report['sections'], $slug);
            foreach ($report['sections'] as $section) {
                $this->assertContains($section['unit'], ['count', 'money'], $slug);
                $this->assertArrayHasKey($section['source'], BudgetBreakdownService::SOURCES, $slug);
            }
        }
    }

    public function test_position_adjustment_appears_only_on_the_non_vet_report(): void
    {
        foreach (BudgetBreakdownService::REPORTS as $slug => $report) {
            $sources = array_column($report['sections'], 'source');
            $this->assertSame($slug === 'non-vet', in_array('adjustment', $sources, true), $slug);
        }
    }

    public function test_flat_items_are_sorted_and_closed_by_a_grand_total(): void
    {
        $rows = BudgetBreakdownService::assemble([
            ['labels' => ['สัตวแพทย์ทั่วไป'], 'months' => $this->months([5 => 8, 7 => 8])],
            ['labels' => ['Front Office'], 'months' => $this->months([2 => 4])],
        ], 1);

        $this->assertSame(['item', 'item', 'total'], array_column($rows, 'type'));
        $this->assertSame(['Front Office'], $rows[0]['labels']);
        $this->assertSame(4.0, $rows[0]['total']);
        $this->assertSame(['สัตวแพทย์ทั่วไป'], $rows[1]['labels']);
        $this->assertSame(20.0, $rows[2]['total']);
        $this->assertSame(8.0, $rows[2]['months'][7]);
    }

    public function test_grouped_items_get_a_band_and_a_subtotal_per_group(): void
    {
        $rows = BudgetBreakdownService::assemble([
            ['labels' => ['Tools & Equipment', 'OTHER', 'เครื่องดูดฝุ่น'], 'months' => $this->months([2 => 5000])],
            ['labels' => ['Medical Equipment', 'ลู่วิ่งบก', null], 'months' => $this->months([1 => 65800])],
            ['labels' => ['Medical Equipment', 'OTHER', 'เครื่องกระตุ้นไฟฟ้า(กายภาพ)'], 'months' => $this->months([4 => 180000])],
        ], 3);

        $this->assertSame(
            ['group', 'item', 'item', 'subtotal', 'group', 'item', 'subtotal', 'total'],
            array_column($rows, 'type')
        );
        $this->assertSame(['Medical Equipment'], $rows[0]['labels']);
        $this->assertSame(['OTHER', 'เครื่องกระตุ้นไฟฟ้า(กายภาพ)'], $rows[1]['labels']);
        $this->assertSame(['ลู่วิ่งบก', '–'], $rows[2]['labels']);
        $this->assertSame(245800.0, $rows[3]['total']);
        $this->assertSame(250800.0, $rows[7]['total']);
    }

    #[RequiresPhpExtension('intl')]
    public function test_labels_follow_the_workbook_order_latin_first_then_thai_dictionary_order(): void
    {
        $labels = ['บัตตาเลี่ยน', 'เครื่องดูดฝุ่น', 'สัตวแพทย์ทั่วไป', 'OTHER', 'สัตวแพทย์เฉพาะทาง - คลินิกกระดูก', 'ตู้เป่าขน'];
        $rows = BudgetBreakdownService::assemble(
            array_map(fn (string $label) => ['labels' => [$label], 'months' => $this->months([])], $labels),
            1
        );

        $this->assertSame(
            ['OTHER', 'เครื่องดูดฝุ่น', 'ตู้เป่าขน', 'บัตตาเลี่ยน', 'สัตวแพทย์เฉพาะทาง - คลินิกกระดูก', 'สัตวแพทย์ทั่วไป', 'รวมทั้งหมด'],
            array_merge(...array_column($rows, 'labels'))
        );
    }

    public function test_blank_labels_and_amounts_are_normalised(): void
    {
        $rows = BudgetBreakdownService::assemble([
            ['labels' => ['  ', '(blank)'], 'months' => $this->months([0 => 10.005])],
        ], 2);

        $this->assertSame(['–'], $rows[0]['labels']);
        $this->assertSame(['–'], $rows[1]['labels']);
        $this->assertSame(10.01, $rows[1]['months'][0]);
    }

    public function test_an_empty_section_has_no_rows(): void
    {
        $this->assertSame([], BudgetBreakdownService::assemble([], 2));
    }
}
