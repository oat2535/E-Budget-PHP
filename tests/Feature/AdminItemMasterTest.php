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

    public function test_sub_categories_are_picked_like_add_budget_group_then_sub_category(): void
    {
        $html = $this->actingAs($this->admin())->get('/admin/item-master')->assertOk()->getContent();
        $dom = new \DOMDocument;
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);
        $menu = '//header//nav[@id="im-tabs"]';

        // Row 1: the group buttons in the Add Budget colours, MANPOWER current on load.
        $groups = iterator_to_array($xpath->query($menu.'//*[@data-im-row="groups"]//button[@data-group]'));
        $this->assertSame(['manpower', 'fix-asset'], array_map(fn ($b) => $b->getAttribute('data-group'), $groups));
        $this->assertStringContainsString('ab-tab--manpower', $groups[0]->getAttribute('class'));
        $this->assertStringContainsString('active', $groups[0]->getAttribute('class'));
        $this->assertSame('true', $groups[0]->getAttribute('aria-pressed'));

        // Row 2: one row of sub-category buttons per group; only the current group's row shows.
        $subsOf = fn ($g) => array_map(fn ($b) => (int) $b->getAttribute('data-sub'), iterator_to_array($xpath->query($menu.'//*[@data-im-row="subs"][@data-group="'.$g.'"]//button[contains(@class, "ab-form")]')));
        $this->assertSame([1, 2], $subsOf('manpower'));
        $this->assertSame([4, 5, 6, 7, 8, 9, 10], $subsOf('fix-asset'));
        $this->assertSame(0, $xpath->query($menu.'//*[@data-im-row="subs"][@data-group="manpower"][@hidden]')->length);
        $this->assertSame(1, $xpath->query($menu.'//*[@data-im-row="subs"][@data-group="fix-asset"][@hidden]')->length);
        $current = $xpath->query($menu.'//button[@aria-selected="true"]');
        $this->assertSame(1, $current->length);
        $this->assertSame('1', $current->item(0)->getAttribute('data-sub'));

        // English names and icons, the same as the Add Budget forms (App\Support\AddBudgetMenu).
        $forms = [1 => 'budget_add', 2 => 'budget_add_non_vet', 4 => 'budget_add_medical_equipment', 5 => 'budget_add_computer_equipment',
            6 => 'budget_add_furniture', 7 => 'budget_add_tools_equipment', 8 => 'budget_add_car', 9 => 'budget_add_renovate', 10 => 'budget_add_software'];
        $menuItems = collect(\App\Support\AddBudgetMenu::groups(true))->flatMap(fn ($g) => $g['items'])->keyBy('route');
        foreach ($forms as $id => $route) {
            $button = $xpath->query($menu.'//button[@data-sub="'.$id.'"]')->item(0);
            $this->assertSame($menuItems[$route]['label'], trim($xpath->query('.//*[@class="im-sub-label"]', $button)->item(0)->textContent), "sub {$id}: English name");
            $this->assertSame($menuItems[$route]['icon'], $xpath->query('.//i[@data-feather]', $button)->item(0)?->getAttribute('data-feather'), "sub {$id}: Add Budget icon");
        }

        // The modal's sub-category picker: grouped by MANPOWER / FIX ASSET with the same English names, on Tom Select like other pages.
        $groupsInSelect = iterator_to_array($xpath->query('//select[@id="im-f-sub"]/optgroup'));
        $this->assertSame(['MANPOWER', 'FIX ASSET'], array_map(fn ($g) => $g->getAttribute('label'), $groupsInSelect));
        $this->assertSame(['VET Manpower', 'NON VET Manpower'], array_map(fn ($o) => trim($o->textContent), iterator_to_array($xpath->query('option', $groupsInSelect[0]))));
        $this->assertSame(7, $xpath->query('option', $groupsInSelect[1])->length);
        $this->assertStringContainsString('vendor/tom-select/tom-select.complete.min.js', $html);
        $this->assertStringContainsString('vendor/tom-select/tom-select.bootstrap5.min.css', $html);

        // Uses the shared header-menu styles of Add Budget.
        $this->assertMatchesRegularExpression('#static/budget_app/css/summary_menu\.css\?v=\d{8}_\d{2}#', $html);
        $this->assertMatchesRegularExpression('#static/budget_app/css/add_budget\.css\?v=\d{8}_\d{2}#', $html);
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
