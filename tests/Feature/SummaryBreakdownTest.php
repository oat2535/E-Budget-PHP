<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use App\Models\User;
use App\Services\BudgetBreakdownService;
use App\Services\DashboardService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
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
            $response->assertSee(route('budget_dashboard'), false);
            $response->assertSeeInOrder(['DASHBOARD', 'OVERVIEW'], false);
            $response->assertSee('aria-current="page"', false);
        }
    }

    public function test_every_summary_page_can_go_fullscreen_with_the_branch_cost_center_and_year_filters(): void
    {
        $admin = $this->admin();
        $pages = array_merge(['/summary/overview'], array_map(fn ($slug) => "/summary/{$slug}", BudgetBreakdownService::slugs()));

        foreach ($pages as $page) {
            $html = $this->actingAs($admin)->get($page)->assertOk()->getContent();
            $dom = new \DOMDocument;
            $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($dom);
            $count = fn (string $query) => $xpath->query($query)->length;

            // The report (cards / KPIs and every table) is the panel that goes fullscreen.
            $this->assertSame(1, $count('//*[@id="summary-report"][@data-eb-fullscreen]'), "{$page}: fullscreen panel");
            $this->assertSame(1, $count('//*[@id="summary-report"]//*[@id="summary-body" or @id="bd-sections"]'), "{$page}: report content inside the panel");

            // Enter from the filter card (next to the branch select, outside the panel), leave from the bar
            // that only shows while fullscreen. The page header no longer carries a fullscreen button.
            $enter = '//*[contains(concat(" ", normalize-space(@class), " "), " summary-filters ")]//button[@data-eb-fullscreen-toggle="summary-report"]';
            $this->assertSame(1, $count($enter), "{$page}: one enter button in the filter card");
            $this->assertSame(1, $count($enter.'[contains(concat(" ", normalize-space(@class), " "), " btn-primary ")]'), "{$page}: enter button is btn-primary, like the exit button");
            $this->assertSame(0, $count('//*[@data-eb-fullscreen-fields]//button[@data-eb-fullscreen-toggle="summary-report"]'), "{$page}: enter button stays put when the filters move into the panel");
            $this->assertSame(0, $count('//header//button[@data-eb-fullscreen-toggle="summary-report"]'), "{$page}: no enter button in the header");
            $this->assertSame(1, $count('//*[@id="summary-report"]//button[@data-eb-fullscreen-toggle="summary-report"]'), "{$page}: exit button in the panel");

            // Branch, cost center and budget year live in one block that is moved into the panel's slot while fullscreen.
            $this->assertSame(1, $count('//*[@id="summary-report"]//*[@data-eb-fullscreen-slot]'), "{$page}: filter slot in the panel");
            $this->assertSame(1, $count('//*[@data-eb-fullscreen-fields][.//*[@id="summary-branch"]][.//*[@id="summary-cost-center"]][.//select[@id="summary-year"]]'), "{$page}: movable filter block with branch, cost center and budget year");
            $this->assertSame(0, $count('//*[@id="summary-report"]//*[@data-eb-fullscreen-fields]'), "{$page}: filters start outside the panel");
        }
    }

    public function test_fullscreen_bar_has_a_button_to_every_summary_page_that_stays_fullscreen(): void
    {
        $admin = $this->admin();
        $pages = ['overview' => route('budget_summary_overview')];
        foreach (BudgetBreakdownService::slugs() as $slug) {
            $pages[$slug] = route('budget_summary_breakdown', $slug);
        }

        foreach ($pages as $active => $url) {
            $html = $this->actingAs($admin)->get($url)->assertOk()->getContent();
            $dom = new \DOMDocument;
            $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($dom);
            $menu = '//*[@id="summary-report"]//*[contains(concat(" ", normalize-space(@class), " "), " summary-fs-bar ")]//nav';

            // One menu in the fullscreen bar, with a link to each of the 5 pages, in menu order.
            $this->assertSame(1, $xpath->query($menu)->length, "{$active}: menu in the fullscreen bar");
            $hrefs = array_map(fn ($a) => $a->getAttribute('href'), iterator_to_array($xpath->query($menu.'//a')));
            $this->assertSame(array_merge([route('budget_dashboard')], array_values($pages)), $hrefs, "{$active}: DASHBOARD then a button to every Summary page");

            // Each Summary link keeps the filters and asks the next page to open fullscreen too.
            $this->assertSame(5, $xpath->query($menu.'//a[@data-keep-filters][@data-eb-fullscreen-keep="summary-report"]')->length, "{$active}: links keep filters and fullscreen");
            // DASHBOARD keeps the filters but not fullscreen: the Dashboard has its own fullscreen table.
            $dashboardLink = $xpath->query($menu.'//a[@href="'.route('budget_dashboard').'"]')->item(0);
            $this->assertTrue($dashboardLink->hasAttribute('data-keep-filters'), "{$active}: DASHBOARD keeps the filters");
            $this->assertFalse($dashboardLink->hasAttribute('data-eb-fullscreen-keep'), "{$active}: DASHBOARD does not keep fullscreen");

            // The current page is marked for screen readers and styling.
            $current = $xpath->query($menu.'//a[@aria-current="page"]');
            $this->assertSame(1, $current->length, "{$active}: one current page");
            $this->assertSame($url, $current->item(0)->getAttribute('href'), "{$active}: the current page is marked");
        }
    }

    public function test_page_opens_on_a_listed_budget_year_from_the_address(): void
    {
        // Pretend the budget tables also hold an earlier year, so it is offered in the dropdown.
        $year = (int) SystemSetting::current()->active_budget_year;
        Cache::put('ebudget_dashboard_data_years', [$year - 1], 600);

        $admin = $this->admin();
        $html = $this->actingAs($admin)->get('/summary/vet?year='.($year - 1))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<option value="'.($year - 1).'"\s+selected/', $html);
        $this->assertStringContainsString('data-year-offset="1">'.$year.'<', $html);

        $html = $this->actingAs($admin)->get('/summary/overview?year='.($year - 1))->assertOk()->getContent();
        $this->assertStringContainsString('data-year-offset="1">'.$year.'<', $html);
        $this->assertStringContainsString('data-year-offset="0">'.($year - 1).'<', $html);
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

    public function test_data_returns_the_sections_of_the_report_for_the_chosen_year(): void
    {
        $response = $this->actingAs($this->admin())->getJson("/api/summary/vet/data?branch={$this->branch()}&year=2025");

        $response->assertStatus(200)->assertJson(['status' => 'ok', 'budget_year' => 2025, 'year_label' => 2026]);

        foreach (['abc', '1999'] as $invalid) {
            $this->actingAs($this->admin())->getJson("/api/summary/vet/data?branch={$this->branch()}&year={$invalid}")
                ->assertStatus(400)
                ->assertJson(['status' => 'error']);
        }
    }

    public function test_data_returns_the_sections_of_the_report_for_the_system_year(): void
    {
        $year = (int) SystemSetting::current()->active_budget_year;

        $response = $this->actingAs($this->admin())->getJson("/api/summary/non-vet/data?branch={$this->branch()}");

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

        $this->actingAs($this->admin())->get("/api/summary/fix-asset/export?branch={$this->branch()}&year=2025")
            ->assertStatus(200)
            ->assertHeader('Content-Disposition', "attachment; filename=\"Summary_FIX-ASSET_{$this->branch()}_2026.xlsx\"");
    }
}
