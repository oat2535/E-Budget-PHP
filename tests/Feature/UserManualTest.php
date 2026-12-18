<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\UserManualService;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class UserManualTest extends TestCase
{
    /** A regular staff member who can create budgets (not view-only, not admin). */
    private function asStaff(): self
    {
        return $this->asEmployee('test_officer', ['bank_account_note' => 'STAFF']);
    }

    /** An executive who may only view (CFO): no editing, no admin. */
    private function asViewOnly(): self
    {
        return $this->asEmployee('test_cfo', [
            'bank_account_note' => 'CFO',
            'is_executive_view_only' => true,
            'is_view_only' => true,
        ]);
    }

    private function asAdmin(): self
    {
        $user = new User(['username' => 'admin']);
        $user->is_superuser = true;

        // Each role starts from a fresh session: an earlier request may have stored another user's branch_info.
        $this->flushSession();

        return $this->actingAs($user);
    }

    /**
     * A signed-in employee whose iMedX profile is already in the session, as after login
     * (AuthController::login), so no request needs the iMedX database.
     */
    private function asEmployee(string $username, array $branchInfo): self
    {
        $user = new User(['username' => $username]);
        $user->is_superuser = false;
        $this->flushSession();

        return $this->actingAs($user)->withSession([
            '_imedx_profile_last_checked' => time(),
            'branch_info' => $branchInfo + [
                'branches' => ['R2'],
                'needs_selection' => false,
                'department_id' => null,
                'is_manager' => false,
                'is_admin' => false,
                'bank_account_note' => null,
                'bank_sub_name' => 'R2',
                'is_executive_view_only' => false,
                'is_district_view_only' => false,
                'is_view_only' => false,
            ],
        ]);
    }

    /** @return list<array{id: string, title: string, audience: string}> */
    private function sections(string $audience): array
    {
        return array_values(array_filter(config('manual.sections'), fn ($s) => $s['audience'] === $audience));
    }

    private function manualLink(string $html): ?\DOMElement
    {
        $dom = new \DOMDocument;
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $node = (new \DOMXPath($dom))->query('//nav[contains(@class, "topnav")]//a[@aria-label="คู่มือการใช้งาน"]')->item(0);

        return $node instanceof \DOMElement ? $node : null;
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/manual')->assertRedirect('/login');
    }

    public function test_signed_in_user_sees_every_section_meant_for_everyone(): void
    {
        $response = $this->asStaff()->get('/manual')->assertOk();

        $this->assertNotEmpty($this->sections('all'));
        foreach ($this->sections('all') as $section) {
            $response->assertSee('id="'.$section['id'].'"', false);
            $response->assertSee($section['title']);
        }
    }

    public function test_view_only_user_does_not_see_editing_or_admin_sections(): void
    {
        $response = $this->asViewOnly()->get('/manual')->assertOk();

        $this->assertNotEmpty($this->sections('editor'));
        foreach (array_merge($this->sections('editor'), $this->sections('admin')) as $section) {
            $response->assertDontSee('id="'.$section['id'].'"', false);
        }
        foreach ($this->sections('all') as $section) {
            $response->assertSee('id="'.$section['id'].'"', false);
        }
    }

    public function test_staff_sees_editing_sections_but_not_admin_or_dashboard_sections(): void
    {
        $response = $this->asStaff()->get('/manual')->assertOk();

        foreach ($this->sections('editor') as $section) {
            $response->assertSee('id="'.$section['id'].'"', false);
        }
        foreach (['admin', 'dashboard', 'gl_actual_template'] as $audience) {
            $this->assertNotEmpty($this->sections($audience));
            foreach ($this->sections($audience) as $section) {
                $response->assertDontSee('id="'.$section['id'].'"', false);
            }
        }
    }

    public function test_manual_page_shows_only_the_manual_full_width_without_navbar_or_sidebar(): void
    {
        $html = $this->asAdmin()->get('/manual')->assertOk()->getContent();

        $this->assertStringNotContainsString('class="topnav', $html, 'no navbar');
        $this->assertStringNotContainsString('id="layoutSidenav', $html, 'no sidebar');
        $this->assertNull($this->manualLink($html), 'no navbar manual button on the manual itself');
        $this->assertStringContainsString('class="manual-standalone"', $html, 'stand-alone layout');
        $this->assertStringContainsString('id="manual-sections"', $html, 'manual content');
        $this->assertStringContainsString('id="ebBackToTop"', $html, 'back-to-top button');
    }

    /**
     * Regression: the last FAQ entries sat inside the final screen, so picking them from the contents
     * could not scroll them to the top and the click looked dead. The page keeps room after the last
     * section, and every #id jump marks the entry active and flashes its heading.
     * (Browser check: scratchpad probe in Edge headless; there is no browser test runner in this repo.)
     */
    public function test_manual_page_lets_every_heading_reach_the_top_and_marks_the_picked_entry(): void
    {
        $css = file_get_contents(public_path('static/budget_app/css/manual.css'));
        $js = file_get_contents(public_path('static/budget_app/js/manual.js'));

        $this->assertMatchesRegularExpression('/#manual-sections::after\s*\{[^}]*height:\s*calc\(100vh/', $css, 'room after the last section');
        $this->assertStringContainsString("addEventListener('hashchange'", $js, 'jumps mark the picked entry');
        $this->assertStringContainsString('.manual-flash', $css, 'picked heading flashes');
        // The theme's 82px :target:before offset (for the app navbar) must not grow the picked heading.
        $this->assertMatchesRegularExpression('/\\.manual-page :target::before\\s*\\{[^}]*display:\\s*none/', $css, 'no theme :target offset in the manual');
        $this->assertStringContainsString('activeLinks = [headingId ? tocLink(headingId) : tocLink(sectionId)]', $js, 'only the picked entry is highlighted');
    }

    public function test_navbar_manual_button_opens_the_section_for_the_current_page_in_a_new_tab(): void
    {
        $manual = route('user_manual');
        $pages = [
            '/add_car' => $manual.'#fix-asset',
            '/summary/vet' => $manual.'#summary',
        ];

        foreach ($pages as $page => $expected) {
            $link = $this->manualLink($this->asAdmin()->get($page)->assertOk()->getContent());

            $this->assertNotNull($link, "{$page}: manual button in the navbar");
            $this->assertSame($expected, $link->getAttribute('href'), "{$page}: link target");
            $this->assertSame('_blank', $link->getAttribute('target'), "{$page}: opens a new tab");
            $this->assertStringContainsString('noopener', $link->getAttribute('rel'), "{$page}: no window.opener");
        }
    }

    public function test_navbar_manual_button_has_no_anchor_for_a_section_the_user_cannot_read(): void
    {
        // A page under the Dashboard route name, opened by staff, who may not read the Dashboard section.
        Route::middleware(['web', 'auth'])->get('/_manual_probe', fn () => view('layouts.app'))->name('budget_dashboard');

        $staff = $this->manualLink($this->asStaff()->get('/_manual_probe')->assertOk()->getContent());
        $this->assertSame(route('user_manual'), $staff?->getAttribute('href'));

        $admin = $this->manualLink($this->asAdmin()->get('/_manual_probe')->assertOk()->getContent());
        $this->assertSame(route('user_manual').'#dashboard', $admin?->getAttribute('href'));
    }

    public function test_every_registered_section_has_a_unique_anchor_a_file_with_content_and_real_routes(): void
    {
        $manual = app(UserManualService::class);
        $ids = array_column(config('manual.sections'), 'id');
        $this->assertSame(array_unique($ids), $ids, 'section ids are unique');
        $this->assertNotContains('budget_add_budget_plan', array_merge(...array_column(config('manual.sections'), 'routes')), 'Budget Plan is hidden from users');

        foreach (config('manual.sections') as $section) {
            $this->assertContains($section['audience'], ['all', 'editor', 'dashboard', 'gl_actual_template', 'admin'], "{$section['id']}: audience");
            $this->assertFileExists(resource_path('manual/'.$section['file']), "{$section['id']}: file");

            $rendered = $manual->render($section);
            $this->assertNotSame('', trim(strip_tags($rendered['html'])), "{$section['id']}: content");
            foreach ($rendered['headings'] as $heading) {
                $this->assertStringStartsWith($section['id'].'-', $heading['id'], "{$section['id']}: sub-heading anchor");
                $this->assertStringContainsString('id="'.$heading['id'].'"', $rendered['html']);
            }

            foreach ($section['routes'] as $route) {
                $this->assertTrue(Route::has($route), "{$section['id']}: route {$route} exists");
            }
        }
    }

    public function test_raw_html_and_script_links_in_a_manual_file_are_not_rendered(): void
    {
        $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'manual-'.uniqid();
        mkdir($directory);
        file_put_contents($directory.'/unsafe.md', "## หัวข้อ\n\n<script>alert('x')</script>\n\n<b onclick=\"steal()\">ตัวหนา</b>\n\n[คลิก](javascript:alert('x'))\n");

        try {
            $section = ['id' => 'unsafe', 'title' => 'Unsafe', 'icon' => 'x', 'file' => 'unsafe.md', 'audience' => 'all', 'routes' => []];
            $html = (new UserManualService([$section], $directory))->render($section)['html'];
        } finally {
            @unlink($directory.'/unsafe.md');
            @rmdir($directory);
        }

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringContainsString('คลิก', $html);
        $this->assertStringContainsString('<h3 id="unsafe-หัวข้อ">', $html);
    }

    public function test_admin_sees_every_section(): void
    {
        $response = $this->asAdmin()->get('/manual')->assertOk();

        foreach (config('manual.sections') as $section) {
            $response->assertSee('id="'.$section['id'].'"', false);
        }
    }
}
