<?php

namespace Tests\Feature\Layout;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class SidebarTest extends TestCase
{
    use InteractsWithTenancy;

    private Tenant $cafe;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cafe = $this->createTenant('cafea');
        $this->actingAsTenant($this->cafe);
        \App\Authorization\RolePermissionSync::run(); // default roles + permissions, as in a real cafe
    }

    private function staff(string $role): User
    {
        return User::factory()->create(['role_id' => Role::firstOrCreate(['name' => $role])->id]);
    }

    private function sidebarFor(User $user, string $path = '/cp/dashboard'): string
    {
        $html = $this->actingAs($user)->get($this->tenantUrl($this->cafe, $path))->assertOk()->getContent();
        preg_match('/<aside[^>]*id="admin-sidebar".*?<\/aside>/s', $html, $m);
        $this->assertNotEmpty($m, 'sidebar rendered');

        return $m[0];
    }

    /** Every page the old sidebar linked to is still linked for an Admin. */
    public function test_admin_sees_every_existing_menu_link(): void
    {
        $sidebar = $this->sidebarFor($this->staff('Admin'));

        foreach ([
            'dashboard', 'pos.index', 'pos.express', 'kds.index', 'cds.index', 'orders.index',
            'items.index', 'categories.index', 'customers.index', 'coupons.index',
            'ingredients.index', 'recipes.index', 'bar.wastage.index', 'shifts.index',
            'expenses.index', 'payments.index', 'reports.index',
            'settings.index', 'settings.payments', 'users.index', 'roles.index', 'logs.index',
        ] as $name) {
            $path = parse_url(route($name), PHP_URL_PATH);
            $this->assertStringContainsString('"http://cafea.localhost'.$path.'"', $sidebar, "link to {$name}");
        }
        $this->assertStringContainsString('/cp/tables?fullscreen=1', $sidebar, 'Table View');

        foreach (['Overview', 'Operations', 'Management', 'Reports', 'Configuration'] as $section) {
            $this->assertStringContainsString('aria-label="'.$section.'"', $sidebar);
        }
    }

    public function test_logout_is_only_in_the_profile_menu(): void
    {
        $user = $this->staff('Admin');
        $this->assertStringNotContainsString('Logout', $this->sidebarFor($user));
        $this->assertSame(1, preg_match_all('#action="[^"]*/logout"#', $this->get($this->tenantUrl($this->cafe, '/cp/dashboard'))->getContent()));
    }

    public function test_separate_window_screens_are_marked(): void
    {
        $sidebar = $this->sidebarFor($this->staff('Admin'));

        $this->assertSame(4, substr_count($sidebar, '(opens in a new window)'), 'Express POS, Table View, Kitchen Display, Counter Display');
        $this->assertStringContainsString('sb-dot--green', $sidebar);
        $this->assertStringContainsString('sb-dot--blue', $sidebar);
    }

    public function test_waiter_only_sees_their_own_links_and_sections(): void
    {
        $sidebar = $this->sidebarFor($this->staff('Waiter'), '/cp/orders');

        $this->assertStringContainsString('POS Screen', $sidebar);
        $this->assertStringContainsString('Counter Display', $sidebar);
        $this->assertStringContainsString('Shift History', $sidebar);
        $this->assertStringNotContainsString('Kitchen Display', $sidebar);
        $this->assertStringNotContainsString('Menu Items', $sidebar);
        $this->assertStringNotContainsString('aria-label="Management"', $sidebar, 'empty sections are not rendered');
        $this->assertStringNotContainsString('aria-label="Configuration"', $sidebar);
        $this->assertStringNotContainsString('aria-label="Overview"', $sidebar);
    }

    public function test_cafe_menu_toggles_still_hide_items(): void
    {
        $this->cafe->update(['enabled_menus' => ['dashboard', 'orders']]);
        $this->actingAsTenant($this->cafe->fresh());

        $sidebar = $this->sidebarFor($this->staff('Admin'));

        $this->assertStringContainsString('Orders', $sidebar);
        $this->assertStringNotContainsString('Bar Console', $sidebar);
        $this->assertStringNotContainsString('Kitchen Display', $sidebar);
        $this->assertStringContainsString('System Settings', $sidebar, 'not in a list saved before it had a switch: stays on');
        $this->assertStringNotContainsString('Tables &amp; QR Codes', $sidebar, 'follows Table View until it is saved');
    }

    public function test_active_page_and_its_group_are_highlighted(): void
    {
        $sidebar = $this->sidebarFor($this->staff('Admin'), '/cp/items');

        $this->assertMatchesRegularExpression('/class="sb-sublink active"[^>]*aria-current="page"[^>]*>Menu Items</', $sidebar);
        $this->assertMatchesRegularExpression('/class="collapse sb-sub show" id="catalogSubmenu"/', $sidebar);
        $this->assertMatchesRegularExpression('/sb-toggle has-active"[^>]*data-bs-target="#catalogSubmenu"[^>]*aria-expanded="true"/s', $sidebar);
        $this->assertSame(1, substr_count($sidebar, 'aria-current="page"'));
    }

    public function test_tenant_name_comes_from_the_tenant_record(): void
    {
        $this->cafe->update(['name' => 'Chai & Chill Corner']);
        $this->actingAsTenant($this->cafe->fresh());

        $sidebar = $this->sidebarFor($this->staff('Admin'));

        $this->assertStringContainsString('Chai &amp; Chill Corner', $sidebar);
        $this->assertStringContainsString('cafea.localhost', $sidebar);
    }
}
