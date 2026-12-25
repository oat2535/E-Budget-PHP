<?php

namespace App\Support;

/**
 * The Add Budget forms, in menu order: the landing page cards and the two-row menu under each form's title
 * both read this list, so a form is added or renamed in one place. Budget Plan stays out (hidden for now,
 * still reachable by its URL).
 */
final class AddBudgetMenu
{
    private const GL_ACTUAL_TEMPLATE = 'budget_add_gl_actual_template';

    private const GROUPS = [
        [
            'key' => 'manpower',
            'label' => 'MANPOWER',
            'text' => 'งบกำลังคน: ค่าแรงสัตวแพทย์ พนักงาน และการปรับตำแหน่ง',
            'items' => [
                ['route' => 'budget_add', 'label' => 'VET Manpower', 'icon' => 'user-plus', 'text' => 'ค่าแรงสัตวแพทย์รายชั่วโมง'],
                ['route' => 'budget_add_non_vet', 'label' => 'NON VET Manpower', 'icon' => 'users', 'text' => 'เงินเดือนและค่าวัดระดับ/ตำแหน่ง'],
                ['route' => 'budget_add_adjustment', 'label' => 'Position Adjustment', 'icon' => 'repeat', 'text' => 'ปรับตำแหน่งจากเดิมเป็นใหม่'],
            ],
        ],
        [
            'key' => 'fix-asset',
            'label' => 'FIX ASSET',
            'text' => 'งบซื้อสินทรัพย์ถาวร ตั้งแต่ 5,000 บาท พร้อมค่าเสื่อมราคารายเดือน',
            'items' => [
                ['route' => 'budget_add_medical_equipment', 'label' => 'Medical Equipment', 'icon' => 'activity', 'text' => 'เครื่องมือแพทย์'],
                ['route' => 'budget_add_computer_equipment', 'label' => 'Computer Equipment', 'icon' => 'monitor', 'text' => 'คอมพิวเตอร์และอุปกรณ์'],
                ['route' => 'budget_add_furniture', 'label' => 'Furniture', 'icon' => 'box', 'text' => 'เฟอร์นิเจอร์'],
                ['route' => 'budget_add_tools_equipment', 'label' => 'Tools & Equipment', 'icon' => 'tool', 'text' => 'เครื่องมือเครื่องใช้'],
                ['route' => 'budget_add_car', 'label' => 'CAR', 'icon' => 'truck', 'text' => 'รถยนต์'],
                ['route' => 'budget_add_renovate', 'label' => 'Renovate', 'icon' => 'home', 'text' => 'ปรับปรุงอาคารและสถานที่'],
                ['route' => 'budget_add_software', 'label' => 'Software', 'icon' => 'code', 'text' => 'ซอฟต์แวร์และไลเซนส์'],
            ],
        ],
        [
            'key' => 'other-expense',
            'label' => 'OTHER EXPENSE',
            'text' => 'งบค่าใช้จ่ายอื่นและรายได้ รายเดือน แยกตามบัญชี GL',
            'items' => [
                ['route' => 'budget_add_gl_entry', 'label' => 'EXPENSE', 'icon' => 'file-text', 'text' => 'ค่าใช้จ่ายอื่นตามบัญชี GL'],
                ['route' => 'budget_add_revenue', 'label' => 'Revenue', 'icon' => 'trending-up', 'text' => 'รายได้ตามบัญชี GL'],
                ['route' => self::GL_ACTUAL_TEMPLATE, 'label' => 'GL Actual Template', 'icon' => 'grid', 'text' => 'ยอดจริงของปีก่อน (ผู้ดูแลระบบ)'],
            ],
        ],
    ];

    /**
     * @param  bool  $withGlActualTemplate  BudgetRoleService::canAccessGlActualTemplate() for the viewer
     * @return list<array{key: string, label: string, text: string, items: list<array{route: string, label: string, icon: string, text: string}>}>
     */
    public static function groups(bool $withGlActualTemplate): array
    {
        if ($withGlActualTemplate) {
            return self::GROUPS;
        }

        return array_map(function (array $group) {
            $group['items'] = array_values(array_filter($group['items'], fn ($item) => $item['route'] !== self::GL_ACTUAL_TEMPLATE));

            return $group;
        }, self::GROUPS);
    }

    /** A form's menu entry (route, label, icon, text), or null for a route outside the menu. */
    public static function item(string $route): ?array
    {
        foreach (self::GROUPS as $group) {
            foreach ($group['items'] as $item) {
                if ($item['route'] === $route) {
                    return $item;
                }
            }
        }

        return null;
    }

    /** The feather icon of a form, as shown on the landing page, in its page title and in Item Master. */
    public static function icon(string $route): string
    {
        return self::item($route)['icon'] ?? 'plus-circle';
    }

    /** The group a form route belongs to, or null for a route outside the menu. */
    public static function groupOf(string $route, bool $withGlActualTemplate): ?array
    {
        foreach (self::groups($withGlActualTemplate) as $group) {
            foreach ($group['items'] as $item) {
                if ($item['route'] === $route) {
                    return $group;
                }
            }
        }

        return null;
    }
}
