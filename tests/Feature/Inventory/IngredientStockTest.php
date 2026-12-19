<?php

namespace Tests\Feature\Inventory;

use App\Authorization\RolePermissionSync;
use App\Models\Category;
use App\Models\Ingredient;
use App\Models\Item;
use App\Models\ItemExtra;
use App\Models\ItemIngredient;
use App\Models\ModifierGroup;
use App\Models\Order;
use App\Models\Role;
use App\Models\Shift;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\User;
use App\Repositories\ItemRepository;
use App\Repositories\OrderRepository;
use App\Services\Inventory\StockLedger;
use App\Services\Orders\OrderCancellation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/** Step 4.1: every change of ingredient stock is recorded, and the history adds up to the stock on hand. */
class IngredientStockTest extends TestCase
{
    use InteractsWithTenancy;

    private Tenant $cafe;
    private Ingredient $milk;
    private Item $cappuccino;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->cafe = $this->createTenant('cafea', ['cash_enabled' => true, 'dine_in_enabled' => true, 'takeaway_enabled' => true]);
        $this->actingAsTenant($this->cafe);
        RolePermissionSync::run();
        $this->as('Admin');
        Shift::create(['user_id' => auth()->id(), 'opening_balance' => 0, 'status' => 'Open', 'opened_at' => now()]);

        $this->milk = Ingredient::create(['name' => 'Milk', 'unit' => 'ml', 'stock_quantity' => 0, 'min_stock_level' => 200, 'cost_per_unit' => 0.05, 'is_active' => 1]);
        app(StockLedger::class)->open($this->milk, 1000);

        $drinks = Category::create(['name' => 'Drinks', 'is_active' => 1])->id;
        $this->cappuccino = app(ItemRepository::class)->create(['name' => 'Cappuccino', 'price' => 120, 'category_id' => $drinks, 'stock_quantity' => 50, 'is_available' => 1, 'station' => 'bar']);
        ItemIngredient::create(['item_id' => $this->cappuccino->id, 'ingredient_id' => $this->milk->id, 'quantity' => 100]);
    }

    private function as(string $role): User
    {
        $user = User::firstOrCreate(['email' => strtolower($role).'@cafea.test'], ['name' => $role.' Person', 'password' => 'secret-pass', 'role_id' => Role::where('name', $role)->value('id')]);
        $this->actingAs($user);

        return $user;
    }

    private function send(string $path, array $data = [], string $method = 'POST'): TestResponse
    {
        $response = $this->json($method, $this->tenantUrl($this->cafe, $path), $data);
        $this->actingAsTenant($this->cafe);

        return $response;
    }

    private function summary(): array
    {
        return app(StockLedger::class)->summary($this->milk->fresh());
    }

    /** The stock on hand must equal the sum of its movements. */
    private function assertLedgerAddsUp(Ingredient $ingredient): void
    {
        $recorded = round((float) StockMovement::where('ingredient_id', $ingredient->id)->sum('quantity'), 3);
        $this->assertEquals($recorded, round((float) $ingredient->fresh()->stock_quantity, 3), 'Stock on hand differs from the history.');
    }

    public function test_opening_stock_is_recorded_when_an_ingredient_is_added(): void
    {
        $this->send('/cp/inventory/ingredients', [
            'name' => 'Sugar', 'unit' => 'gm', 'stock_quantity' => 500, 'min_stock_level' => 100, 'cost_per_unit' => 0.04,
        ])->assertRedirect();

        $sugar = Ingredient::where('name', 'Sugar')->firstOrFail();
        $this->assertEquals(500, (float) $sugar->stock_quantity);
        $this->assertDatabaseHas('stock_movements', ['ingredient_id' => $sugar->id, 'quantity' => 500, 'reason' => 'Opening']);
        $this->assertEquals(500, app(StockLedger::class)->summary($sugar)['opening']);
        $this->assertLedgerAddsUp($sugar);
    }

    public function test_stock_in_adds_stock_and_is_recorded_as_a_purchase(): void
    {
        $this->send("/cp/inventory/ingredients/{$this->milk->id}/stock-in", ['quantity' => 250, 'note' => 'Dairy bill 42'])
            ->assertRedirect()->assertSessionHas('success');

        $this->assertEquals(1250, (float) $this->milk->fresh()->stock_quantity);
        $this->assertDatabaseHas('stock_movements', ['ingredient_id' => $this->milk->id, 'quantity' => 250, 'reason' => 'Purchase', 'note' => 'Dairy bill 42']);
        $this->assertEquals(250, $this->summary()['purchased']);
    }

    public function test_stock_in_refuses_zero_or_negative_quantity(): void
    {
        $this->send("/cp/inventory/ingredients/{$this->milk->id}/stock-in", ['quantity' => 0])->assertStatus(422);
        $this->send("/cp/inventory/ingredients/{$this->milk->id}/stock-in", ['quantity' => -5])->assertStatus(422);

        $this->assertEquals(1000, (float) $this->milk->fresh()->stock_quantity);
    }

    public function test_wastage_takes_stock_out_with_the_reason(): void
    {
        $this->send("/cp/inventory/ingredients/{$this->milk->id}/wastage", ['quantity' => 40, 'note' => 'Spoiled in fridge'])
            ->assertRedirect()->assertSessionHas('success');

        $this->assertEquals(960, (float) $this->milk->fresh()->stock_quantity);
        $this->assertDatabaseHas('stock_movements', ['ingredient_id' => $this->milk->id, 'quantity' => -40, 'reason' => 'Wastage', 'note' => 'Spoiled in fridge']);
        $this->assertEquals(-40, $this->summary()['wastage']);
    }

    public function test_wastage_needs_a_reason_and_cannot_be_more_than_is_in_stock(): void
    {
        $this->send("/cp/inventory/ingredients/{$this->milk->id}/wastage", ['quantity' => 10])->assertStatus(422);

        $this->send("/cp/inventory/ingredients/{$this->milk->id}/wastage", ['quantity' => 5000, 'note' => 'Dropped'])
            ->assertRedirect()->assertSessionHas('error');

        $this->assertEquals(1000, (float) $this->milk->fresh()->stock_quantity);
        $this->assertDatabaseMissing('stock_movements', ['ingredient_id' => $this->milk->id, 'reason' => 'Wastage']);
    }

    public function test_physical_count_sets_the_stock_and_records_the_difference(): void
    {
        $this->send("/cp/inventory/ingredients/{$this->milk->id}/count", ['quantity' => 930, 'note' => 'Monday count'])->assertRedirect();

        $this->assertEquals(930, (float) $this->milk->fresh()->stock_quantity);
        $this->assertDatabaseHas('stock_movements', ['ingredient_id' => $this->milk->id, 'quantity' => -70, 'reason' => 'Adjustment', 'note' => 'Monday count']);
        $this->assertEquals(-70, $this->summary()['adjusted']);
        $this->assertLedgerAddsUp($this->milk);
    }

    public function test_a_count_that_matches_changes_nothing(): void
    {
        $before = StockMovement::where('ingredient_id', $this->milk->id)->count();

        $this->send("/cp/inventory/ingredients/{$this->milk->id}/count", ['quantity' => 1000])
            ->assertRedirect()->assertSessionHas('success');

        $this->assertEquals($before, StockMovement::where('ingredient_id', $this->milk->id)->count());
    }

    public function test_changing_stock_on_the_edit_form_is_an_adjustment(): void
    {
        $this->send("/cp/inventory/ingredients/{$this->milk->id}", [
            'name' => 'Full cream milk', 'unit' => 'ml', 'stock_quantity' => 800, 'min_stock_level' => 200, 'cost_per_unit' => 0.06,
        ], 'PUT')->assertRedirect();

        $milk = $this->milk->fresh();
        $this->assertEquals('Full cream milk', $milk->name);
        $this->assertEquals(0.06, (float) $milk->cost_per_unit);
        $this->assertEquals(800, (float) $milk->stock_quantity);
        $this->assertDatabaseHas('stock_movements', ['ingredient_id' => $milk->id, 'quantity' => -200, 'reason' => 'Adjustment']);
    }

    public function test_an_order_uses_the_recipe_and_cancelling_gives_it_back(): void
    {
        $order = app(OrderRepository::class)->createOrder([
            'order_type' => 'Dine-in', 'table_number' => '3', 'payment_method' => 'Cash', 'payment_status' => 'Pending', 'source' => 'POS',
            'items' => [['item_id' => $this->cappuccino->id, 'quantity' => 2]],
        ])->fresh();

        $this->assertEquals(800, (float) $this->milk->fresh()->stock_quantity);
        $this->assertEquals(-200, $this->summary()['used']);

        app(OrderCancellation::class)->cancel(Order::findOrFail($order->id), 'Customer left');

        $this->assertEquals(1000, (float) $this->milk->fresh()->stock_quantity);
        $this->assertEquals(0, $this->summary()['used']);
        $this->assertLedgerAddsUp($this->milk);
    }

    public function test_stock_used_while_the_edit_form_was_open_is_not_put_back(): void
    {
        $form = ['name' => 'Milk', 'unit' => 'ml', 'stock_quantity' => 1000, 'stock_was' => 1000, 'min_stock_level' => 300, 'cost_per_unit' => 0.05];
        $this->order(); // 200 ml are used while somebody has the form open with 1000

        $this->send("/cp/inventory/ingredients/{$this->milk->id}", $form, 'PUT')->assertRedirect()->assertSessionHas('success');

        $milk = $this->milk->fresh();
        $this->assertEquals(300, (float) $milk->min_stock_level);
        $this->assertEquals(800, (float) $milk->stock_quantity);
    }

    public function test_an_ingredient_below_zero_can_still_be_renamed(): void
    {
        DB::table('ingredients')->where('id', $this->milk->id)->update(['stock_quantity' => -50]);
        $form = ['name' => 'Toned milk', 'unit' => 'ml', 'stock_quantity' => -50, 'stock_was' => -50, 'min_stock_level' => 200, 'cost_per_unit' => 0.05];

        $this->send("/cp/inventory/ingredients/{$this->milk->id}", $form, 'PUT')->assertSessionHas('success');
        $this->assertSame('Toned milk', $this->milk->fresh()->name);

        $this->send("/cp/inventory/ingredients/{$this->milk->id}", ['stock_quantity' => -60] + $form, 'PUT')->assertSessionHas('error');
        $this->assertEquals(-50, (float) $this->milk->fresh()->stock_quantity);
    }

    public function test_cancelling_an_order_from_before_the_history_keeps_the_history_right(): void
    {
        $order = $this->order();
        // As it was before movements were recorded: the stock went out, nothing was written down.
        StockMovement::query()->delete();
        (require base_path('database/migrations/2026_12_20_100000_add_note_and_opening_to_stock_movements.php'))->backfill();
        $this->assertEquals(800, $this->summary()['opening']);

        app(OrderCancellation::class)->cancel($order, 'Customer left');

        $this->assertEquals(1000, (float) $this->milk->fresh()->stock_quantity);
        $this->assertEquals(1000, $this->summary()['opening']);
        $this->assertEquals(0, $this->summary()['used']);
        $this->assertLedgerAddsUp($this->milk);
    }

    public function test_add_ons_use_their_own_recipe(): void
    {
        $coffee = Ingredient::create(['name' => 'Coffee', 'unit' => 'gm', 'stock_quantity' => 0, 'min_stock_level' => 0, 'cost_per_unit' => 1]);
        app(StockLedger::class)->open($coffee, 500);
        $shot = ItemExtra::create(['item_id' => $this->cappuccino->id, 'name' => 'Extra shot', 'price' => 30, 'is_available' => 1]);
        $group = ModifierGroup::create(['name' => 'Milk', 'min_select' => 0, 'max_select' => 1]);
        $more = $group->options()->create(['name' => 'More milk', 'price' => 10, 'is_available' => 1]);
        $this->cappuccino->modifierGroups()->attach($group);

        $this->send("/cp/inventory/recipes/{$this->cappuccino->id}", [
            'ingredients' => [['ingredient_id' => $this->milk->id, 'variant_id' => null, 'quantity' => 100]],
            'addons' => [
                ['addon' => "extra-{$shot->id}", 'ingredient_id' => $coffee->id, 'quantity' => 10],
                ['addon' => "option-{$more->id}", 'ingredient_id' => $this->milk->id, 'quantity' => 50],
            ],
        ], 'PUT')->assertRedirect();
        $this->send("/cp/inventory/recipes/{$this->cappuccino->id}/edit", [], 'GET')->assertOk()->assertSee('Extra shot')->assertSee('Milk: More milk');

        $order = $this->order([['id' => $shot->id], ['option_id' => $more->id]]);
        $this->assertEquals(480, (float) $coffee->fresh()->stock_quantity); // 2 cups x 10 gm
        $this->assertEquals(700, (float) $this->milk->fresh()->stock_quantity); // 2 cups x (100 + 50) ml

        app(OrderCancellation::class)->cancel($order, 'Customer left');
        $this->assertEquals(500, (float) $coffee->fresh()->stock_quantity);
        $this->assertEquals(1000, (float) $this->milk->fresh()->stock_quantity);
        $this->assertLedgerAddsUp($this->milk);
    }

    public function test_a_recipe_takes_only_its_own_sizes_and_add_ons(): void
    {
        $other = app(ItemRepository::class)->create(['name' => 'Tea', 'price' => 20, 'category_id' => $this->cappuccino->category_id, 'stock_quantity' => 5, 'is_available' => 1]);
        $sugar = ItemExtra::create(['item_id' => $other->id, 'name' => 'Sugar', 'price' => 0, 'is_available' => 1]);

        $this->send("/cp/inventory/recipes/{$this->cappuccino->id}", [
            'ingredients' => [['ingredient_id' => $this->milk->id, 'quantity' => 0]],
            'addons' => [['addon' => "extra-{$sugar->id}", 'ingredient_id' => $this->milk->id, 'quantity' => 1]],
        ], 'PUT')->assertStatus(422)->assertJsonValidationErrors(['ingredients.0.quantity', 'addons.0.addon']);

        $this->assertEquals(100, (float) ItemIngredient::where('item_id', $this->cappuccino->id)->value('quantity'), 'the old recipe stays');
    }

    public function test_low_stock_shows_on_the_dashboard_for_people_who_manage_stock(): void
    {
        $this->send('/cp/dashboard', [], 'GET')->assertOk()->assertDontSee('Low stock:');
        app(StockLedger::class)->wastage($this->milk, 850, 'Spilled');

        $this->send('/cp/dashboard', [], 'GET')->assertOk()->assertSee('Low stock:')->assertSee('Milk (150 ml)');
        $this->send('/cp/dashboard?tab=classic&range=30d', [], 'GET')->assertOk()->assertSee('Low stock:');
        $this->as('Accountant');
        $this->send('/cp/dashboard', [], 'GET')->assertOk()->assertDontSee('Low stock:');
    }

    private function order(array $extras = []): Order
    {
        return app(OrderRepository::class)->createOrder([
            'order_type' => 'Dine-in', 'table_number' => '3', 'payment_method' => 'Cash', 'payment_status' => 'Pending', 'source' => 'POS',
            'items' => [['item_id' => $this->cappuccino->id, 'quantity' => 2, 'extras' => $extras]],
        ])->fresh();
    }

    public function test_bar_wastage_goes_through_the_ledger(): void
    {
        $whisky = Ingredient::create(['name' => 'Whisky', 'unit' => 'btl', 'stock_quantity' => 0, 'min_stock_level' => 1, 'cost_per_unit' => 900, 'is_active' => 1, 'is_alcohol' => true, 'bottle_size_ml' => 750]);
        app(StockLedger::class)->open($whisky, 5);

        $this->send('/cp/bar/wastage', ['ingredient_id' => $whisky->id, 'type' => 'Breakage', 'measure_type' => 'bottle'])
            ->assertRedirect()->assertSessionHas('success');

        $this->assertEquals(4, (float) $whisky->fresh()->stock_quantity);
        $this->assertDatabaseHas('stock_movements', ['ingredient_id' => $whisky->id, 'quantity' => -1, 'reason' => 'Wastage', 'note' => 'Breakage']);
        $this->assertLedgerAddsUp($whisky);
    }

    public function test_history_page_shows_every_kind_and_the_totals_add_up(): void
    {
        $this->send("/cp/inventory/ingredients/{$this->milk->id}/stock-in", ['quantity' => 100, 'note' => 'Delivery'])->assertRedirect();
        $this->send("/cp/inventory/ingredients/{$this->milk->id}/wastage", ['quantity' => 30, 'note' => 'Spilled'])->assertRedirect();
        $this->send("/cp/inventory/ingredients/{$this->milk->id}/count", ['quantity' => 1050])->assertRedirect();

        $summary = $this->summary();
        $this->assertEquals(1000, $summary['opening']);
        $this->assertEquals(100, $summary['purchased']);
        $this->assertEquals(-30, $summary['wastage']);
        $this->assertEquals(-20, $summary['adjusted']);
        $this->assertEquals(1050, $summary['available']);
        $this->assertEquals(1050, (float) $this->milk->fresh()->stock_quantity);

        $page = $this->send("/cp/inventory/ingredients/{$this->milk->id}/history", [], 'GET')->assertOk();
        $page->assertSee('Milk')->assertSee('Delivery')->assertSee('Spilled')->assertSee('Stock in')->assertSee('Opening');
    }

    public function test_low_stock_is_listed_on_the_ingredient_page(): void
    {
        $this->send("/cp/inventory/ingredients/{$this->milk->id}/wastage", ['quantity' => 900, 'note' => 'Bottle dropped'])->assertRedirect();

        $this->send('/cp/inventory/ingredients', [], 'GET')->assertOk()
            ->assertSee('id="low-stock-alert"', false)
            ->assertSee('at or below the minimum level');
    }

    public function test_waiter_cannot_change_stock_or_see_history(): void
    {
        $this->as('Waiter');

        $this->send("/cp/inventory/ingredients/{$this->milk->id}/stock-in", ['quantity' => 5])->assertForbidden();
        $this->send("/cp/inventory/ingredients/{$this->milk->id}/wastage", ['quantity' => 5, 'note' => 'x'])->assertForbidden();
        $this->send("/cp/inventory/ingredients/{$this->milk->id}/count", ['quantity' => 5])->assertForbidden();
        $this->send("/cp/inventory/ingredients/{$this->milk->id}/history", [], 'GET')->assertForbidden();

        $this->assertEquals(1000, (float) $this->milk->fresh()->stock_quantity);
    }

    public function test_the_backfill_writes_the_history_that_came_before_the_ledger(): void
    {
        // Made the way it was before this step: stock set directly, a bar wastage, and no movements.
        $legacy = DB::table('ingredients')->insertGetId([
            'name' => 'Old Rum', 'unit' => 'btl', 'stock_quantity' => 3, 'min_stock_level' => 1, 'cost_per_unit' => 700,
            'is_active' => 1, 'is_alcohol' => 1, 'bottle_size_ml' => 750, 'created_at' => '2026-01-10 09:00:00', 'updated_at' => now(),
        ]);
        DB::table('bar_wastages')->insert([
            'ingredient_id' => $legacy, 'type' => 'Breakage', 'quantity' => 1, 'volume_ml' => 750, 'logged_by' => null,
            'notes' => null, 'created_at' => '2026-02-01 10:00:00', 'updated_at' => now(),
        ]);

        $migration = require base_path('database/migrations/2026_12_20_100000_add_note_and_opening_to_stock_movements.php');
        $migration->backfill();

        $rows = StockMovement::where('ingredient_id', $legacy)->orderBy('created_at')->orderBy('id')->get();
        $this->assertSame(['Opening', 'Wastage'], $rows->pluck('reason')->all());
        $this->assertEquals(4, $rows->first()->quantity); // 3 in stock + 1 broken before the history
        $this->assertEquals(3, (float) DB::table('ingredients')->where('id', $legacy)->value('stock_quantity'));
        $this->assertEquals(3, app(StockLedger::class)->summary(Ingredient::findOrFail($legacy))['available']);

        // Running it again changes nothing.
        $migration->backfill();
        $this->assertCount(2, StockMovement::where('ingredient_id', $legacy)->get());
    }
}
