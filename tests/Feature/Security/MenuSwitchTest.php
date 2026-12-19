<?php

namespace Tests\Feature\Security;

use App\Authorization\RolePermissionSync;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Order;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/** The Super Admin decides on the tenant page which main menus a cafe has. */
class MenuSwitchTest extends TestCase
{
    use InteractsWithTenancy;

    /** Menu => its pages. Every menu of Tenant::MENUS must be here. */
    private const PAGES = [
        'dashboard' => [],
        'pos' => ['/cp/pos'],
        'express_pos' => ['/cp/pos/express'],
        'table_view' => ['/cp/tables', '/cp/tables/poll'],
        'kds' => ['/cp/kds', '/cp/kds/history'],
        'cds' => ['/cp/cds'],
        'tables' => ['/cp/tables/manage', '/cp/tables/print'],
        'catalog' => ['/cp/items', '/cp/categories', '/cp/modifier-groups'],
        'orders' => ['/cp/orders'],
        'relationships' => ['/cp/customers', '/cp/coupons'],
        'inventory' => ['/cp/inventory/ingredients', '/cp/inventory/recipes', '/cp/purchases', '/cp/suppliers'],
        'bar' => ['/cp/bar/wastage', '/cp/bar/excise'],
        'shifts' => [], // the POS needs these pages, see below
        'financials' => ['/cp/expenses', '/cp/payments', '/cp/reports', '/cp/reports/daily', '/cp/reports/weekly'],
        'staff' => ['/cp/staff'],
        'attendance' => ['/cp/attendance', '/cp/leaves'],
        'payroll' => ['/cp/salary', '/cp/extra-duty'],
        'my_work' => ['/cp/my-work'],
        'settings' => ['/cp/settings', '/cp/settings/payments', '/cp/users', '/cp/roles', '/cp/logs'],
    ];

    private Tenant $cafe;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cafe = $this->createTenant('cafea');
        $this->actingAsTenant($this->cafe);
        RolePermissionSync::run();
        $this->admin = $this->user('Admin');
        Employee::create(['user_id' => $this->admin->id, 'name' => 'Admin', 'joined_on' => '2026-01-01', 'monthly_salary' => 1000, 'status' => 'Active']);
        Shift::create(['user_id' => $this->admin->id, 'opened_at' => now(), 'starting_cash' => 0, 'status' => 'Open']);
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role_id' => Role::firstOrCreate(['name' => $role])->id]);
    }

    private function menus(array $on): void
    {
        $this->cafe->update(['enabled_menus' => Tenant::menusFromForm($on)]);
        $this->cafe = $this->cafe->fresh();
        $this->actingAsTenant($this->cafe);
    }

    private function open(string $path, ?User $as = null): TestResponse
    {
        $response = $this->actingAs($as ?? $this->admin)->get($this->tenantUrl($this->cafe, $path));
        $this->actingAsTenant($this->cafe);

        return $response;
    }

    public function test_every_menu_opens_when_on_and_closes_when_off(): void
    {
        $this->assertSame([], array_diff(array_keys(Tenant::MENUS), array_keys(self::PAGES)), 'a new menu needs its pages in this test');

        foreach (array_filter(self::PAGES) as $menu => $pages) {
            $this->menus([$menu]);
            foreach ($pages as $page) {
                $this->assertSame(200, $this->open($page)->status(), "{$page} with only {$menu} on");
            }
        }
        $all = array_keys(Tenant::MENUS);
        foreach (array_filter(self::PAGES) as $menu => $pages) {
            $this->menus(array_diff($all, [$menu]));
            foreach ($pages as $page) {
                $this->open($page)->assertForbidden();
            }
        }
        $this->open('/cp/logs')->assertForbidden()->assertSee('switched off for your cafe');
    }

    /** Nothing may be added to the sidebar or to the cafe pages without a switch. */
    public function test_no_sidebar_menu_and_no_cafe_page_is_without_a_switch(): void
    {
        preg_match('/\$nav = \[(.*?)\n {16}\];/s', file_get_contents(resource_path('views/layouts/admin.blade.php')), $m);
        preg_match_all('/^ {20}\'(\w+)\'\s+=>/m', $m[1], $keys);
        $this->assertGreaterThan(15, count($keys[1]));
        $this->assertSame(['leaves'], array_values(array_diff($keys[1], array_keys(Tenant::MENUS))), 'Leaves belongs to Attendance & Leave');

        $open = [];
        foreach (Route::getRoutes() as $route) {
            $used = $route->gatherMiddleware();
            if (str_starts_with($route->uri(), 'cp/') && in_array('host:tenant', $used, true) && ! collect($used)->contains(fn ($name) => is_string($name) && str_starts_with($name, 'menu:'))) {
                $open[] = $route->getName();
            }
            foreach ($used as $name) {
                if (is_string($name) && str_starts_with($name, 'menu:')) {
                    $this->assertSame([], array_diff(explode(',', substr($name, 5)), array_keys(Tenant::MENUS)), "{$name}: unknown menu");
                }
            }
        }
        $this->assertSame(['orders.check-pending'], $open, 'only the order bell of the top bar works without a menu');
    }

    public function test_screens_still_work_when_a_neighbour_is_off(): void
    {
        $customer = Customer::create(['name' => 'Asha', 'phone' => '9876543210']);
        $order = Order::create(['order_number' => 'ORD-1', 'customer_id' => $customer->id, 'order_type' => 'Takeaway', 'source' => 'POS', 'total_amount' => 10, 'discount_amount' => 0, 'grand_total' => 10, 'payment_status' => 'Paid', 'payment_method' => 'Cash', 'status' => 'Completed']);

        $this->menus(['pos']); // prints bills, finds customers and opens a shift
        foreach (["/cp/orders/{$order->id}/invoice", '/cp/customers/search?q=98', '/cp/shifts'] as $path) {
            $this->assertSame(200, $this->open($path)->status(), $path);
        }
        $this->open('/cp/orders')->assertForbidden();
        $this->menus(['table_view']);
        $this->open('/cp/tables')->assertOk()->assertDontSee('/cp/pos', false)->assertDontSee('/cp/tables/manage', false);
        $this->menus(['relationships']);
        $this->open('/cp/customers')->assertOk()->assertSee('Asha')->assertDontSee('/cp/orders?', false);
        $this->open("/cp/orders/{$order->id}/invoice")->assertForbidden();
        $this->open('/cp/shifts')->assertForbidden();
        $this->menus(['shifts']);
        $this->open('/cp/shifts')->assertOk();
    }

    public function test_login_never_ends_on_a_closed_page(): void
    {
        $this->menus(['orders', 'settings']);
        $this->open('/cp/dashboard')->assertRedirect('http://cafea.localhost/cp/orders');
        $this->menus(['settings']);
        $this->open('/cp/dashboard')->assertRedirect('http://cafea.localhost/cp/settings');
        $this->menus([]);
        $this->open('/cp/dashboard')->assertRedirect('http://cafea.localhost/cp/profile');
        $this->open('/cp/profile')->assertOk();
    }

    public function test_the_super_admin_is_never_locked_out(): void
    {
        $this->menus([]);
        $super = $this->user('Super Admin');
        foreach (['/cp/dashboard', '/cp/settings', '/cp/orders'] as $path) {
            $this->open($path, $super)->assertOk();
        }
        $page = $this->open("/cp/super-admin/tenants/{$this->cafe->id}/edit", $super)->assertOk();
        foreach (Tenant::MENUS as $key => $menu) {
            $page->assertSee('value="'.$key.'"', false)->assertSee($menu['label']);
        }
    }

    /** Menus that just got their own switch must not change for cafes that were set up before. */
    public function test_lists_saved_before_keep_their_meaning(): void
    {
        $cafe = fn (?array $menus) => new Tenant(['enabled_menus' => $menus]);
        $this->assertTrue($cafe(['table_view'])->isMenuEnabled('tables'));
        $this->assertFalse($cafe(['pos'])->isMenuEnabled('tables'));
        $this->assertTrue($cafe(['pos'])->isMenuEnabled('my_work'));
        $this->assertFalse($cafe(['pos', '-attendance'])->isMenuEnabled('my_work'));
        $this->assertTrue($cafe(['pos', '-attendance', 'my_work'])->isMenuEnabled('my_work'));
        $this->assertTrue($cafe(['pos', '-bar'])->isMenuEnabled('settings'));
        $this->assertTrue($cafe(null)->isMenuEnabled('settings'));
        $this->assertFalse($cafe(Tenant::menusFromForm(['pos']))->isMenuEnabled('settings'));
    }
}
