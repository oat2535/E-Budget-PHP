<?php

namespace Tests\Feature;

use App\Models\BudgetItemMaster;
use App\Models\ToolsEquipment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Every test runs inside a pgsql transaction that is rolled back, so the real master data is untouched. */
class AdminItemMasterTest extends TestCase
{
    private const API = '/api/admin/item-master';

    protected function setUp(): void
    {
        parent::setUp();
        DB::connection('pgsql')->beginTransaction();
    }

    protected function tearDown(): void
    {
        DB::connection('pgsql')->rollBack();
        parent::tearDown();
    }

    private function admin(): User
    {
        $user = new User(['username' => 'item_master_admin']);
        $user->bank_account_note = 'IT-ADMIN';

        return $user;
    }

    private function staff(): User
    {
        return new User(['username' => 'item_master_staff']);
    }

    private function create(array $input): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->admin())->postJson(self::API, $input);
    }

    public function test_only_admins_reach_the_page_and_api(): void
    {
        $this->actingAs($this->staff())->get('/admin/item-master')->assertRedirect(route('budget_list'));
        $this->actingAs($this->staff())->getJson(self::API)->assertForbidden();
        $this->actingAs($this->staff())->postJson(self::API, ['sub_category_id' => 7, 'item_name' => 'X', 'purchase_price' => 1])->assertForbidden();

        // The sidebar link: rendered for admins only.
        Route::middleware(['web', 'auth'])->get('/_item_master_probe', fn () => view('layouts.app'));
        $this->actingAs($this->staff())->get('/_item_master_probe')->assertOk()->assertDontSee(route('admin_item_master'));

        $this->actingAs($this->admin())->get('/admin/item-master')->assertOk()
            ->assertSee('Item Master')
            ->assertSee('href="'.route('admin_item_master').'"', false);
        $list = $this->actingAs($this->admin())->getJson(self::API)->assertOk()->json('data');
        $this->assertNotEmpty($list);
        $this->assertArrayHasKey('documents', $list[0]);
    }

    public function test_non_vet_total_is_computed_and_unused_columns_are_zero(): void
    {
        $response = $this->create([
            'sub_category_id' => 2, 'item_name' => '  TEST-IM-NONVET  ',
            'salary' => 15000.5, 'position_allowance' => 2000, 'purchase_price' => 99999,
        ])->assertCreated()->assertJson(['status' => 'success']);

        $item = BudgetItemMaster::findOrFail($response->json('data.id'));
        $this->assertSame('TEST-IM-NONVET', $item->item_name);
        $this->assertSame(1, (int) $item->category_id);
        $this->assertEquals(17000.5, (float) $item->total_salary);
        $this->assertEquals(0, (float) $item->purchase_price);
        $this->assertEquals(0, (float) $item->estimated_shift_allowance);
    }

    public function test_asset_keeps_its_price_only(): void
    {
        $response = $this->create([
            'sub_category_id' => 7, 'item_name' => 'TEST-IM-TOOL', 'purchase_price' => 25000, 'salary' => 500,
        ])->assertCreated();

        $item = BudgetItemMaster::findOrFail($response->json('data.id'));
        $this->assertSame(2, (int) $item->category_id);
        $this->assertEquals(25000, (float) $item->purchase_price);
        $this->assertEquals(0, (float) $item->salary);
    }

    /** Add Budget sets every document line's GL itself, so the item master neither takes nor shows one. */
    public function test_item_master_does_not_set_a_gl(): void
    {
        $data = $this->create([
            'sub_category_id' => 8, 'item_name' => 'TEST-IM-CAR', 'purchase_price' => 900000, 'general_ledger_code' => '61300013',
        ])->assertCreated()->json('data');
        $this->assertNull(BudgetItemMaster::findOrFail($data['id'])->general_ledger_code);
        $this->assertArrayNotHasKey('general_ledger_code', $data);

        $old = BudgetItemMaster::create([
            'item_name' => 'TEST-IM-OLD-COM', 'category_id' => 2, 'sub_category_id' => 5, 'purchase_price' => 18500,
            'salary' => 0, 'estimated_shift_allowance' => 0, 'position_allowance' => 0, 'total_salary' => 0,
            'general_ledger_code' => '60300002',
        ]);
        $this->actingAs($this->admin())->putJson(self::API."/{$old->id}", [
            'sub_category_id' => 5, 'item_name' => 'TEST-IM-OLD-COM-2', 'purchase_price' => 19000, 'general_ledger_code' => '99999999',
        ])->assertOk();
        $this->assertSame('60300002', $old->refresh()->general_ledger_code);
        $this->assertEquals(19000, (float) $old->purchase_price);
    }

    public function test_invalid_input_is_rejected_with_field_errors(): void
    {
        $this->create(['sub_category_id' => 3, 'item_name' => 'TEST-IM-X'])
            ->assertStatus(422)->assertJsonValidationErrors('sub_category_id');
        $this->create(['sub_category_id' => 1, 'item_name' => 'TEST-IM-X', 'salary' => -1, 'estimated_shift_allowance' => 0])
            ->assertStatus(422)->assertJsonValidationErrors('salary');
        $this->create(['sub_category_id' => 1, 'item_name' => 'TEST-IM-X', 'salary' => 1.234, 'estimated_shift_allowance' => 0])
            ->assertStatus(422)->assertJsonValidationErrors('salary');
    }

    public function test_names_are_unique_within_a_sub_category_only(): void
    {
        $this->create(['sub_category_id' => 7, 'item_name' => 'TEST-IM-SAME', 'purchase_price' => 1])->assertCreated();

        $this->create(['sub_category_id' => 7, 'item_name' => 'test-im-same ', 'purchase_price' => 1])
            ->assertStatus(422)->assertJsonValidationErrors('item_name');
        $this->create(['sub_category_id' => 6, 'item_name' => 'TEST-IM-SAME', 'purchase_price' => 1])->assertCreated();
    }

    public function test_update_renames_an_item_but_keeps_a_used_item_in_its_sub_category(): void
    {
        $id = $this->create(['sub_category_id' => 7, 'item_name' => 'TEST-IM-USED', 'purchase_price' => 20000])->json('data.id');
        $this->useInDocument($id, 'TEST-IM-USED');

        $this->actingAs($this->admin())->putJson(self::API."/{$id}", [
            'sub_category_id' => 7, 'item_name' => 'TEST-IM-USED-RENAMED', 'purchase_price' => 21000,
        ])->assertOk()->assertJson(['data' => ['item_name' => 'TEST-IM-USED-RENAMED', 'documents' => 1]]);

        $this->actingAs($this->admin())->putJson(self::API."/{$id}", [
            'sub_category_id' => 6, 'item_name' => 'TEST-IM-USED-RENAMED', 'purchase_price' => 21000,
        ])->assertStatus(422)->assertJsonValidationErrors('sub_category_id');
    }

    public function test_only_unused_items_can_be_deleted(): void
    {
        $unused = $this->create(['sub_category_id' => 7, 'item_name' => 'TEST-IM-FREE', 'purchase_price' => 1])->json('data.id');
        $used = $this->create(['sub_category_id' => 7, 'item_name' => 'TEST-IM-TAKEN', 'purchase_price' => 20000])->json('data.id');
        $this->useInDocument($used, 'TEST-IM-TAKEN');

        $this->actingAs($this->admin())->deleteJson(self::API."/{$unused}")->assertOk();
        $this->assertNull(BudgetItemMaster::find($unused));

        $this->actingAs($this->admin())->deleteJson(self::API."/{$used}")->assertStatus(409)->assertJson(['status' => 'error']);
        $this->assertNotNull(BudgetItemMaster::find($used));
    }

    private function useInDocument(int $itemId, string $name): void
    {
        ToolsEquipment::create([
            'document_no' => 'TEST-IM-ADMIN-DOC',
            'item_name' => $name,
            'purchase_price' => 20000,
            'base_branch_id' => 'R5',
            'cost_center_name' => 'PC (Pet Wellness+Pet Shop+GM+Pet Pool)',
            'budget_year' => 2026,
            'create_eid' => 'item_master_admin',
            'modify_eid' => 'item_master_admin',
            'status' => ToolsEquipment::STATUS_PENDING,
            'item_master_id' => $itemId,
        ]);
    }
}
