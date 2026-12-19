<?php

namespace Tests\Feature\Activity;

use App\Authorization\RolePermissionSync;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Ingredient;
use App\Models\Item;
use App\Models\PaymentGateway;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Repositories\ItemRepository;
use App\Services\Inventory\StockLedger;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/** cp/logs: who changed what, what it was before, and never a secret. */
class ActivityLogTest extends TestCase
{
    use InteractsWithTenancy;

    private Tenant $cafe;
    private User $admin;
    private Item $burger;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->cafe = $this->createTenant('cafea', ['cash_enabled' => true]);
        $this->actingAsTenant($this->cafe);
        RolePermissionSync::run();
        $this->admin = $this->person('Admin', 'Asha Owner');
        $this->actingAs($this->admin);
        $food = Category::create(['name' => 'Food', 'is_active' => 1])->id;
        $this->burger = app(ItemRepository::class)->create(['name' => 'Burger', 'price' => 50, 'category_id' => $food, 'stock_quantity' => 50, 'is_available' => 1])->fresh();
        ActivityLog::query()->delete();
    }

    private function person(string $role, string $name): User
    {
        return User::create(['name' => $name, 'email' => strtolower($role).'@cafea.test', 'password' => 'secret-pass', 'role_id' => Role::where('name', $role)->value('id')]);
    }

    private function send(string $path, array $data = [], string $method = 'GET'): TestResponse
    {
        $response = $this->json($method, $this->tenantUrl($this->cafe, $path), $data);
        $this->actingAsTenant($this->cafe);

        return $response;
    }

    public function test_a_price_change_shows_who_what_and_the_old_price(): void
    {
        $this->burger->update(['price' => 60]);

        $log = ActivityLog::sole();
        $this->assertSame('Burger', $log->subject);
        $this->assertSame($this->admin->id, $log->user_id);
        $this->assertCount(1, $log->change_list);
        $this->assertSame('Price', $log->change_list[0]['field']);
        $this->assertEquals(50, $log->change_list[0]['old']);
        $this->assertEquals(60, $log->change_list[0]['new']);

        $this->send('/cp/logs?tab=important')->assertOk()->assertSee('Asha Owner')->assertSee('Burger')->assertSee('Price');
    }

    public function test_a_save_that_changes_nothing_worth_reading_is_not_logged(): void
    {
        $this->burger->update(['sort_order' => 7]);
        $this->burger->update(['price' => '50.00']);

        $this->assertSame(0, ActivityLog::count());
    }

    public function test_moving_an_item_names_the_categories(): void
    {
        $drinks = Category::create(['name' => 'Drinks', 'is_active' => 1]);
        $this->burger->update(['category_id' => $drinks->id]);

        $log = ActivityLog::where('model_type', 'Item')->sole();
        $this->assertSame([['field' => 'Category', 'old' => 'Food', 'new' => 'Drinks']], $log->change_list);
    }

    public function test_role_changes_say_which_access_was_given_and_taken(): void
    {
        $role = \Spatie\Permission\Models\Role::findByName('Waiter');
        $keep = $role->permissions()->pluck('name')->reject(fn ($n) => $n === 'shifts.use')->push('orders.cancel')->values()->all();

        $this->send("/cp/roles/{$role->id}", ['permissions' => $keep], 'PUT')->assertRedirect();

        $changes = collect(ActivityLog::where('model_type', 'Role')->sole()->change_list)->pluck('new', 'field');
        $labels = array_merge(...array_values(\App\Authorization\Permissions::GROUPS));
        $this->assertSame($labels['orders.cancel'], $changes['Access given']);
        $this->assertSame($labels['shifts.use'], $changes['Access removed']);

        $this->send("/cp/roles/{$role->id}", ['permissions' => $keep], 'PUT'); // same again: nothing to say
        $this->assertSame(1, ActivityLog::where('model_type', 'Role')->count());
    }

    public function test_staff_changes_are_logged_without_the_password(): void
    {
        $waiter = $this->person('Waiter', 'Ravi');
        $this->send("/cp/users/{$waiter->id}", [
            'name' => 'Ravi K', 'email' => $waiter->email, 'role_id' => Role::where('name', 'Cashier')->value('id'), 'password' => 'brand-new-pass',
        ], 'PUT')->assertRedirect();

        $log = ActivityLog::where('model_type', 'User')->sole();
        $changes = collect($log->change_list)->keyBy('field');
        $this->assertSame(['Waiter', 'Cashier'], [$changes['Role']['old'], $changes['Role']['new']]);
        $this->assertSame('New password set', $changes['Sign in']['new']);
        $this->assertStringNotContainsString('brand-new-pass', $log->details);
        $this->assertStringNotContainsString($waiter->fresh()->password, $log->details);
        $this->assertArrayNotHasKey('Password', $changes->all());
    }

    public function test_payment_keys_never_reach_the_log(): void
    {
        $this->send('/cp/settings/payments', ['payu_key' => 'KEY-777', 'payu_salt' => 'SALT-888', 'payu_mode' => 'live', 'payu_active' => 1], 'POST')->assertRedirect();
        $this->assertSame('KEY-777', PaymentGateway::where('tenant_id', $this->cafe->id)->sole()->settings['key']);

        $log = ActivityLog::where('model_type', 'PaymentSettings')->sole();
        $this->assertStringNotContainsString('777', $log->details);
        $this->assertStringNotContainsString('888', $log->details);
        $this->assertSame('Changed', collect($log->change_list)->firstWhere('field', 'Payu salt')['new']);
    }

    public function test_stock_corrections_and_logins_are_listed(): void
    {
        $milk = Ingredient::create(['name' => 'Milk', 'unit' => 'ml', 'stock_quantity' => 0, 'min_stock_level' => 0, 'cost_per_unit' => 0]);
        app(StockLedger::class)->open($milk, 100);
        app(StockLedger::class)->wastage($milk, 30, 'Spilled');
        $this->assertSame(['created', 'wastage'], ActivityLog::orderBy('id')->pluck('action')->all());

        auth()->logout();
        $this->post($this->tenantUrl($this->cafe, $this->staffPath($this->cafe->subdomain)), ['email' => $this->admin->email, 'password' => 'secret-pass'])->assertRedirect();
        $this->actingAsTenant($this->cafe);
        $this->assertSame($this->admin->id, ActivityLog::where('action', 'login')->sole()->user_id);

        $this->send('/cp/logs?tab=stock')->assertOk()->assertSee('Spilled')->assertDontSee('Logged in');
        $this->send('/cp/logs?tab=staff')->assertOk()->assertSee('Logged in')->assertDontSee('Spilled');
    }

    public function test_filters_by_person_date_and_text(): void
    {
        $this->burger->update(['price' => 60]);
        ActivityLog::record('created', 'Customer', 1, 'Walk-in guest', [], null);
        ActivityLog::where('model_type', 'Customer')->update(['user_id' => null, 'created_at' => '2026-01-05 10:00:00']);

        $this->send('/cp/logs?staff='.$this->admin->id)->assertSee('Burger')->assertDontSee('Walk-in guest');
        $this->send('/cp/logs?staff=system')->assertSee('Walk-in guest')->assertDontSee('Burger');
        $this->send('/cp/logs?from=2026-01-05&to=2026-01-05')->assertSee('Walk-in guest')->assertDontSee('Burger');
        $this->send('/cp/logs?q=burg')->assertSee('Burger')->assertDontSee('Walk-in guest');
        $this->send('/cp/logs?q=%25')->assertSee('Nothing matches these filters.');
        $this->send('/cp/logs?tab=nonsense')->assertStatus(422);
    }

    public function test_old_entries_get_their_name_from_the_record(): void
    {
        ActivityLog::create(['user_id' => null, 'action' => 'updated', 'model_type' => 'Item', 'model_id' => $this->burger->id, 'details' => json_encode(['price' => 75, 'updated_at' => '2026-01-01'])]);
        ActivityLog::create(['user_id' => null, 'action' => 'deleted', 'model_type' => 'Product', 'model_id' => 9, 'details' => null]);

        $this->send('/cp/logs')->assertOk()->assertSee('Burger')->assertSee('75')->assertSee('#9')->assertDontSee('Updated at');
    }

    public function test_a_waiter_cannot_open_the_log(): void
    {
        $this->actingAs($this->person('Waiter', 'Ravi'));
        $this->send('/cp/logs')->assertForbidden();
    }
}
