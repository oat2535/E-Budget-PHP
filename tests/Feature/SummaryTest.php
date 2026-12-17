<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use App\Models\User;
use App\Services\DashboardService;
use Tests\TestCase;

class SummaryTest extends TestCase
{
    private function admin(): User
    {
        $user = new User(['username' => 'admin']);
        $user->is_superuser = true;
        return $user;
    }

    private function branch(int $index = 0): string
    {
        return DashboardService::getTlphBranches()[$index]['code'];
    }

    private function asManager(array $info): self
    {
        $user = new User(['username' => 'dept_user']);
        $user->is_superuser = false;

        return $this->actingAs($user)->withSession(['branch_info' => $info]);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/summary')->assertRedirect('/login');
    }

    public function test_landing_page_offers_the_summary_menus_without_loading_any_data(): void
    {
        $response = $this->actingAs($this->admin())->get('/summary');

        $response->assertStatus(200);
        $response->assertSee('OVERVIEW', false);
        $response->assertDontSee('ภาพรวม', false);
        $response->assertSee(route('budget_summary_overview'), false);
        foreach (\App\Services\BudgetBreakdownService::slugs() as $slug) {
            $response->assertSee(route('budget_summary_breakdown', $slug), false);
        }
        // Nothing on the landing page fetches figures
        $response->assertDontSee('/api/summary', false);
        $response->assertDontSee('summary-branch', false);
        // The menus live on the page, not as a sidebar submenu
        $response->assertDontSee('collapseSummary', false);
    }

    public function test_page_renders_with_both_year_labels_and_no_year_filter(): void
    {
        $year = (int) SystemSetting::current()->active_budget_year;

        $response = $this->actingAs($this->admin())->get('/summary/overview');

        $response->assertStatus(200);
        $response->assertSee('ปี '.$year, false);
        $response->assertSee('ปี '.($year + 1), false);
        $response->assertDontSee('summary-year-select', false);
    }

    public function test_data_requires_a_branch(): void
    {
        $this->actingAs($this->admin())->getJson('/api/summary/data')
            ->assertStatus(400)
            ->assertJson(['status' => 'error']);
    }

    public function test_budget_year_comes_from_the_system_and_not_the_request(): void
    {
        $year = (int) SystemSetting::current()->active_budget_year;

        $response = $this->actingAs($this->admin())->getJson("/api/summary/data?branch={$this->branch()}&year=1999");

        $response->assertStatus(200)->assertJson([
            'status' => 'ok',
            'budget_year' => $year,
            'current_label' => $year + 1,
            'previous_label' => $year,
        ]);
        $this->assertContains('FH8', array_column($response->json('rows'), 'code'));
    }

    public function test_user_without_dashboard_access_is_refused(): void
    {
        $info = ['branches' => [$this->branch()], 'bank_account_note' => '', 'bank_sub_name' => $this->branch()];

        $this->asManager($info)->get('/summary')->assertStatus(403);
        $this->asManager($info)->get('/summary/overview')->assertStatus(403);
        $this->asManager($info)->getJson("/api/summary/data?branch={$this->branch()}")->assertStatus(403);
    }

    public function test_manager_cannot_read_another_branch(): void
    {
        $info = ['branches' => [$this->branch()], 'bank_sub_name' => 'BACK-IT', 'is_manager' => true];

        $this->asManager($info)->getJson("/api/summary/data?branch={$this->branch(1)}")->assertStatus(403);
    }

    public function test_manager_cannot_read_another_cost_center(): void
    {
        $info = ['branches' => [$this->branch()], 'bank_sub_name' => 'BACK-IT', 'is_manager' => true];

        $this->asManager($info)
            ->getJson("/api/summary/data?branch={$this->branch()}&cost_center=".urlencode('แผนกบัญชี'))
            ->assertStatus(403);
    }

    public function test_export_returns_an_xlsx_named_after_the_branch_and_year(): void
    {
        $label = (int) SystemSetting::current()->active_budget_year + 1;

        $response = $this->actingAs($this->admin())->get("/api/summary/export?branch={$this->branch()}");

        $response->assertStatus(200)->assertHeader(
            'Content-Disposition',
            "attachment; filename=\"Summary_{$this->branch()}_{$label}.xlsx\""
        );
        $this->assertStringStartsWith("PK\x03\x04", $response->getContent());
    }

    public function test_export_follows_the_same_access_rules_as_the_page(): void
    {
        $info = ['branches' => [$this->branch()], 'bank_sub_name' => 'BACK-IT', 'is_manager' => true];

        $this->asManager($info)->get("/api/summary/export?branch={$this->branch(1)}")->assertStatus(403);
    }
}
