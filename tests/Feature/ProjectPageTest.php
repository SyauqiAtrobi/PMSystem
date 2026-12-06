<?php

namespace Tests\Feature;

use App\Enums\RoleName;
use Tests\ScenarioTestCase;

class ProjectPageTest extends ScenarioTestCase
{
    public function test_staff_member_sees_only_tabs_allowed_by_permission(): void
    {
        $staff = $this->addMember($this->userWithRole(RoleName::Staff));

        $this->actingAs($staff)->get(route('projects.show', $this->project))->assertOk()
            ->assertSee('data-tab="ringkasan"', false)->assertSee('data-tab="komplain"', false)
            ->assertSee('data-tab="kerugian"', false)
            ->assertDontSee('data-tab="pengeluaran"', false)->assertDontSee('data-tab="profit"', false)
            ->assertDontSee('data-tab="stok"', false)->assertDontSee('data-tab="retur"', false);
    }

    public function test_admin_sees_all_management_tabs_and_unknown_tab_falls_back(): void
    {
        $this->get(route('projects.show', $this->project))->assertOk()
            ->assertSee('data-tab="pesanan"', false)->assertSee('data-tab="pengeluaran"', false)
            ->assertSee('data-tab="stok"', false);

        $this->get(route('projects.show', [$this->project, 'tab' => 'tidak-ada']))->assertOk()
            ->assertSee('aria-selected="true"', false);
    }

    public function test_forbidden_project_page_is_friendly_html_and_login_page_has_no_email_validation(): void
    {
        $staff = $this->userWithRole(RoleName::Staff);

        $this->actingAs($staff)->get(route('projects.show', $this->project))
            ->assertForbidden()->assertSee('Akses ditolak')->assertSee('Kembali ke dashboard');

        $this->actingAs($staff)->getJson(route('projects.data'))->assertOk();
    }

    public function test_login_form_is_password_manager_friendly(): void
    {
        auth()->logout();

        $this->get(route('login'))->assertOk()
            ->assertSee('autocomplete="username"', false)->assertSee('autocapitalize="none"', false)
            ->assertSee('autocomplete="current-password"', false)
            ->assertDontSee('type="email"', false)->assertSee('name="remember"', false);
    }
}
