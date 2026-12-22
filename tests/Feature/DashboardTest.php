<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
    }
    protected function getAdminUser(): User
    {
        $user = new User(['username' => 'admin']);
        $user->is_superuser = true;
        return $user;
    }

    protected function getTestBranchCode(): string
    {
        $branches = \App\Services\DashboardService::getTlphBranches();
        return ! empty($branches) ? $branches[0]['code'] : 'HO';
    }

    public function test_dashboard_unauthenticated_redirects_to_login(): void
    {
        $response = $this->get('/dashboard');
        $response->assertRedirect('/login');
    }

    public function test_dashboard_view_renders_for_admin(): void
    {
        $response = $this->actingAs($this->getAdminUser())->get('/dashboard');
        $response->assertStatus(200);
        $response->assertSee('E-Budget Branch Dashboard');
    }

    public function test_dashboard_shows_the_summary_menu_with_dashboard_as_the_current_page(): void
    {
        $response = $this->actingAs($this->getAdminUser())->get('/dashboard')->assertOk();

        $response->assertSee('aria-label="เมนู Summary"', false);
        $this->assertMatchesRegularExpression('/href="'.preg_quote(route('budget_dashboard'), '/').'"[^>]*aria-current="page"\s*>DASHBOARD</', $response->getContent());
        $response->assertSee(route('budget_summary_overview'), false);
        foreach (\App\Services\BudgetBreakdownService::slugs() as $slug) {
            $response->assertSee(route('budget_summary_breakdown', $slug), false);
        }
        $response->assertSee('static/budget_app/js/summary_menu.js', false);
    }

    public function test_fullscreen_table_header_can_host_the_branch_cost_center_and_year_filters(): void
    {
        $html = $this->actingAs($this->getAdminUser())->get('/dashboard')->assertOk()->getContent();

        // fullscreen_panel.js moves #dashboard-filter-fields into the header slot while fullscreen,
        // so all three filters must live inside that block, wired to the table card by data attributes.
        $this->assertStringContainsString('id="dashboard-matrix-card" data-eb-fullscreen', $html);
        $this->assertStringContainsString('data-eb-fullscreen-toggle="dashboard-matrix-card"', $html);
        $this->assertStringContainsString('data-eb-fullscreen-fields="dashboard-matrix-card"', $html);
        $this->assertMatchesRegularExpression('/id="dashboard-fs-filter-slot"[^>]*data-eb-fullscreen-slot/', $html);
        $fields = strpos($html, 'id="dashboard-filter-fields"');
        $metaStrip = strpos($html, 'id="dashboard-meta-strip"');
        $this->assertNotFalse($fields);
        foreach (['dashboard-cost-center-select', 'dashboard-year-select'] as $id) {
            $pos = strpos($html, 'id="'.$id.'"');
            $this->assertTrue($pos > $fields && $pos < $metaStrip, "#{$id} must be inside #dashboard-filter-fields");
        }

        // The slot sits in the card header between the title and the row filter / search / fullscreen controls.
        $slot = strpos($html, 'id="dashboard-fs-filter-slot"');
        $this->assertTrue($slot > strpos($html, 'id="dashboard-row-count"'), 'The fullscreen filter slot follows the table title');
        $this->assertTrue($slot < strpos($html, 'id="dashboard-row-filter"'), 'The fullscreen filter slot precedes the header controls');
    }

    public function test_fullscreen_table_header_has_the_summary_menu_that_stays_fullscreen(): void
    {
        $html = $this->actingAs($this->getAdminUser())->get('/dashboard')->assertOk()->getContent();
        $dom = new \DOMDocument;
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);
        $menu = '//*[@id="dashboard-matrix-card"]//*[contains(concat(" ", normalize-space(@class), " "), " dashboard-fs-menu ")]//nav';

        $this->assertSame(1, $xpath->query($menu)->length, 'One Summary menu inside the fullscreen table');
        $hrefs = array_map(fn ($a) => $a->getAttribute('href'), iterator_to_array($xpath->query($menu.'//a')));
        $expected = [route('budget_dashboard'), route('budget_summary_overview')];
        foreach (\App\Services\BudgetBreakdownService::slugs() as $slug) {
            $expected[] = route('budget_summary_breakdown', $slug);
        }
        $this->assertSame($expected, $hrefs);

        $this->assertSame(6, $xpath->query($menu.'//a[@data-keep-filters][@data-eb-fullscreen-keep="dashboard-matrix-card"]')->length, 'Every link keeps the filters and fullscreen');
        $this->assertSame(5, $xpath->query($menu.'//a[@data-eb-fullscreen-target="summary-report"]')->length, 'Summary links open the report fullscreen');
        $current = $xpath->query($menu.'//a[@aria-current="page"]');
        $this->assertSame(1, $current->length);
        $this->assertSame(route('budget_dashboard'), $current->item(0)->getAttribute('href'));
    }

    public function test_dashboard_data_api_missing_branch_returns_400(): void
    {
        $response = $this->actingAs($this->getAdminUser())->getJson('/api/dashboard/data');
        $response->assertStatus(400);
        $response->assertJson(['status' => 'error']);
    }

    public function test_dashboard_data_api_invalid_year_returns_400(): void
    {
        $branch = $this->getTestBranchCode();
        $response = $this->actingAs($this->getAdminUser())->getJson("/api/dashboard/data?branch={$branch}&year=invalid");
        $response->assertStatus(400);
        $response->assertJson(['status' => 'error', 'message' => 'ปีงบประมาณไม่ถูกต้อง']);
    }

    public function test_dashboard_data_api_valid_single_branch(): void
    {
        $branch = $this->getTestBranchCode();
        $response = $this->actingAs($this->getAdminUser())->getJson("/api/dashboard/data?branch={$branch}&year=2026");
        $response->assertStatus(200);
        $response->assertJson([
            'status' => 'ok',
            'branch' => [
                'code' => $branch,
            ],
            'budget_year' => 2026,
        ]);
        $this->assertIsArray($response->json('rows'));
    }

    public function test_dashboard_data_api_all_tlph(): void
    {
        $response = $this->actingAs($this->getAdminUser())->getJson('/api/dashboard/data?branch=ALL&year=2026');
        $response->assertStatus(200);
        $response->assertJson([
            'status' => 'ok',
            'branch' => [
                'code' => 'ALL',
            ],
        ]);
        $this->assertIsArray($response->json('rows'));
    }

    public function test_dashboard_export_api_returns_xlsx(): void
    {
        $branch = $this->getTestBranchCode();
        $response = $this->actingAs($this->getAdminUser())->get("/api/dashboard/export?branch={$branch}&year=2026");
        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $response->assertHeader('Content-Disposition');
        // Excel files generated are zip archives starting with 'PK\x03\x04'
        $content = $response->getContent();
        $this->assertStringStartsWith("PK\x03\x04", $content);
    }

    public function test_dashboard_data_api_with_cost_center(): void
    {
        $branch = $this->getTestBranchCode();
        $response = $this->actingAs($this->getAdminUser())->getJson("/api/dashboard/data?branch={$branch}&year=2026&cost_center=Center");
        $response->assertStatus(200);
        $response->assertJson([
            'status' => 'ok',
            'cost_center' => 'Center',
        ]);
    }

    public function test_dashboard_cost_center_resolution_rules(): void
    {
        $adminUser = $this->getAdminUser();
        $adminCcs = \App\Services\BudgetRoleService::resolveAllowedCostCenters($adminUser, 'ADMIN', 'BACK-IT');
        $this->assertCount(27, $adminCcs);

        $execCcs = \App\Services\BudgetRoleService::resolveAllowedCostCenters(new User(['username' => 'exec']), 'COO', 'BACK-ALL');
        $this->assertCount(27, $execCcs);

        $branchCcs = \App\Services\BudgetRoleService::resolveAllowedCostCenters(new User(['username' => 'branch_user']), 'MANAGER', 'R8,R5');
        $this->assertCount(3, $branchCcs);
        $branchNames = array_column($branchCcs, 'name');
        $this->assertContains('Center', $branchNames);
        $this->assertContains('PH (Pet Hospital+Pet Taxi)', $branchNames);
        $this->assertContains('PC (Pet Wellness+Pet Shop+GM+Pet Pool)', $branchNames);

        $deptCcs = \App\Services\BudgetRoleService::resolveAllowedCostCenters(new User(['username' => 'it_user']), 'MANAGER', 'BACK-IT');
        $this->assertCount(1, $deptCcs);
        $this->assertEquals('แผนก IT', $deptCcs[0]['name']);

        $multiCcs = \App\Services\BudgetRoleService::resolveAllowedCostCenters(new User(['username' => 'bu_user']), 'MANAGER', 'BACK-PC,R9,R2,R8');
        $multiNames = array_column($multiCcs, 'name');
        $this->assertContains('Center', $multiNames);
        $this->assertContains('PH (Pet Hospital+Pet Taxi)', $multiNames);
        $this->assertContains('PC (Pet Wellness+Pet Shop+GM+Pet Pool)', $multiNames);
    }

    public function test_dashboard_unauthorized_cost_center_returns_403(): void
    {
        $user = new User(['username' => 'dept_user']);
        $user->is_superuser = false;
        $branch = $this->getTestBranchCode();

        // Simulate session branch_info for a BACK-IT user
        $response = $this->actingAs($user)
            ->withSession([
                'branch_info' => [
                    'branches' => [$branch],
                    'bank_account_note' => 'MANAGER',
                    'bank_sub_name' => 'BACK-IT',
                    'is_manager' => true,
                    'is_admin' => false,
                ],
            ])
            ->getJson("/api/dashboard/data?branch={$branch}&year=2026&cost_center=" . urlencode('แผนกบัญชี'));

        $response->assertStatus(403);
        $response->assertJson([
            'status' => 'error',
            'message' => 'ท่านไม่มีสิทธิ์เข้าดูข้อมูล Cost Center นี้',
        ]);
    }
}
