<?php

namespace App\Http\Requests;

use App\Models\BudgetItemMaster;
use App\Services\ItemMasterService;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/** Create or update one item master; access is checked by the admin middleware. */
class ItemMasterRequest extends FormRequest
{
    /** numeric(12,2) */
    private const MAX_AMOUNT = 9999999999.99;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $kind = ItemMasterService::kindOf((int) $this->input('sub_category_id'));
        $item = $this->route('item');

        $rules = [
            'sub_category_id' => ['required', 'integer', 'in:'.implode(',', array_keys(ItemMasterService::SUB_CATEGORIES)), $this->subCategoryLockedWhenUsed($item)],
            'item_name' => ['required', 'string', 'max:255', $this->uniqueInSubCategory($item)],
        ];

        // The GL is set by ItemMasterService from the sub-category and price, so no GL is taken from the form.
        foreach ($kind ? ItemMasterService::FIELDS[$kind] : [] as $field) {
            $rules[$field] = ['required', 'numeric', 'min:0', 'max:'.self::MAX_AMOUNT, 'decimal:0,2'];
        }

        return $rules;
    }

    public function attributes(): array
    {
        return [
            'sub_category_id' => 'หมวดย่อย',
            'item_name' => 'ชื่อรายการ',
            'salary' => 'ค่าแรง/เงินเดือน',
            'estimated_shift_allowance' => 'ค่าเวรโดยประมาณ',
            'position_allowance' => 'ค่าตำแหน่ง',
            'purchase_price' => 'ราคาซื้อ',
        ];
    }

    public function messages(): array
    {
        return [
            'required' => 'กรุณากรอก :attribute',
            'numeric' => ':attribute ต้องเป็นตัวเลข',
            'min' => ':attribute ต้องไม่ติดลบ',
            'max' => ':attribute เกินค่าที่รับได้',
            'decimal' => ':attribute มีทศนิยมได้ไม่เกิน 2 ตำแหน่ง',
            'in' => ':attribute ไม่ถูกต้อง',
            'integer' => ':attribute ไม่ถูกต้อง',
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('item_name'))) {
            $this->merge(['item_name' => trim($this->input('item_name'))]);
        }
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'status' => 'error',
            'message' => $validator->errors()->first(),
            'errors' => $validator->errors(),
        ], 422));
    }

    /** Documents find their item by name within its sub-category, so a name may appear once per sub-category. */
    private function uniqueInSubCategory(?BudgetItemMaster $item): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($item) {
            $taken = BudgetItemMaster::where('sub_category_id', (int) $this->input('sub_category_id'))
                ->whereRaw('LOWER(TRIM(item_name)) = ?', [mb_strtolower(trim((string) $value))])
                ->when($item, fn ($q) => $q->where('id', '!=', $item->id))
                ->exists();
            if ($taken) {
                $fail('มีชื่อรายการนี้ในหมวดย่อยเดียวกันแล้ว');
            }
        };
    }

    /** A used item stays in its sub-category: documents look it up there. */
    private function subCategoryLockedWhenUsed(?BudgetItemMaster $item): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($item) {
            if ($item && (int) $value !== (int) $item->sub_category_id && ItemMasterService::usageOf($item) > 0) {
                $fail('เปลี่ยนหมวดย่อยไม่ได้ เพราะมีเอกสารใช้รายการนี้อยู่');
            }
        };
    }
}
