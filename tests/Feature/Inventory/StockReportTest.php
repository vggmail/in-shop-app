<?php

namespace Tests\Feature\Inventory;

use App\Authorization\RolePermissionSync;
use App\Models\Category;
use App\Models\Ingredient;
use App\Models\ItemIngredient;
use App\Models\Order;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Repositories\ItemRepository;
use App\Repositories\OrderRepository;
use App\Services\Inventory\StockLedger;
use App\Services\Orders\OrderCancellation;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/** Available, consumed and remaining stock on one page. */
class StockReportTest extends TestCase
{
    use InteractsWithTenancy;

    private Tenant $cafe;

    private function login(string $role): void
    {
        $this->actingAs(User::firstOrCreate(['email' => strtolower(strtok($role, ' ')).'@cafea.test'], ['name' => $role, 'password' => 'secret-pass', 'role_id' => Role::where('name', $role)->value('id')]));
    }

    public function test_the_figures_of_a_period(): void
    {
        Mail::fake();
        $this->travelTo('2026-12-01 10:00:00');
        $this->cafe = $this->createTenant('cafea', ['cash_enabled' => true, 'takeaway_enabled' => true]);
        $this->actingAsTenant($this->cafe);
        RolePermissionSync::run();
        $this->login('Admin');
        $ledger = app(StockLedger::class);

        $milk = Ingredient::create(['name' => 'Milk', 'unit' => 'ml', 'stock_quantity' => 0, 'min_stock_level' => 200, 'cost_per_unit' => 0.05, 'is_active' => 1]);
        $ledger->open($milk, 1000);
        $item = app(ItemRepository::class)->create(['name' => 'Cappuccino', 'price' => 120, 'category_id' => Category::create(['name' => 'Drinks', 'is_active' => 1])->id, 'stock_quantity' => 50, 'is_available' => 1]);
        ItemIngredient::create(['item_id' => $item->id, 'ingredient_id' => $milk->id, 'quantity' => 100]);
        $sell = fn (int $n): Order => app(OrderRepository::class)->createOrder(['order_type' => 'Takeaway', 'payment_method' => 'Cash', 'source' => 'POS', 'items' => [['item_id' => $item->id, 'quantity' => $n]]]);
        $sell(2);

        $this->travelTo('2026-12-10 10:00:00');
        $ledger->stockIn($milk, 500);
        $sell(3);
        app(OrderCancellation::class)->cancel($sell(1)); // gives its milk back
        $ledger->wastage($milk, 50, 'Spilled');
        $ledger->count($milk, 900);

        $row = $ledger->report(now()->subDays(5), now())->first();
        $figures = [$row->opening, $row->received, $row->available, $row->consumed, $row->wasted, $row->adjusted, $row->remaining];
        $this->assertEquals([800, 500, 1300, 300, 50, -50, 900], $figures);
        $this->assertEquals($milk->fresh()->stock_quantity, $row->remaining);

        // An earlier period ends with the stock of that day
        $this->assertEquals([0, 1000, 200, 800], $ledger->report(now()->parse('2026-12-01'), now()->parse('2026-12-05'))->map(fn ($r) => [$r->opening, $r->received, $r->consumed, $r->remaining])->first());

        $url = $this->tenantUrl($this->cafe, '/cp/inventory/report');
        $this->get($url)->assertOk()->assertSee('Stock Report')->assertSee('Milk')->assertSee('Cappuccino');
        $csv = $this->get($url.'?from=2026-12-05&to=2026-12-10&export=csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('Milk,ml,800,500,1300,300,50,-50,900,45', $csv);
        $this->get($url.'?from=2026-12-10&to=2026-12-01')->assertSessionHasErrors('to');

        $this->actingAsTenant($this->cafe);
        $this->login('Cashier');
        $this->get($url)->assertForbidden();
    }
}
