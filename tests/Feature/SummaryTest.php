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
        $response->assertSeeInOrder(['DASHBOARD', 'OVERVIEW'], false);
        $response->assertSee(route('budget_dashboard'), false);
        // No menu cards: a prompt points at the 6 menu buttons in the header, DASHBOARD first.
        $this->assertStringNotContainsString('summary-home-card', $response->getContent());
        $response->assertSee('data-summary-empty', false);
        preg_match_all('/<a class="bd-tab[^"]*" href="([^"]+)"/', $response->getContent(), $tabs);
        $expected = [route('budget_dashboard'), route('budget_summary_overview')];
        foreach (\App\Services\BudgetBreakdownService::slugs() as $slug) {
            $expected[] = route('budget_summary_breakdown', $slug);
        }
        $this->assertSame($expected, $tabs[1]);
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

    public function test_sidebar_has_no_separate_dashboard_link_and_summary_covers_the_dashboard(): void
    {
        $sidebar = function (string $url): string {
            $html = $this->actingAs($this->admin())->get($url)->assertOk()->getContent();
            preg_match('/<div class="nav accordion[^"]*" id="accordionSidenav">(.*?)<\/nav>/s', $html, $m);

            return $m[1] ?? '';
        };

        foreach (['/summary', '/dashboard'] as $url) {
            $nav = $sidebar($url);
            $this->assertNotSame('', $nav, "{$url} renders the sidebar");
            $this->assertStringNotContainsString('href="'.route('budget_dashboard').'"', $nav, "{$url}: no Dashboard link in the sidebar");
            $this->assertMatchesRegularExpression('/class="nav-link active" href="'.preg_quote(route('budget_summary'), '/').'"/', $nav, "{$url}: Summary is the active sidebar menu");
        }
    }

    public function test_page_offers_the_budget_years_and_starts_on_the_system_year(): void
    {
        $year = (int) SystemSetting::current()->active_budget_year;

        // An unknown year in the address falls back to the system year.
        $response = $this->actingAs($this->admin())->get('/summary/overview?year=1999');

        $response->assertStatus(200);
        $response->assertSee('id="summary-year"', false);
        $this->assertMatchesRegularExpression('/<option value="'.$year.'"\s+selected/', $response->getContent());
        $response->assertSeeText('ปี '.$year);
        $response->assertSeeText('ปี '.($year + 1));
        // Every year label names its offset from the chosen year, so the page can follow a new choice.
        $response->assertSee('data-year-offset="1">'.($year + 1), false);
        $response->assertSee('data-year-offset="0">'.$year, false);
    }

    public function test_data_requires_a_branch(): void
    {
        $this->actingAs($this->admin())->getJson('/api/summary/data')
            ->assertStatus(400)
            ->assertJson(['status' => 'error']);
    }

    public function test_budget_year_defaults_to_the_system_year(): void
    {
        $year = (int) SystemSetting::current()->active_budget_year;

        $response = $this->actingAs($this->admin())->getJson("/api/summary/data?branch={$this->branch()}");

        $response->assertStatus(200)->assertJson([
            'status' => 'ok',
            'budget_year' => $year,
            'current_label' => $year + 1,
            'previous_label' => $year,
        ]);
        $this->assertContains('FH8', array_column($response->json('rows'), 'code'));
    }

    public function test_chosen_budget_year_is_compared_with_the_year_before_it(): void
    {
        // Budget prepared in 2025 plans for 2026, compared with the 2025 plan (prepared in 2024).
        $response = $this->actingAs($this->admin())->getJson("/api/summary/data?branch={$this->branch()}&year=2025");

        $response->assertStatus(200)->assertJson([
            'status' => 'ok',
            'budget_year' => 2025,
            'current_label' => 2026,
            'previous_label' => 2025,
        ]);
    }

    public function test_an_invalid_budget_year_is_rejected(): void
    {
        foreach (['year=abc', 'year=1999', 'year=2101', 'year=2025.5', 'year[]=2025'] as $year) {
            $this->actingAs($this->admin())->getJson("/api/summary/data?branch={$this->branch()}&{$year}")
                ->assertStatus(400)
                ->assertJson(['status' => 'error']);
        }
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

        $this->actingAs($this->admin())->get("/api/summary/export?branch={$this->branch()}&year=2025")
            ->assertStatus(200)
            ->assertHeader('Content-Disposition', "attachment; filename=\"Summary_{$this->branch()}_2026.xlsx\"");
    }

    public function test_export_follows_the_same_access_rules_as_the_page(): void
    {
        $info = ['branches' => [$this->branch()], 'bank_sub_name' => 'BACK-IT', 'is_manager' => true];

        $this->asManager($info)->get("/api/summary/export?branch={$this->branch(1)}")->assertStatus(403);
    }
}
