<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AddBudgetMenu;
use Tests\TestCase;

/**
 * Add Budget: one sidebar link to a landing page where a group button opens a row of its forms, and a two-row menu
 * (group, then the forms of that group) under the title of every form.
 */
class AddBudgetMenuTest extends TestCase
{
    private function admin(): User
    {
        $user = new User(['username' => 'add_budget_admin']);
        $user->bank_account_note = 'IT-ADMIN';

        return $user;
    }

    private function officer(): User
    {
        $user = new User(['username' => 'test_officer']);
        $user->is_superuser = false;

        return $user;
    }

    private function xpath(string $html): \DOMXPath
    {
        $dom = new \DOMDocument;
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return new \DOMXPath($dom);
    }

    /** @return list<string> hrefs of the links matched by $query */
    private function hrefs(\DOMXPath $xpath, string $query): array
    {
        return array_map(fn ($a) => $a->getAttribute('href'), iterator_to_array($xpath->query($query)));
    }

    public function test_landing_page_first_asks_the_user_to_pick_a_group(): void
    {
        $xpath = $this->xpath($this->actingAs($this->admin())->get('/add_budget')->assertOk()->getContent());

        $this->assertSame(1, $xpath->query('//*[@data-ab-empty]')->length, 'a prompt to pick a group');
        $this->assertSame(0, $xpath->query('//*[@data-ab-row="forms"]')->length, 'no forms row yet');

        // One coloured button per group, none current yet; each opens that group's forms row.
        $tabs = iterator_to_array($xpath->query('//header//a[contains(concat(" ", @class, " "), " ab-tab ")]'));
        $this->assertSame(
            array_map(fn ($k) => route('budget_add_home', ['group' => $k]), ['manpower', 'fix-asset', 'other-expense']),
            array_map(fn ($a) => $a->getAttribute('href'), $tabs)
        );
        foreach (['manpower', 'fix-asset', 'other-expense'] as $i => $key) {
            $this->assertStringContainsString("ab-tab--{$key}", $tabs[$i]->getAttribute('class'));
        }
        $this->assertSame(0, $xpath->query('//header//a[@aria-current]')->length);
    }

    public function test_picking_a_group_lists_its_forms_in_the_header_row(): void
    {
        $admin = $this->admin();
        $all = [];
        foreach (AddBudgetMenu::groups(true) as $group) {
            $xpath = $this->xpath($this->actingAs($admin)->get('/add_budget?group='.$group['key'])->assertOk()->getContent());

            $this->assertSame(0, $xpath->query('//*[@data-ab-empty]')->length);
            $this->assertSame(1, $xpath->query('//*[@data-ab-pick-form="'.$group['key'].'"]')->length, 'a prompt to pick a form');
            $this->assertSame(0, $xpath->query('//a[contains(@class, "ab-card")]')->length, 'no cards: the forms are a row of buttons');
            $forms = $this->hrefs($xpath, '//header//*[@data-ab-row="forms"]//a');
            $this->assertSame(array_map(fn ($i) => route($i['route']), $group['items']), $forms);
            $all = array_merge($all, $forms);

            $current = $xpath->query('//header//a[@aria-current="page"]');
            $this->assertSame(1, $current->length);
            $this->assertSame(route('budget_add_home', ['group' => $group['key']]), $current->item(0)->getAttribute('href'));
        }

        $expected = [
            'budget_add', 'budget_add_non_vet', 'budget_add_adjustment',
            'budget_add_medical_equipment', 'budget_add_computer_equipment', 'budget_add_furniture',
            'budget_add_tools_equipment', 'budget_add_car', 'budget_add_renovate', 'budget_add_software',
            'budget_add_gl_entry', 'budget_add_revenue', 'budget_add_gl_actual_template',
        ];
        $this->assertSame(array_map(fn ($r) => route($r), $expected), $all, 'every form, in menu order; Budget Plan stays hidden');
    }

    public function test_unknown_group_shows_the_prompt(): void
    {
        $xpath = $this->xpath($this->actingAs($this->admin())->get('/add_budget?group=nope')->assertOk()->getContent());

        $this->assertSame(1, $xpath->query('//*[@data-ab-empty]')->length);
        $this->assertSame(0, $xpath->query('//*[@data-ab-row="forms"]')->length);
    }

    public function test_gl_actual_template_card_needs_its_permission(): void
    {
        $html = $this->actingAs($this->officer())->get('/add_budget?group=other-expense')->assertOk()->getContent();

        $this->assertStringNotContainsString(route('budget_add_gl_actual_template'), $html);
        $this->assertStringContainsString(route('budget_add_revenue'), $html);
    }

    public function test_view_only_user_is_sent_to_the_budget_list(): void
    {
        $this->actingAs($this->officer())
            ->withSession(['branch_info' => ['is_view_only' => true, 'branches' => [], 'bank_sub_name' => '']])
            ->get('/add_budget')
            ->assertRedirect(route('budget_list'));
    }

    public function test_every_form_shows_its_group_and_its_forms_with_the_current_one_marked(): void
    {
        $admin = $this->admin();
        foreach (AddBudgetMenu::groups(true) as $group) {
            foreach ($group['items'] as $item) {
                $html = $this->actingAs($admin)->get(route($item['route']))->assertOk()->getContent();
                $xpath = $this->xpath($html);
                $menu = '//header//nav[@data-ab-menu]';
                $this->assertSame(1, $xpath->query($menu)->length, "{$item['route']}: one Add Budget menu in the header");

                // Row 1: the three groups, this form's group current; each opens the Add Budget page with that
                // group picked and no form chosen yet (never a form on its own).
                $groupLinks = $xpath->query($menu.'//*[@data-ab-row="groups"]//a[contains(concat(" ", @class, " "), " bd-tab ")]');
                $this->assertSame(3, $groupLinks->length, "{$item['route']}: three group buttons");
                foreach (['manpower', 'fix-asset', 'other-expense'] as $i => $key) {
                    $this->assertStringContainsString("ab-tab--{$key}", $groupLinks->item($i)->getAttribute('class'), "{$item['route']}: group buttons in their own colours");
                }
                $current = $xpath->query($menu.'//*[@data-ab-row="groups"]//a[contains(concat(" ", @class, " "), " active ")]');
                $this->assertSame(1, $current->length);
                $this->assertSame(route('budget_add_home', ['group' => $group['key']]), $current->item(0)->getAttribute('href'), "{$item['route']}: its group is current");
                $this->assertSame(
                    array_map(fn ($k) => route('budget_add_home', ['group' => $k]), ['manpower', 'fix-asset', 'other-expense']),
                    array_map(fn ($a) => $a->getAttribute('href'), iterator_to_array($groupLinks)),
                    "{$item['route']}: switching group opens the group's form row, not its first form"
                );

                // Row 2: every form of the group, this one marked as the current page.
                $this->assertSame(array_map(fn ($i) => route($i['route']), $group['items']), $this->hrefs($xpath, $menu.'//*[@data-ab-row="forms"]//a'));
                $here = $xpath->query($menu.'//*[@data-ab-row="forms"]//a[@aria-current="page"]');
                $this->assertSame(1, $here->length);
                $this->assertSame(route($item['route']), $here->item(0)->getAttribute('href'));

                // No separate "all menus" link: the sidebar's Add Budget link goes back to the landing page.
                $this->assertSame(0, $xpath->query($menu.'//a[@href="'.route('budget_add_home').'"]')->length);

                // The title icon is the one on the form's landing-page card.
                $icon = $xpath->query('//header//h1//*[contains(@class, "page-header-icon")]/i');
                $this->assertSame($item['icon'], $icon->item(0)?->getAttribute('data-feather'), "{$item['route']}: title icon matches its card");
            }
        }
    }

    public function test_sidebar_has_one_add_budget_link_that_is_active_on_every_form(): void
    {
        foreach (['/add_budget', '/add_car'] as $url) {
            $html = $this->actingAs($this->admin())->get($url)->assertOk()->getContent();
            preg_match('/<div class="nav accordion[^"]*" id="accordionSidenav">(.*?)<\/nav>/s', $html, $m);
            $nav = $m[1] ?? '';

            $this->assertNotSame('', $nav);
            $this->assertStringNotContainsString('collapseAddBudget', $nav, "{$url}: no Add Budget submenu");
            $this->assertStringNotContainsString(route('budget_add_car').'"', $nav, "{$url}: forms are not listed in the sidebar");
            $this->assertMatchesRegularExpression('/class="nav-link active" href="'.preg_quote(route('budget_add_home'), '/').'"/', $nav, "{$url}: Add Budget is the active sidebar link");
        }
    }

    public function test_current_menu_button_is_amber_in_page_headers(): void
    {
        $menu = file_get_contents(public_path('static/budget_app/css/summary_menu.css'));
        $addBudget = file_get_contents(public_path('static/budget_app/css/add_budget.css'));

        // Summary / Dashboard header buttons: the current one amber with navy text.
        $this->assertMatchesRegularExpression('/\.bd-tab\.active\s*\{[^}]*background:\s*var\(--bd-tab-current\)[^}]*color:\s*var\(--bd-tab-on-current\)/s', $menu);
        $this->assertStringContainsString('--bd-tab-current: #fbbf24', $menu);
        $this->assertStringContainsString('--bd-tab-on-current: #0f172a', $menu);
        // The fullscreen bar keeps the Dashboard blue.
        $this->assertMatchesRegularExpression('/\.bd-tabs--bar \.bd-tab\.active\s*\{[^}]*var\(--bd-bar-accent\)/s', $menu);
        // Add Budget forms row: the current form uses the same amber.
        $this->assertMatchesRegularExpression('/\.ab-form\.active\s*\{[^}]*background:\s*var\(--bd-tab-current\)[^}]*color:\s*var\(--bd-tab-on-current\)/s', $addBudget);
    }
}
