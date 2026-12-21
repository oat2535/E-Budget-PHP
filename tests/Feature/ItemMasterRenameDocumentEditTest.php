<?php

namespace Tests\Feature;

use App\Models\BudgetItemMaster;
use App\Models\PositionAdjustment;
use App\Models\ToolsEquipment;
use App\Models\User;
use App\Models\VetManpower;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Editing an older document after its item master was renamed.
 * Every test runs inside a pgsql transaction that is rolled back, so nothing is left behind.
 */
class ItemMasterRenameDocumentEditTest extends TestCase
{
    private const COST_CENTER = 'PC (Pet Wellness+Pet Shop+GM+Pet Pool)';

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
        $user = new User(['username' => 'item_master_tester']);
        $user->bank_account_note = 'IT-ADMIN';

        return $user;
    }

    private function master(string $name, int $subCategoryId, array $fields = []): BudgetItemMaster
    {
        return BudgetItemMaster::create(array_merge([
            'item_name' => $name,
            'category_id' => $subCategoryId <= 3 ? 1 : 2,
            'sub_category_id' => $subCategoryId,
            'salary' => 0,
            'estimated_shift_allowance' => 0,
            'position_allowance' => 0,
            'total_salary' => 0,
            'purchase_price' => 0,
        ], $fields));
    }

    private function toolsLine(BudgetItemMaster $master, string $docNo): ToolsEquipment
    {
        return ToolsEquipment::create([
            'document_no' => $docNo,
            'item_name' => $master->item_name,
            'purchase_price' => 20000,
            'base_branch_id' => 'R5',
            'cost_center_name' => self::COST_CENTER,
            'budget_year' => 2026,
            'create_eid' => 'item_master_tester',
            'modify_eid' => 'item_master_tester',
            'status' => ToolsEquipment::STATUS_PENDING,
            'item_master_id' => $master->id,
        ]);
    }

    private function toolsPayload(?int $id, string $name, string $month): array
    {
        return [
            'id' => $id,
            'item_name' => $name,
            'purchase_price' => 20000,
            'cost_center_name' => self::COST_CENTER,
            'monthly_data' => [$month => ['headcount' => 1, 'cost' => 20000]],
        ];
    }

    public function test_each_line_keeps_or_resolves_its_own_item_master_after_a_rename(): void
    {
        $alpha = $this->master('TEST-IM-ALPHA', 7, ['purchase_price' => 20000]);
        $beta = $this->master('TEST-IM-BETA', 7, ['purchase_price' => 20000]);
        $gamma = $this->master('TEST-IM-GAMMA', 7, ['purchase_price' => 20000]);
        $docNo = 'TEST-IM-TEQ-001';
        $unchanged = $this->toolsLine($alpha, $docNo);
        $switched = $this->toolsLine($beta, $docNo);

        $alpha->update(['item_name' => 'TEST-IM-ALPHA-RENAMED']);

        $response = $this->actingAs($this->admin())->postJson("/api/document/update/Tools%20%26%20Equipment/{$docNo}", [
            $this->toolsPayload($unchanged->id, 'TEST-IM-ALPHA', 'jan'),
            $this->toolsPayload($switched->id, 'TEST-IM-GAMMA', 'feb'),
            $this->toolsPayload(null, 'TEST-IM-BETA', 'mar'),
        ]);

        $response->assertOk()->assertJson(['status' => 'success']);
        $lines = ToolsEquipment::where('document_no', $docNo)->orderBy('id')->get();
        $this->assertCount(3, $lines);
        $this->assertSame(['TEST-IM-ALPHA', 'TEST-IM-GAMMA', 'TEST-IM-BETA'], $lines->pluck('item_name')->all());
        $this->assertSame([$alpha->id, $gamma->id, $beta->id], $lines->pluck('item_master_id')->map(fn ($v) => (int) $v)->all());
    }

    public function test_a_line_switched_to_an_unknown_name_is_still_rejected(): void
    {
        $alpha = $this->master('TEST-IM-ALPHA', 7, ['purchase_price' => 20000]);
        $docNo = 'TEST-IM-TEQ-002';
        $line = $this->toolsLine($alpha, $docNo);

        $response = $this->actingAs($this->admin())->postJson("/api/document/update/Tools%20%26%20Equipment/{$docNo}", [
            $this->toolsPayload($line->id, 'TEST-IM-NOT-IN-MASTER', 'jan'),
        ]);

        $response->assertOk()->assertJson(['status' => 'error']);
        $this->assertStringContainsString('TEST-IM-NOT-IN-MASTER', $response->json('message'));
    }

    public function test_a_new_line_with_the_old_name_of_a_renamed_item_is_rejected(): void
    {
        $alpha = $this->master('TEST-IM-ALPHA', 7, ['purchase_price' => 20000]);
        $docNo = 'TEST-IM-TEQ-003';
        $line = $this->toolsLine($alpha, $docNo);

        $alpha->update(['item_name' => 'TEST-IM-ALPHA-RENAMED']);

        $response = $this->actingAs($this->admin())->postJson("/api/document/update/Tools%20%26%20Equipment/{$docNo}", [
            $this->toolsPayload($line->id, 'TEST-IM-ALPHA', 'jan'),
            $this->toolsPayload(null, 'TEST-IM-ALPHA', 'feb'),
        ]);

        $response->assertOk()->assertJson(['status' => 'error']);
        $this->assertSame(1, ToolsEquipment::where('document_no', $docNo)->count());
    }

    public function test_vet_document_saves_after_its_position_was_renamed(): void
    {
        $vet = $this->master('TEST-IM-VET', 1, ['salary' => 200]);
        $docNo = 'TEST-IM-VET-001';
        $line = VetManpower::create([
            'document_no' => $docNo,
            'position_name' => 'TEST-IM-VET',
            'salary' => 200,
            'base_branch_id' => 'R2',
            'cost_center_name' => 'PH (Pet Hospital+Pet Taxi)',
            'create_eid' => 'item_master_tester',
            'modify_eid' => 'item_master_tester',
            'status' => VetManpower::STATUS_PENDING,
            'budget_year' => 2026,
            'item_master_id' => $vet->id,
        ]);

        $vet->update(['item_name' => 'TEST-IM-VET-RENAMED']);

        $response = $this->actingAs($this->admin())->postJson("/api/document/update/VET/{$docNo}", [[
            'id' => $line->id,
            'position_name' => 'TEST-IM-VET',
            'salary' => 200,
            'cost_center_name' => 'PH (Pet Hospital+Pet Taxi)',
            'monthly_data' => ['jan' => ['headcount' => 1, 'cost' => 20000]],
        ]]);

        $response->assertOk()->assertJson(['status' => 'success']);
        $saved = VetManpower::where('document_no', $docNo)->first();
        $this->assertSame('TEST-IM-VET', $saved->position_name);
        $this->assertSame($vet->id, (int) $saved->item_master_id);
    }

    public function test_position_adjustment_saves_after_both_positions_were_renamed(): void
    {
        $old = $this->master('TEST-IM-NV-OLD', 2, ['salary' => 15000, 'position_allowance' => 1000, 'total_salary' => 16000]);
        $new = $this->master('TEST-IM-NV-NEW', 2, ['salary' => 18000, 'position_allowance' => 2000, 'total_salary' => 20000]);
        $docNo = 'TEST-IM-PA-001';
        $line = PositionAdjustment::create([
            'document_no' => $docNo,
            'adjustment_type' => 'NON VET',
            'old_position_name' => 'TEST-IM-NV-OLD',
            'new_position_name' => 'TEST-IM-NV-NEW',
            'old_salary' => 15000,
            'old_allowance' => 1000,
            'new_salary' => 18000,
            'new_allowance' => 2000,
            'base_branch_id' => 'R2',
            'cost_center_name' => 'PH (Pet Hospital+Pet Taxi)',
            'create_eid' => 'item_master_tester',
            'modify_eid' => 'item_master_tester',
            'status' => PositionAdjustment::STATUS_PENDING,
            'budget_year' => 2026,
            'item_master_id' => $new->id,
        ]);

        $old->update(['item_name' => 'TEST-IM-NV-OLD-RENAMED']);
        $new->update(['item_name' => 'TEST-IM-NV-NEW-RENAMED']);

        $response = $this->actingAs($this->admin())->postJson("/api/document/update/Position%20Adjustment/{$docNo}", [[
            'id' => $line->id,
            'adjustment_type' => 'NON VET',
            'old_position_name' => 'TEST-IM-NV-OLD',
            'new_position_name' => 'TEST-IM-NV-NEW',
            'old_salary' => 15000,
            'old_allowance' => 1000,
            'new_salary' => 18000,
            'new_allowance' => 2000,
            'cost_center_name' => 'PH (Pet Hospital+Pet Taxi)',
            'monthly_data' => ['jan' => ['headcount' => 1, 'cost' => 5000]],
        ]]);

        $response->assertOk()->assertJson(['status' => 'success']);
        $saved = PositionAdjustment::where('document_no', $docNo)->first();
        $this->assertSame('TEST-IM-NV-NEW', $saved->new_position_name);
        $this->assertSame($new->id, (int) $saved->item_master_id);
    }
}
