<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use App\Models\User;
use App\Services\BudgetBreakdownService;
use App\Services\DashboardService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class SummaryBreakdownTest extends TestCase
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

    private function managerInfo(): array
    {
        return ['branches' => [$this->branch()], 'bank_sub_name' => 'BACK-IT', 'is_manager' => true];
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/summary/vet')->assertRedirect('/login');
    }

    public function test_every_report_page_renders_with_buttons_to_every_summary_menu(): void
    {
        $admin = $this->admin();
        foreach (BudgetBreakdownService::REPORTS as $slug => $report) {
            $response = $this->actingAs($admin)->get("/summary/{$slug}");

            $response->assertStatus(200);
            $response->assertSee($report['title'], false);
            $response->assertSee(route('api_summary_breakdown_data', $slug), false);
            foreach (BudgetBreakdownService::slugs() as $other) {
                $response->assertSee(route('budget_summary_breakdown', $other), false);
            }
            $response->assertSee(route('budget_summary_overview'), false);
            $response->assertSee('aria-current="page"', false);
        }
    }

    public function test_only_known_reports_match_a_route(): void
    {
        $routes = Route::getRoutes();

        foreach (BudgetBreakdownService::slugs() as $slug) {
            $this->assertSame('budget_summary_breakdown', $routes->match(Request::create("/summary/{$slug}"))->getName());
        }
        foreach (['/summary/payroll', '/api/summary/payroll/data', '/api/summary/payroll/export'] as $uri) {
            try {
                $routes->match(Request::create($uri));
                $this->fail("{$uri} should not match a route");
            } catch (NotFoundHttpException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_data_requires_a_branch(): void
    {
        $this->actingAs($this->admin())->getJson('/api/summary/vet/data')
            ->assertStatus(400)
            ->assertJson(['status' => 'error']);
    }

    public function test_data_returns_the_sections_of_the_report_for_the_system_year(): void
    {
        $year = (int) SystemSetting::current()->active_budget_year;

        $response = $this->actingAs($this->admin())->getJson("/api/summary/non-vet/data?branch={$this->branch()}&year=1999");

        $response->assertStatus(200)->assertJson([
            'status' => 'ok',
            'report' => 'non-vet',
            'budget_year' => $year,
            'year_label' => $year + 1,
        ]);
        $this->assertSame(
            ['non_vet_count', 'non_vet_cost', 'adjustment_count', 'adjustment_cost'],
            array_column($response->json('sections'), 'key')
        );
        $this->assertCount(4, $response->json('kpis'));
    }

    public function test_user_without_dashboard_access_is_refused(): void
    {
        $info = ['branches' => [$this->branch()], 'bank_account_note' => '', 'bank_sub_name' => $this->branch()];

        $this->asManager($info)->get('/summary/expense')->assertStatus(403);
        $this->asManager($info)->getJson("/api/summary/expense/data?branch={$this->branch()}")->assertStatus(403);
    }

    public function test_manager_cannot_read_another_branch_or_cost_center(): void
    {
        $this->asManager($this->managerInfo())
            ->getJson("/api/summary/fix-asset/data?branch={$this->branch(1)}")
            ->assertStatus(403);
        $this->asManager($this->managerInfo())
            ->getJson("/api/summary/fix-asset/data?branch={$this->branch()}&cost_center=".urlencode('แผนกบัญชี'))
            ->assertStatus(403);
        $this->asManager($this->managerInfo())
            ->get("/api/summary/fix-asset/export?branch={$this->branch(1)}")
            ->assertStatus(403);
    }

    public function test_export_returns_an_xlsx_named_after_the_report_branch_and_year(): void
    {
        $label = (int) SystemSetting::current()->active_budget_year + 1;

        $response = $this->actingAs($this->admin())->get("/api/summary/fix-asset/export?branch={$this->branch()}");

        $response->assertStatus(200)->assertHeader(
            'Content-Disposition',
            "attachment; filename=\"Summary_FIX-ASSET_{$this->branch()}_{$label}.xlsx\""
        );
        $this->assertStringStartsWith("PK\x03\x04", $response->getContent());
    }
}
