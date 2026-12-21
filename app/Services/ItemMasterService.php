<?php

namespace App\Services;

use App\Models\BudgetItemMaster;
use App\Models\BudgetSubCategoryMaster;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Admin upkeep of the budget item master: the positions and fixed-asset items users pick in documents.
 *
 * Each sub-category uses only some of the table's columns; the others are stored as 0 (they are NOT NULL).
 */
class ItemMasterService
{
    public const KIND_VET = 'vet';

    public const KIND_NON_VET = 'non_vet';

    public const KIND_ASSET = 'asset';

    /** Sub-categories that hold their own items; position adjustments reuse the VET and NON VET items. */
    public const SUB_CATEGORIES = [
        1 => ['category_id' => 1, 'kind' => self::KIND_VET],
        2 => ['category_id' => 1, 'kind' => self::KIND_NON_VET],
        4 => ['category_id' => 2, 'kind' => self::KIND_ASSET],
        5 => ['category_id' => 2, 'kind' => self::KIND_ASSET],
        6 => ['category_id' => 2, 'kind' => self::KIND_ASSET],
        7 => ['category_id' => 2, 'kind' => self::KIND_ASSET],
        8 => ['category_id' => 2, 'kind' => self::KIND_ASSET],
        9 => ['category_id' => 2, 'kind' => self::KIND_ASSET],
        10 => ['category_id' => 2, 'kind' => self::KIND_ASSET],
    ];

    /**
     * Columns each kind takes from the form besides the item name.
     * The GL is not one of them: Add Budget sets each document line's GL from its document type
     * (BudgetService::resolveEquipmentGlCode() and the VET / NON VET GL constants), so the item master
     * leaves general_ledger_code as it is.
     */
    public const FIELDS = [
        self::KIND_VET => ['salary', 'estimated_shift_allowance'],
        self::KIND_NON_VET => ['salary', 'position_allowance'],
        self::KIND_ASSET => ['purchase_price'],
    ];

    private const AMOUNT_COLUMNS = ['salary', 'estimated_shift_allowance', 'position_allowance', 'total_salary', 'purchase_price'];

    /** Document tables whose item_master_id is a foreign key to the item master. */
    private const DOCUMENT_TABLES = [
        'ebudget_vet_manpower', 'ebudget_non_vet_manpower', 'ebudget_position_adjustment',
        'ebudget_medical_equipment', 'ebudget_computer_equipment', 'ebudget_furniture',
        'ebudget_tools_equipment', 'ebudget_car', 'ebudget_renovate', 'ebudget_software',
    ];

    public static function kindOf(int $subCategoryId): ?string
    {
        return self::SUB_CATEGORIES[$subCategoryId]['kind'] ?? null;
    }

    /** @return list<array{id: int, label: string, kind: string}> in display order */
    public static function subCategories(): array
    {
        $names = BudgetSubCategoryMaster::whereIn('id', array_keys(self::SUB_CATEGORIES))->pluck('sub_category_name', 'id');

        return array_map(fn (int $id) => [
            'id' => $id,
            'label' => trim((string) ($names[$id] ?? "#{$id}")),
            'kind' => self::SUB_CATEGORIES[$id]['kind'],
        ], array_keys(self::SUB_CATEGORIES));
    }

    /** Every item of the managed sub-categories with the number of documents using it. */
    public static function list(): array
    {
        $usage = self::documentCounts();

        return BudgetItemMaster::whereIn('sub_category_id', array_keys(self::SUB_CATEGORIES))
            ->orderBy('sub_category_id')->orderBy('id')
            ->get()
            ->map(fn (BudgetItemMaster $item) => self::present($item, $usage[$item->id] ?? 0))
            ->all();
    }

    /** Documents (not lines) referencing each item, cancelled ones included: their foreign key still holds. */
    public static function documentCounts(?int $itemId = null): array
    {
        $parts = [];
        $bindings = [];
        foreach (self::DOCUMENT_TABLES as $table) {
            $parts[] = "SELECT item_master_id, document_no FROM {$table} WHERE item_master_id ".($itemId === null ? 'IS NOT NULL' : '= ?');
            if ($itemId !== null) {
                $bindings[] = $itemId;
            }
        }
        $rows = DB::connection('pgsql')->select(
            'SELECT item_master_id, COUNT(DISTINCT document_no) AS documents FROM ('.implode(' UNION ALL ', $parts).') used GROUP BY item_master_id',
            $bindings
        );

        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row->item_master_id] = (int) $row->documents;
        }

        return $counts;
    }

    public static function usageOf(BudgetItemMaster $item): int
    {
        return self::documentCounts($item->id)[$item->id] ?? 0;
    }

    /** @param  array  $input  validated by ItemMasterRequest */
    public static function save(array $input, ?BudgetItemMaster $item = null): BudgetItemMaster
    {
        $subCategoryId = (int) $input['sub_category_id'];
        $kind = self::kindOf($subCategoryId);
        if ($kind === null) {
            throw new RuntimeException('หมวดย่อยไม่ถูกต้อง');
        }

        $values = array_fill_keys(self::AMOUNT_COLUMNS, 0.0);
        foreach (self::FIELDS[$kind] as $field) {
            $values[$field] = round((float) ($input[$field] ?? 0), 2);
        }
        if ($kind === self::KIND_NON_VET) {
            $values['total_salary'] = round($values['salary'] + $values['position_allowance'], 2);
        }
        $values['item_name'] = trim((string) $input['item_name']);
        $values['sub_category_id'] = $subCategoryId;
        $values['category_id'] = self::SUB_CATEGORIES[$subCategoryId]['category_id'];

        return DB::connection('pgsql')->transaction(function () use ($item, $values) {
            $item ??= new BudgetItemMaster;
            $item->fill($values)->save();

            return $item->refresh();
        });
    }

    /** @throws RuntimeException when a document still uses the item */
    public static function delete(BudgetItemMaster $item): void
    {
        DB::connection('pgsql')->transaction(function () use ($item) {
            $used = self::usageOf($item);
            if ($used > 0) {
                throw new RuntimeException("ลบไม่ได้ เพราะมีเอกสารใช้รายการนี้อยู่ {$used} ฉบับ");
            }
            $item->delete();
        });
    }

    public static function present(BudgetItemMaster $item, int $documents): array
    {
        return [
            'id' => (int) $item->id,
            'item_name' => (string) $item->item_name,
            'sub_category_id' => (int) $item->sub_category_id,
            'kind' => self::kindOf((int) $item->sub_category_id),
            'salary' => (float) $item->salary,
            'estimated_shift_allowance' => (float) $item->estimated_shift_allowance,
            'position_allowance' => (float) $item->position_allowance,
            'total_salary' => (float) $item->total_salary,
            'purchase_price' => (float) $item->purchase_price,
            'documents' => $documents,
        ];
    }
}
