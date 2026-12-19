<?php

namespace Tests\Feature\Menu;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Item;
use App\Models\ModifierGroup;
use App\Models\ModifierOption;
use App\Models\Order;
use App\Models\OrderItemExtra;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Tenant;
use App\Models\User;
use App\Repositories\ItemRepository;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/** Step 2.3: add-on groups shared by several items, with rules the server enforces. */
class ModifierGroupTest extends TestCase
{
    use InteractsWithTenancy;

    private Tenant $cafe;
    private Category $category;
    private Item $latte;
    private ModifierGroup $milk;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Mail::fake();
        $this->cafe = $this->createTenant('cafea');
        $this->actingAsTenant($this->cafe);
        \App\Authorization\RolePermissionSync::run();

        $this->category = Category::create(['name' => 'Coffee', 'is_active' => 1]);
        $this->latte = app(ItemRepository::class)->create([
            'category_id' => $this->category->id, 'name' => 'Latte', 'price' => 100, 'stock_quantity' => 50, 'is_available' => 1,
            'extras' => [['name' => 'Cinnamon', 'price' => 10]],
        ]);
        $this->milk = $this->group('Milk', 1, 1, ['Regular Milk' => 0, 'Oat Milk' => 40], [$this->latte->id]);
        $this->actingAs($this->user('Admin'));
        Shift::create(['user_id' => auth()->id(), 'opening_balance' => 0, 'status' => 'Open', 'opened_at' => now()]);
    }

    private function group(string $name, int $min, ?int $max, array $options, array $items = []): ModifierGroup
    {
        $group = ModifierGroup::create(['name' => $name, 'min_select' => $min, 'max_select' => $max]);
        foreach ($options as $option => $price) {
            $group->options()->create(['name' => $option, 'price' => $price]);
        }
        $group->items()->sync($items);

        return $group;
    }

    private function user(string $role): User
    {
        return User::create([
            'name' => $role, 'email' => strtolower($role).'@cafea.test', 'password' => 'secret-pass',
            'role_id' => Role::where('name', $role)->value('id'),
        ]);
    }

    private function api(string $method, string $path, array $data = []): TestResponse
    {
        $response = $this->json($method, $this->tenantUrl($this->cafe, $path), $data);
        $this->actingAsTenant($this->cafe);

        return $response;
    }

    private function option(string $name): int
    {
        return ModifierOption::where('name', $name)->value('id');
    }

    private function cart(array $extras, int $total = 140): array
    {
        return [
            'order_type' => 'Takeaway', 'payment_method' => 'Cash', 'total_amount' => $total, 'grand_total' => $total,
            'items' => [['item_id' => $this->latte->id, 'quantity' => 1, 'price' => 140, 'total' => 140, 'extras' => $extras]],
        ];
    }

    // --- Managing groups ------------------------------------------------------

    public function test_a_group_is_created_edited_and_deleted(): void
    {
        $this->api('POST', '/cp/modifier-groups', [
            'name' => 'Toppings', 'min_select' => 0, 'max_select' => 2, 'item_ids' => [$this->latte->id],
            'options' => [['name' => 'Cream', 'price' => 20], ['name' => '', 'price' => ''], ['name' => 'Caramel', 'price' => 15, 'is_available' => '0']],
        ])->assertOk();
        $group = ModifierGroup::where('name', 'Toppings')->firstOrFail();
        $this->assertSame(['Cream' => true, 'Caramel' => false], $group->options->pluck('is_available', 'name')->all());
        $this->assertSame(['Latte'], $group->items->pluck('name')->all());
        $cream = $group->options[0]->id;

        $this->api('PUT', "/cp/modifier-groups/{$group->id}", [
            'name' => 'Extras', 'min_select' => 0, 'max_select' => null, 'options' => [['id' => $cream, 'name' => 'Whipped Cream', 'price' => 25]],
        ])->assertOk();
        $group = $group->fresh();
        $this->assertSame([$cream => 'Whipped Cream'], $group->options->pluck('name', 'id')->all());
        $this->assertNull($group->max_select);
        $this->assertCount(0, $group->items, 'no ticked item means it is used nowhere');

        $this->api('DELETE', "/cp/modifier-groups/{$this->milk->id}")->assertRedirect();
        $this->assertCount(0, $this->latte->fresh()->modifierGroups);
    }

    public function test_impossible_rules_are_refused(): void
    {
        $base = ['name' => 'X', 'min_select' => 0, 'options' => [['name' => 'A'], ['name' => 'B']]];
        $post = fn (array $change) => $this->api('POST', '/cp/modifier-groups', $change + $base)->assertStatus(422);

        $post(['min_select' => 3])->assertJsonValidationErrors('min_select');
        $post(['min_select' => 2, 'max_select' => 1])->assertJsonValidationErrors('max_select');
        $post(['options' => []])->assertJsonValidationErrors('options');
        $post(['options' => [['name' => 'A'], ['name' => 'a']]])->assertJsonValidationErrors('options.0.name');
        $post(['options' => [['name' => '', 'price' => 5]]])->assertJsonValidationErrors('options.0.name');
    }

    public function test_groups_are_chosen_in_the_item_form(): void
    {
        $toppings = $this->group('Toppings', 0, 3, ['Cream' => 20]);
        $form = ['name' => 'Latte', 'category_id' => $this->category->id, 'price' => 100, 'options_submitted' => 1];
        $names = fn () => $this->latte->fresh()->modifierGroups->pluck('name')->all();

        $this->api('PUT', "/cp/items/{$this->latte->id}", $form + ['modifier_group_ids' => [$toppings->id, $this->milk->id]])->assertOk();
        $this->assertSame(['Milk', 'Toppings'], $names(), 'in the order of the groups');

        $this->api('POST', '/cp/modifier-groups/reorder', ['ids' => [$toppings->id, $this->milk->id]])->assertOk();
        $this->assertSame(['Toppings', 'Milk'], $names());

        $this->api('PUT', "/cp/items/{$this->latte->id}", $form + ['modifier_group_ids' => [999999]])->assertStatus(422);
        $this->api('PUT', "/cp/items/{$this->latte->id}", $form)->assertOk();
        $this->assertSame([], $names());
    }

    public function test_the_page_needs_the_menu_permission(): void
    {
        $this->get($this->tenantUrl($this->cafe, '/cp/modifier-groups'))->assertOk()
            ->assertSee('Oat Milk')->assertSee('Choose 1')->assertSee('Add-on Groups');

        $this->actingAsTenant($this->cafe);
        $this->actingAs($this->user('Cashier'));
        $this->api('GET', '/cp/modifier-groups')->assertForbidden();
        $this->api('POST', '/cp/modifier-groups')->assertForbidden();
    }

    public function test_a_duplicated_item_has_the_same_groups(): void
    {
        $this->api('POST', "/cp/items/{$this->latte->id}/duplicate")->assertOk();

        $this->assertSame(['Milk'], Item::where('name', 'Latte (Copy)')->first()->modifierGroups->pluck('name')->all());
    }

    // --- Ordering -------------------------------------------------------------

    public function test_order_screens_get_the_groups_without_sold_out_options(): void
    {
        $this->milk->options()->where('name', 'Oat Milk')->update(['is_available' => false]);

        foreach (['/', '/cp/pos', '/cp/pos/express'] as $screen) {
            $html = $this->get($this->tenantUrl($this->cafe, $screen))->assertOk()->getContent();
            preg_match("/itemModifiers = JSON\\.parse\\('(.*?)'\\);/s", $html, $m);
            $groups = json_decode(json_decode('"'.($m[1] ?? '').'"'), true)[$this->latte->id]; // as the browser reads it

            $this->assertSame(['Milk', 1, 1], [$groups[0]['name'], $groups[0]['min'], $groups[0]['max']], $screen);
            $this->assertSame(['Regular Milk'], array_column($groups[0]['options'], 'name'), $screen);
        }
    }

    public function test_pos_order_records_add_ons_and_extras_with_the_menu_price(): void
    {
        $cinnamon = $this->latte->extras()->value('id');

        $this->api('POST', '/cp/pos/store', $this->cart([
            ['id' => null, 'option_id' => $this->option('Oat Milk'), 'price' => 1], ['id' => (string) $cinnamon, 'option_id' => null, 'price' => 10],
        ], 150))->assertOk()->assertJsonPath('status', true);

        $lines = OrderItemExtra::all();
        $this->assertEqualsCanonicalizing(['Cinnamon', 'Oat Milk'], $lines->pluck('display_name')->all());
        $this->assertEquals(40, $lines->firstWhere('name', 'Oat Milk')->price, 'not the price the browser sent');
        $this->assertNull($lines->firstWhere('name', 'Oat Milk')->item_extra_id);
        $this->assertEquals($cinnamon, $lines->firstWhere('name', 'Cinnamon')->item_extra_id);

        $order = Order::first();
        foreach (["/cp/orders/{$order->id}", '/cp/kds'] as $page) {
            $this->get($this->tenantUrl($this->cafe, $page))->assertOk()->assertSee('Oat Milk');
        }
    }

    public function test_the_server_enforces_the_rules(): void
    {
        $cake = $this->group('Cake', 0, null, ['Brownie' => 80]); // a group of another item
        $oat = $this->option('Oat Milk');
        $regular = $this->option('Regular Milk');
        $tries = [
            'nothing chosen' => [],
            'two instead of one' => [['option_id' => $oat], ['option_id' => $regular]],
            'same option twice' => [['option_id' => $oat], ['option_id' => $oat]],
            'option of another item' => [['option_id' => $oat], ['option_id' => $cake->options[0]->id]],
        ];

        foreach ($tries as $case => $extras) {
            foreach (['/place-order', '/cp/pos/store'] as $url) {
                $response = $this->api('POST', $url, $this->cart($extras));
                $this->assertNotTrue($response->json('status'), "$case $url");
                $this->assertStringContainsString('Latte', (string) $response->json('message'), "$case $url");
            }
        }
        $this->assertSame(0, Order::count());
        $this->assertEquals(50, $this->latte->fresh()->stock_quantity);

        $this->assertTrue($this->api('POST', '/place-order', $this->cart([['option_id' => $oat, 'price' => 40]]))->json('status'));
    }

    public function test_a_sold_out_option_cannot_be_ordered_but_the_item_can(): void
    {
        $oat = $this->option('Oat Milk');
        $this->milk->options()->update(['is_available' => false]);

        $this->assertFalse($this->api('POST', '/place-order', $this->cart([['option_id' => $oat]]))->json('status'));
        $this->assertTrue($this->api('POST', '/place-order', $this->cart([], 100))->json('status'));
    }

    public function test_old_orders_keep_their_add_ons_and_can_be_reordered(): void
    {
        $customer = Customer::create(['name' => 'Asha', 'phone' => '9876543210']);
        $oat = $this->option('Oat Milk');
        $this->api('POST', '/cp/pos/store', $this->cart([['option_id' => $oat]]) + ['customer_id' => $customer->id])->assertJsonPath('status', true);
        $order = Order::first();

        $this->withSession(['customer_id' => $customer->id])->get($this->tenantUrl($this->cafe, '/customer/reorder/'.$order->order_number));
        $this->assertEquals($oat, json_decode(session('reorder_cart'), true)[0]['extras'][0]['option_id']);

        $this->actingAsTenant($this->cafe);
        $this->milk->options()->where('name', 'Oat Milk')->update(['name' => 'Renamed']);
        $this->milk->delete();
        $this->assertSame('Oat Milk', OrderItemExtra::first()->display_name);
    }

    public function test_the_same_key_with_another_add_on_is_a_different_order(): void
    {
        $send = fn (string $milk) => $this->api('POST', '/place-order', $this->cart([['option_id' => $this->option($milk)]]) + ['idempotency_key' => 'cart-key-12345']);

        $this->assertTrue($send('Oat Milk')->json('status'));
        $this->assertTrue($send('Oat Milk')->json('status'));
        $send('Regular Milk')->assertStatus(409);
        $this->assertSame(1, Order::count());
    }
}
