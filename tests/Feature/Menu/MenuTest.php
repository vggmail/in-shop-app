<?php

namespace Tests\Feature\Menu;

use App\Models\Category;
use App\Models\Ingredient;
use App\Models\Item;
use App\Models\ItemExtra;
use App\Models\ItemIngredient;
use App\Models\ItemVariant;
use App\Models\Order;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Repositories\ItemRepository;
use App\Repositories\OrderRepository;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;
use Tests\Unit\Menu\ServingHoursTest;

/**
 * Step 2.1: editing the menu never damages old orders or recipes, and
 * customers only see (and can only order) what is really on the menu.
 */
class MenuTest extends TestCase
{
    use InteractsWithTenancy;

    private Tenant $cafe;
    private Category $category;
    private Item $item;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Mail::fake();
        $this->cafe = $this->createTenant('cafea');
        $this->actingAsTenant($this->cafe);
        \App\Authorization\RolePermissionSync::run();

        $this->category = Category::create(['name' => 'Pizza', 'is_active' => 1]);
        $this->item = app(ItemRepository::class)->create([
            'category_id' => $this->category->id, 'name' => 'Farmhouse', 'price' => 100, 'default_size' => 'Regular',
            'stock_quantity' => 50, 'is_available' => 1,
            'variants' => [['name' => 'Medium', 'price' => 150], ['name' => 'Large', 'price' => 200]],
            'extras' => [['name' => 'Cheese', 'price' => 20], ['name' => 'Olives', 'price' => 15]],
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function admin(): User
    {
        return User::create([
            'name' => 'Admin', 'email' => 'admin@cafea.test', 'password' => 'secret-pass',
            'role_id' => Role::where('name', 'Admin')->value('id'),
        ]);
    }

    private function variant(string $name): ItemVariant
    {
        return $this->item->variants()->where('name', $name)->firstOrFail();
    }

    private function extra(string $name): ItemExtra
    {
        return $this->item->extras()->where('name', $name)->firstOrFail();
    }

    private function order(array $line = [], array $data = []): Order
    {
        return app(OrderRepository::class)->createOrder(array_merge([
            'order_type' => 'Takeaway', 'payment_method' => 'Cash', 'source' => 'POS',
            'total_amount' => 220, 'grand_total' => 220,
            'items' => [array_merge(['item_id' => $this->item->id, 'quantity' => 1, 'price' => 220, 'total' => 220], $line)],
        ], $data));
    }

    private function orderLargeWithCheese(): Order
    {
        return $this->order([
            'variant_id' => $this->variant('Large')->id,
            'extras' => [['id' => $this->extra('Cheese')->id, 'price' => 20]],
        ]);
    }

    public function test_editing_an_item_keeps_the_same_variants_and_extras(): void
    {
        $large = $this->variant('Large');
        $cheese = $this->extra('Cheese');

        app(ItemRepository::class)->update($this->item->id, [
            'variants' => [['id' => $large->id, 'name' => 'XL', 'price' => 250], ['name' => 'medium', 'price' => 160]],
            'extras' => [['name' => 'Cheese', 'price' => 25], ['name' => 'Paneer', 'price' => 30]],
        ]);

        $this->assertSame(['XL', 'medium'], $this->item->variants()->pluck('name')->all(), 'saved in the submitted order');
        $this->assertSame($large->id, $this->variant('XL')->id, 'renamed, not replaced');
        $this->assertEquals(25, $cheese->fresh()->price, 'a form without ids matches by name');
        $this->assertSoftDeleted('item_extras', ['item_id' => $this->item->id, 'name' => 'Olives']);
    }

    public function test_swapping_two_names_does_not_mix_up_the_records(): void
    {
        $medium = $this->variant('Medium');
        $large = $this->variant('Large');

        app(ItemRepository::class)->update($this->item->id, ['variants' => [
            ['id' => $medium->id, 'name' => 'Large', 'price' => 200],
            ['id' => $large->id, 'name' => 'Medium', 'price' => 150],
        ]]);

        $this->assertSame('Large', $medium->fresh()->name);
        $this->assertSame('Medium', $large->fresh()->name);
        $this->assertSame(2, $this->item->variants()->count());
    }

    public function test_old_orders_and_recipes_survive_menu_changes(): void
    {
        $large = $this->variant('Large');
        $flour = Ingredient::create(['name' => 'Flour', 'unit' => 'gm', 'stock_quantity' => 1000]);
        ItemIngredient::create(['item_id' => $this->item->id, 'variant_id' => $large->id, 'ingredient_id' => $flour->id, 'quantity' => 200]);
        $order = $this->orderLargeWithCheese();

        app(ItemRepository::class)->update($this->item->id, [
            'name' => 'Garden Pizza', 'variants' => [['name' => 'Medium', 'price' => 150]], 'extras' => [],
        ]);

        $line = app(OrderRepository::class)->find($order->id)->items->first();
        $this->assertSame('Farmhouse', $line->display_name);
        $this->assertSame('Large', $line->display_variant);
        $this->assertNull($line->display_size);
        $this->assertSame('Cheese', $line->extra_names);
        $this->assertSame($large->id, $line->item_variant_id);
        $this->assertSame(1, ItemIngredient::where('variant_id', $large->id)->count());
    }

    public function test_bills_and_kitchen_show_the_names_as_sold(): void
    {
        $order = $this->orderLargeWithCheese();
        app(ItemRepository::class)->update($this->item->id, ['name' => 'Renamed', 'variants' => [], 'extras' => []]);
        $this->actingAs($this->admin());

        foreach (["/cp/orders/{$order->id}", '/cp/kds'] as $page) {
            $this->get($this->tenantUrl($this->cafe, $page))->assertOk()
                ->assertSee('Farmhouse')->assertSee('Large')->assertSee('Cheese')->assertDontSee('Renamed');
        }
    }

    public function test_item_form_can_remove_the_last_variant_but_other_updates_leave_them(): void
    {
        $this->actingAs($this->admin());
        $url = $this->tenantUrl($this->cafe, '/cp/items/'.$this->item->id);
        $base = ['name' => 'Farmhouse', 'category_id' => $this->category->id, 'price' => 100];

        $this->put($url, $base)->assertSessionHasNoErrors();
        $this->actingAsTenant($this->cafe);
        $this->assertSame(2, $this->item->variants()->count());

        $this->put($url, $base + ['options_submitted' => 1])->assertSessionHasNoErrors();
        $this->actingAsTenant($this->cafe);
        $this->assertSame(0, $this->item->variants()->count());
        $this->assertSame(0, $this->item->extras()->count());
    }

    public function test_edit_button_works_for_names_with_quotes(): void
    {
        $this->item->update(['name' => 'Chef\'s "Special"']);

        $html = $this->actingAs($this->admin())->get($this->tenantUrl($this->cafe, '/cp/items'))->assertOk()->getContent();

        $this->assertStringContainsString('onclick="editItem('.$this->item->id.')"', $html);
        $this->assertSame(1, preg_match("/items: JSON\.parse\('(.*?)'\) \};/s", $html, $m));
        $forms = json_decode(json_decode('"'.$m[1].'"'), true); // as the browser reads it
        $this->assertSame('Chef\'s "Special"', $forms[$this->item->id]['name']);
        $this->assertSame(['Medium', 'Large'], array_column($forms[$this->item->id]['variants'], 'name'));
    }

    public function test_storefront_hides_disabled_categories_including_their_subcategories(): void
    {
        $child = Category::create(['name' => 'Thin Crust', 'is_active' => 1, 'parent_id' => $this->category->id]);
        Item::create(['category_id' => $child->id, 'name' => 'Margherita', 'price' => 90, 'stock_quantity' => 5, 'is_available' => 1]);
        $home = $this->tenantUrl($this->cafe, '/');

        $this->get($home)->assertOk()->assertSee('Farmhouse')->assertSee('Margherita');

        $this->actingAsTenant($this->cafe);
        $this->category->update(['is_active' => 0]);

        $this->get($home)->assertOk()->assertDontSee('Farmhouse')->assertDontSee('Margherita')->assertDontSee('Thin Crust');
    }

    public function test_serving_hours_are_the_same_in_sql_as_in_php(): void
    {
        foreach (ServingHoursTest::windows() as $case => [$from, $until, $at, $served]) {
            $time = Carbon::parse("2026-12-18 $at");
            foreach ([$this->item, $this->category] as $model) {
                $model->update(['available_from' => $from, 'available_until' => $until]);
                $this->assertSame($served, Item::onMenu($time)->exists(), "$case (sql)");
                $this->assertSame($served, $this->item->fresh()->isOnMenu($time), "$case (php)");
                $model->update(['available_from' => null, 'available_until' => null]);
            }
        }
    }

    public function test_a_subcategory_follows_the_hours_of_its_parent(): void
    {
        $this->category->update(['available_from' => '08:00', 'available_until' => '11:00']);
        $child = Category::create(['name' => 'Eggs', 'is_active' => 1, 'parent_id' => $this->category->id]);

        $this->assertTrue(Category::onMenu(Carbon::parse('09:00'))->whereKey($child->id)->exists());
        $this->assertFalse(Category::onMenu(Carbon::parse('12:00'))->whereKey($child->id)->exists());
    }

    public function test_storefront_cannot_order_what_is_off_the_menu(): void
    {
        $this->category->update(['is_active' => 0]);

        $this->postJson($this->tenantUrl($this->cafe, '/place-order'), [
            'order_type' => 'Takeaway', 'payment_method' => 'Cash', 'total_amount' => 100, 'grand_total' => 100,
            'items' => [['item_id' => $this->item->id, 'quantity' => 1, 'price' => 100, 'total' => 100]],
        ])->assertJsonPath('status', false);

        $this->actingAsTenant($this->cafe);
        $this->assertSame(0, Order::count());
        $this->assertEquals(50, $this->item->fresh()->stock_quantity);
    }

    public function test_a_removed_size_left_in_a_cart_is_refused(): void
    {
        $large = $this->variant('Large');
        $large->delete();

        try {
            $this->order(['variant_id' => $large->id]);
            $this->fail('The order should have been refused.');
        } catch (\Exception $e) {
            $this->assertStringContainsString('no longer available', $e->getMessage());
        }
        $this->assertSame(0, Order::count());
    }

    public function test_reorder_keeps_the_size_and_extras(): void
    {
        $customer = \App\Models\Customer::create(['name' => 'Asha', 'phone' => '9876543210']);
        $order = $this->orderLargeWithCheese();
        $order->update(['customer_id' => $customer->id]);
        $large = $this->variant('Large')->id;
        $cheese = $this->extra('Cheese')->id;

        $this->withSession(['customer_id' => $customer->id])
            ->get($this->tenantUrl($this->cafe, '/customer/reorder/'.$order->order_number));

        $cart = json_decode(session('reorder_cart'), true);
        $this->assertSame($large, $cart[0]['variant_id']);
        $this->assertSame($cheese, $cart[0]['extras'][0]['id']);
        $this->assertSame('Cheese', $cart[0]['extras'][0]['name']);
    }
}
