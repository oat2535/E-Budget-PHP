<?php

/*
|--------------------------------------------------------------------------
| User manual (/manual)
|--------------------------------------------------------------------------
|
| One entry per section, in reading order. Each section is a Markdown file
| in resources/manual and is the unit of permission:
|
|   id        anchor on the manual page (/manual#id) and prefix of its sub-heading anchors
|   title     heading shown in the table of contents and on the section card
|   icon      feather icon name
|   file      Markdown file name in resources/manual
|   audience  who may read it (see UserManualService):
|               all                 everyone who is signed in
|               editor              can create budgets (not view-only)
|               dashboard           can open Dashboard and Summary
|               gl_actual_template  can open GL Actual Template
|               admin               privileged users (Freeze, budget year, Item Master)
|   routes    route names whose navbar "คู่มือ" button opens this section
|
| Production caches config (php artisan config:cache): re-run it after editing
| this file. Editing a Markdown file needs nothing; its cache follows the file.
|
*/

return [
    'sections' => [
        [
            'id' => 'getting-started',
            'title' => 'เริ่มต้นใช้งาน',
            'icon' => 'compass',
            'file' => 'getting-started.md',
            'audience' => 'all',
            'routes' => ['budget_add_home'],
        ],
        [
            'id' => 'budget-list',
            'title' => 'Budget List (รายการเอกสารงบประมาณ)',
            'icon' => 'list',
            'file' => 'budget-list.md',
            'audience' => 'all',
            'routes' => ['budget_list'],
        ],
        [
            'id' => 'budget-list-edit',
            'title' => 'แก้ไขและยกเลิกเอกสารของตัวเอง',
            'icon' => 'edit-2',
            'file' => 'budget-list-edit.md',
            'audience' => 'editor',
            'routes' => [],
        ],
        [
            'id' => 'manpower',
            'title' => 'Manpower (VET, NON VET, Position Adjustment)',
            'icon' => 'users',
            'file' => 'manpower.md',
            'audience' => 'editor',
            'routes' => ['budget_add', 'budget_add_non_vet', 'budget_add_adjustment'],
        ],
        [
            'id' => 'fix-asset',
            'title' => 'Fix Asset (สินทรัพย์ถาวร)',
            'icon' => 'package',
            'file' => 'fix-asset.md',
            'audience' => 'editor',
            'routes' => [
                'budget_add_medical_equipment',
                'budget_add_computer_equipment',
                'budget_add_furniture',
                'budget_add_tools_equipment',
                'budget_add_car',
                'budget_add_renovate',
                'budget_add_software',
            ],
        ],
        [
            'id' => 'other-expense',
            'title' => 'Other Expense (EXPENSE, Revenue)',
            'icon' => 'file-text',
            'file' => 'other-expense.md',
            'audience' => 'editor',
            'routes' => ['budget_add_gl_entry', 'budget_add_revenue'],
        ],
        [
            'id' => 'gl-actual-template',
            'title' => 'GL Actual Template',
            'icon' => 'grid',
            'file' => 'gl-actual-template.md',
            'audience' => 'gl_actual_template',
            'routes' => ['budget_add_gl_actual_template'],
        ],
        [
            'id' => 'dashboard',
            'title' => 'Dashboard',
            'icon' => 'bar-chart-2',
            'file' => 'dashboard.md',
            'audience' => 'dashboard',
            'routes' => ['budget_dashboard'],
        ],
        [
            'id' => 'summary',
            'title' => 'Summary',
            'icon' => 'pie-chart',
            'file' => 'summary.md',
            'audience' => 'dashboard',
            'routes' => ['budget_summary', 'budget_summary_overview', 'budget_summary_breakdown'],
        ],
        [
            'id' => 'admin',
            'title' => 'สำหรับผู้ดูแลระบบ',
            'icon' => 'shield',
            'file' => 'admin.md',
            'audience' => 'admin',
            'routes' => ['admin_item_master'],
        ],
        [
            'id' => 'faq',
            'title' => 'ปัญหาที่พบบ่อย',
            'icon' => 'help-circle',
            'file' => 'faq.md',
            'audience' => 'all',
            'routes' => [],
        ],
    ],
];
