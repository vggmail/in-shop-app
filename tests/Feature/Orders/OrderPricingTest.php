<?php

namespace Tests\Feature\Orders;

use App\Authorization\RolePermissionSync;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\Item;
use App\Models\ModifierGroup;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentGateway;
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

/** Step 3.1: the server decides what an order costs and what a customer may send. */
class OrderPricingTest extends TestCase
{
    use InteractsWithTenancy;

    private Tenant $cafe;
    private Item $pizza;
    private Item $cola;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Mail::fake();
        $this->cafe = $this->createTenant('cafea', ['cash_enabled' => true, 'online_enabled' => true, 'dine_in_enabled' => true, 'takeaway_enabled' => true, 'home_delivery_enabled' => true]);
        $this->actingAsTenant($this->cafe);
        RolePermissionSync::run();
        $category = Category::create(['name' => 'Food', 'is_active' => 1]);
        $make = fn (array $a) => app(ItemRepository::class)->create($a + ['category_id' => $category->id, 'stock_quantity' => 20, 'is_available' => 1])->fresh(['variants', 'extras']);
        $this->pizza = $make(['name' => 'Pizza', 'price' => 100, 'variants' => [['name' => 'Large', 'price' => 180]], 'extras' => [['name' => 'Cheese', 'price' => 20.5]]]);
        $this->cola = $make(['name' => 'Cola', 'price' => 33.33]);
        $user = User::create(['name' => 'Cashier', 'email' => 'c@cafea.test', 'password' => 'secret-pass', 'role_id' => Role::where('name', 'Cashier')->value('id')]);
        $this->actingAs($user);
        Shift::create(['user_id' => $user->id, 'opening_balance' => 0, 'status' => 'Open', 'opened_at' => now()]);
    }

    private function send(string $path, array $items, float|string|null $total, array $more = []): TestResponse
    {
        $response = $this->postJson($this->tenantUrl($this->cafe, $path), $more + [
            'order_type' => 'Takeaway', 'payment_method' => 'Cash', 'items' => $items, 'total_amount' => $total, 'grand_total' => $total,
        ]);
        $this->actingAsTenant($this->cafe);

        return $response;
    }

    private function pos(array $items, float|string|null $total, array $more = []): TestResponse
    {
        return $this->send('/cp/pos/store', $items, $total, $more);
    }

    private function online(array $items, float|string|null $total, array $more = []): TestResponse
    {
        return $this->send('/place-order', $items, $total, $more);
    }

    private function line(Item $item, int $quantity = 1, array $more = []): array
    {
        return $more + ['item_id' => $item->id, 'quantity' => $quantity];
    }

    // --- Prices -----------------------------------------------------------------

    public function test_the_order_is_priced_from_the_menu(): void
    {
        $large = $this->pizza->variants[0]->id;
        $cheese = [['id' => $this->pizza->extras[0]->id, 'price' => 0]];
        $items = [
            $this->line($this->pizza, 2, ['variant_id' => $large, 'extras' => $cheese, 'price' => 1, 'total' => 1]), // lies about its price
            $this->line($this->cola, 3),
        ];

        // Counter: Large 180 + 20.50 = 200.50; 2 x 200.50 + 3 x 33.33
        $this->pos($items, 500.99)->assertOk();
        $order = Order::latest('id')->with('items.extras')->first();
        $this->assertEquals([500.99, 0, 500.99], [$order->total_amount, $order->discount_amount, $order->grand_total]);
        $this->assertEquals([[200.5, 401], [33.33, 99.99]], $order->items->map(fn ($i) => [(float) $i->price, (float) $i->total])->all());
        $this->assertEquals(20.5, $order->items[0]->extras[0]->price);
        $this->assertEquals(500.99, Payment::where('order_id', $order->id)->value('amount'));

        // Online menu: shows a size on top of the item, 100 + 180 + 20.50
        $this->online([$items[0]], 601)->assertOk();
        $this->assertEquals(601, Order::latest('id')->value('grand_total'));
    }

    public function test_a_tampered_total_orders_nothing(): void
    {
        foreach (['/place-order', '/cp/pos/store'] as $path) {
            $this->send($path, [$this->line($this->pizza, 1, ['price' => 1, 'total' => 1])], 1)
                ->assertStatus(422)->assertJson(['status' => false, 'code' => 'price_changed', 'data' => ['total' => 100, 'lines' => [['price' => 100, 'total' => 100]]]]);
            $this->send($path, [$this->line($this->pizza)], 99)->assertStatus(422);
            $this->send($path, [$this->line($this->pizza)], 101)->assertStatus(422); // nor too much
            $this->send($path, [$this->line($this->pizza)], null)->assertStatus(422)->assertJsonValidationErrors('grand_total');
        }
        $this->assertSame([0, 0], [Order::count(), Payment::count()]);
        $this->assertEquals(20, $this->pizza->fresh()->stock_quantity);
    }

    public function test_after_a_price_change_the_same_checkout_works_with_the_new_price(): void
    {
        $key = ['idempotency_key' => 'checkout-key-001'];
        $this->pizza->update(['price' => 120]); // while the cart was open
        $quote = $this->online([$this->line($this->pizza, 2)], 200, $key)->assertStatus(422)->json();
        $this->assertStringContainsString('240.00', $quote['message']);

        $number = $this->online([$this->line($this->pizza, 2)], $quote['data']['total'], $key)->assertOk()->json('order_number');
        $this->assertEquals(240, Order::where('order_number', $number)->value('grand_total'));

        // A retry of a placed order returns it, even when the price changed after it
        $this->pizza->update(['price' => 500]);
        $this->online([$this->line($this->pizza, 2)], 240, $key)->assertOk()->assertJson(['order_number' => $number]);
        $this->assertSame(1, Order::count());
    }

    public function test_odd_quantities_are_refused(): void
    {
        foreach ([0, -2, 1.5, '2 OR 1', 1000, null] as $quantity) {
            $this->online([['item_id' => $this->cola->id, 'quantity' => $quantity]], 33.33)->assertStatus(422);
        }
        $this->online([], 0)->assertStatus(422);
        $this->assertSame(0, Order::count());
    }

    public function test_lines_of_the_same_item_share_its_stock(): void
    {
        $this->cola->update(['stock_quantity' => 5]);
        $this->pos([$this->line($this->cola, 3), $this->line($this->cola, 3)], 199.98)->assertStatus(422)->assertSee('out of stock');
        $this->assertEquals(5, $this->cola->fresh()->stock_quantity);
        $this->pos([$this->line($this->cola, 3), $this->line($this->cola, 2)], 166.65)->assertOk();
        $this->assertEquals(0, $this->cola->fresh()->stock_quantity);
    }

    public function test_add_on_groups_are_part_of_the_price(): void
    {
        $group = ModifierGroup::create(['name' => 'Crust', 'min_select' => 1, 'max_select' => 1]);
        $thin = $group->options()->create(['name' => 'Thin', 'price' => 15]);
        $group->items()->sync([$this->pizza->id]);
        $extras = ['extras' => [['id' => null, 'option_id' => $thin->id]]];

        $this->pos([$this->line($this->pizza, 1, $extras)], 100)->assertStatus(422)->assertJsonPath('data.total', 115);
        $this->pos([$this->line($this->pizza, 1, $extras)], 115)->assertOk();
    }

    // --- Discounts --------------------------------------------------------------

    public function test_a_coupon_is_worked_out_by_the_server(): void
    {
        $coupon = Coupon::create(['code' => 'TEN', 'discount_percentage' => 10, 'min_bill_amount' => 150, 'coupon_type' => 'Internal']);
        $two = [$this->line($this->pizza, 2)];

        $this->pos($two, 180, ['coupon_id' => $coupon->id])->assertOk();
        $order = Order::latest('id')->first();
        $this->assertEquals([200, 20, 180, $coupon->id], [$order->total_amount, $order->discount_amount, $order->grand_total, $order->coupon_id]);

        $this->pos($two, 100, ['coupon_id' => $coupon->id, 'discount_amount' => 100])->assertStatus(422)->assertJsonPath('data.discount', 20);
        $this->pos($two, 150, ['discount_amount' => 50])->assertStatus(422); // a discount without a coupon
        $this->pos([$this->line($this->pizza)], 90, ['coupon_id' => $coupon->id])->assertStatus(422)->assertSee('Minimum bill');

        $coupon->update(['expiry_date' => now()->subDay()->toDateString()]);
        $this->pos($two, 180, ['coupon_id' => $coupon->id])->assertStatus(422)->assertSee('expired');
        $coupon->forceFill(['expiry_date' => null, 'status' => 0])->save();
        $this->pos($two, 180, ['coupon_id' => $coupon->id])->assertStatus(422)->assertSee('inactive');
        $this->assertSame(1, Order::count());
    }

    public function test_the_coupon_check_of_the_pos_screen_uses_the_same_rules(): void
    {
        Coupon::create(['code' => 'TEN', 'discount_percentage' => 10, 'min_bill_amount' => 150, 'coupon_type' => 'Internal']);
        $check = fn (array $d) => $this->send('/cp/coupons/check', [], 0, $d);
        $check(['code' => 'TEN', 'total' => 200])->assertJson(['status' => true]);
        $check(['code' => 'TEN', 'total' => 100])->assertJson(['status' => false, 'msg' => 'Minimum bill amount required: ₹150.00']);
        $check(['code' => 'NOPE', 'total' => 100])->assertJson(['status' => false]);
    }

    // --- What a customer may send -------------------------------------------------

    public function test_a_customer_cannot_choose_source_status_discount_or_customer(): void
    {
        PaymentGateway::create(['tenant_id' => $this->cafe->id, 'gateway_name' => 'PayU', 'is_active' => 1, 'settings' => ['key' => 'k', 'salt' => 's']]);
        $victim = Customer::create(['name' => 'Asha', 'phone' => '9876543210']);
        $coupon = Coupon::create(['code' => 'STAFF', 'discount_percentage' => 90, 'min_bill_amount' => 0, 'coupon_type' => 'Internal']);
        $tricks = ['source' => 'POS', 'status' => 'Completed', 'payment_status' => 'Paid', 'customer_id' => $victim->id, 'payment_method' => 'PayU'];

        $this->online([$this->line($this->pizza)], 100, $tricks)->assertOk();
        $order = Order::latest('id')->first();
        $this->assertSame(['Online', 'Pending Payment', 'Pending', null], [$order->source, $order->status, $order->payment_status, $order->customer_id]);

        $this->online([$this->line($this->pizza)], 10, ['coupon_id' => $coupon->id, 'discount_amount' => 90])->assertStatus(422);
        $this->assertSame(1, Order::count());
    }

    public function test_the_cafe_settings_decide_order_type_and_payment(): void
    {
        $this->cafe->update(['home_delivery_enabled' => false]);
        $line = [$this->line($this->pizza)];
        $this->online($line, 100, ['order_type' => 'Home Delivery', 'street_address' => 'MG Road'])->assertJsonValidationErrors('order_type');
        // No payment gateway: refused before anything is ordered
        $this->online($line, 100, ['payment_method' => 'PayU'])->assertJsonValidationErrors('payment_method');
        $this->assertSame(0, Order::count());
        $this->assertEquals(20, $this->pizza->fresh()->stock_quantity);

        $this->cafe->update(['home_delivery_enabled' => true]);
        $this->online($line, 100, ['order_type' => 'Home Delivery'])->assertJsonValidationErrors('street_address');
        $this->online($line, 100, ['order_type' => 'Home Delivery', 'street_address' => 'MG Road', 'delivery_address' => 'MG Road, Delhi'])->assertOk();

        $page = $this->get($this->tenantUrl($this->cafe, '/'))->assertOk()->getContent();
        $this->assertStringContainsString('id="p-cash"', $page);
        $this->assertStringNotContainsString('id="p-payu"', $page, 'a method that cannot work is not offered');
    }

    public function test_a_typed_phone_number_does_not_change_that_customer(): void
    {
        $asha = Customer::create(['name' => 'Asha', 'phone' => '9876543210']);
        $this->pos([$this->line($this->cola)], 33.33, ['customer_phone' => '9876543210'])->assertOk();
        $this->assertSame('Asha', $asha->fresh()->name);
        $this->assertSame($asha->id, Order::latest('id')->value('customer_id'));

        $this->online([$this->line($this->cola)], 33.33, ['customer_phone' => '9876543210', 'customer_name' => 'Hacker', 'save_address' => 1, 'street_address' => 'Elsewhere'])->assertOk();
        $this->assertSame('Asha', $asha->fresh()->name);
        $this->assertSame(0, CustomerAddress::count());

        $this->pos([$this->line($this->cola)], 33.33, ['customer_phone' => '9000000001', 'customer_name' => 'Ravi'])->assertOk();
        $this->assertSame('Ravi', Customer::where('phone', '9000000001')->value('name'));
    }
}
