<?php

namespace Tests\Feature\Orders;

use App\Authorization\RolePermissionSync;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\Item;
use App\Models\ItemIngredient;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\Payment;
use App\Models\PaymentGateway;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Tenant;
use App\Models\User;
use App\Repositories\ItemRepository;
use App\Services\Orders\OrderEditor;
use App\Services\Orders\OrderWorkflow;
use App\Services\Payments\OrderPaymentRecorder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/** Step 3.3: a customer sees only their own order and may change or cancel it for 60 seconds. */
class CustomerOrderTest extends TestCase
{
    use InteractsWithTenancy;

    private Tenant $cafe;
    private Item $burger;
    private Item $tea;
    private Ingredient $bun;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['*' => Http::response(['status' => 1, 'msg' => 'Refund Request Queued', 'request_id' => 'R1'])]);
        Mail::fake();
        $this->cafe = $this->createTenant('cafea', ['name' => 'Cafe Alpha', 'upi_id' => 'alpha@okbank', 'cash_enabled' => true, 'online_enabled' => true, 'dine_in_enabled' => true, 'takeaway_enabled' => true]);
        $this->actingAsTenant($this->cafe);
        RolePermissionSync::run();
        PaymentGateway::create(['tenant_id' => $this->cafe->id, 'gateway_name' => 'PayU', 'is_active' => 1, 'settings' => ['key' => 'k', 'salt' => 's']]);
        $food = Category::create(['name' => 'Food', 'is_active' => 1])->id;
        $this->burger = app(ItemRepository::class)->create(['name' => 'Burger', 'price' => 50, 'category_id' => $food, 'stock_quantity' => 20, 'is_available' => 1]);
        $this->tea = app(ItemRepository::class)->create(['name' => 'Tea', 'price' => 20, 'category_id' => $food, 'stock_quantity' => 20, 'is_available' => 1]);
        $this->bun = Ingredient::create(['name' => 'Bun', 'unit' => 'pcs', 'stock_quantity' => 100, 'cost_per_unit' => 5]);
        ItemIngredient::create(['item_id' => $this->burger->id, 'ingredient_id' => $this->bun->id, 'quantity' => 1.5]);
    }

    private function send(string $path, array $data = [], string $method = 'POST'): TestResponse
    {
        $response = $this->json($method, $this->tenantUrl($this->cafe, $path), $data);
        $this->actingAsTenant($this->cafe);

        return $response;
    }

    private function open(string $path): TestResponse
    {
        $response = $this->get($this->tenantUrl($this->cafe, $path));
        $this->actingAsTenant($this->cafe);

        return $response;
    }

    /** Two burgers and one tea: ₹120. Stock: burger 18, tea 19, buns 97. */
    private function order(array $more = []): Order
    {
        $this->send('/place-order', $more + ['order_type' => 'Takeaway', 'payment_method' => 'Cash', 'customer_phone' => '9876543210', 'customer_name' => 'Asha', 'grand_total' => 120,
            'items' => [['item_id' => $this->burger->id, 'quantity' => 2], ['item_id' => $this->tea->id, 'quantity' => 1]]])->assertOk();

        return Order::latest('id')->first();
    }

    private function line(Order $order, Item $item): int
    {
        return $order->items()->where('item_id', $item->id)->value('id');
    }

    private function edit(Order $order, int $burgers, int $teas = 1): TestResponse
    {
        return $this->send("/order/{$order->order_number}/items", ['items' => [$this->line($order, $this->burger) => $burgers, $this->line($order, $this->tea) => $teas]]);
    }

    private function cancel(Order $order): TestResponse
    {
        return $this->send("/order/{$order->order_number}/cancel");
    }

    /** Another phone: a new session. */
    private function otherPhone(array $session = []): void
    {
        $this->flushSession();
        session($session);
    }

    private function assertStock(float $burgers, float $teas, float $buns): void
    {
        $this->assertEquals([$burgers, $teas, $buns], [$this->burger->fresh()->stock_quantity, $this->tea->fresh()->stock_quantity, $this->bun->fresh()->stock_quantity]);
    }

    private function staff(string $role = 'Admin'): User
    {
        $user = User::firstOrCreate(['email' => strtolower($role).'@cafea.test'], ['name' => $role, 'password' => 'secret-pass', 'role_id' => Role::where('name', $role)->value('id')]);
        $this->actingAs($user);

        return $user;
    }

    private function payUReturn(Order $order, string $status = 'success'): array
    {
        $data = ['status' => $status, 'firstname' => 'Asha', 'amount' => number_format($order->grand_total, 2, '.', ''), 'txnid' => $order->order_number.'T1234', 'productinfo' => 'ORD', 'email' => 'a@shop.com', 'key' => 'k', 'mihpayid' => 'MIH1'];
        \App\Models\PaymentAttempt::firstOrCreate(['txnid' => $data['txnid']], ['order_id' => $order->id, 'status' => 'Initiated', 'amount' => $order->grand_total]);
        $data['hash'] = hash('sha512', implode('|', ['s', $status, ...array_fill(0, 10, ''), $data['email'], $data['firstname'], $data['productinfo'], $data['amount'], $data['txnid'], $data['key']]));

        return $data;
    }

    private function assertRefundCalls(int $times): void
    {
        $this->assertCount($times, Http::recorded(fn ($request) => str_contains($request->url(), 'payu.in')));
    }

    // --- Only the own order ---------------------------------------------------------

    public function test_the_phone_that_ordered_can_open_the_order(): void
    {
        $order = $this->order();
        $this->open("/order/{$order->order_number}/success")->assertOk()->assertSee('Order Received!')->assertSee('Cafe Alpha')->assertSee('To Pay')->assertDontSee('Fast Food Hub')->assertDontSee('9876543210');
        $this->send("/order/{$order->order_number}/check-status", [], 'GET')->assertOk()->assertJson(['status' => true, 'order_status' => 'Pending', 'payment_status' => 'Pending', 'total' => 120]);
    }

    public function test_a_guessed_order_number_opens_nothing(): void
    {
        $order = $this->order();
        $this->otherPhone();

        foreach ([$order->order_number, 'ORD-NOT-THERE'] as $number) { // the same answer: it does not tell which numbers exist
            $this->open("/order/$number/success")->assertNotFound()->assertDontSee('Asha')->assertSee('can only be opened on the phone');
            $this->open("/payu/pay/$number")->assertNotFound()->assertDontSee('9876543210');
            $this->send("/order/$number/check-status", [], 'GET')->assertNotFound()->assertExactJson(['status' => false]);
            $this->send("/order/$number/cancel")->assertNotFound();
            $this->send("/order/$number/items", ['items' => [$this->line($order, $this->burger) => 1]])->assertNotFound();
        }
        $this->assertSame('Pending', $order->fresh()->status);
        $this->assertStock(18, 19, 97);
    }

    public function test_a_logged_in_customer_sees_own_orders_on_any_phone(): void
    {
        $order = $this->order();
        $this->otherPhone(['customer_id' => Customer::create(['name' => 'Other', 'phone' => '9000000000'])->id]);
        $this->open("/order/{$order->order_number}/success")->assertNotFound();

        $this->otherPhone(['customer_id' => $order->customer_id]);
        $this->open("/order/{$order->order_number}/success")->assertOk();
        $this->cancel($order)->assertOk();
    }

    public function test_staff_need_the_order_permission(): void
    {
        $order = $this->order();
        $this->otherPhone();
        $this->staff('Admin');
        $this->open("/order/{$order->order_number}/success")->assertOk();

        \Spatie\Permission\Models\Role::findByName('Waiter')->revokePermissionTo('orders.view');
        $this->staff('Waiter');
        $this->open("/order/{$order->order_number}/success")->assertNotFound();
    }

    public function test_coming_back_from_the_payment_in_a_new_session_opens_the_order(): void
    {
        $order = $this->order(['payment_method' => 'PayU']);
        $this->otherPhone();
        $this->open('/payu/success?'.http_build_query(['status' => 'success', 'txnid' => $order->order_number.'T1', 'hash' => 'forged']));
        $this->open("/order/{$order->order_number}/success")->assertNotFound();

        $this->post($this->tenantUrl($this->cafe, '/payu/success'), $this->payUReturn($order))->assertRedirect();
        $this->actingAsTenant($this->cafe);
        $this->open("/order/{$order->order_number}/success")->assertOk()->assertSee('Total Paid');
    }

    public function test_the_answer_to_an_order_never_contains_the_pin_of_the_customer(): void
    {
        Customer::create(['name' => 'Asha', 'phone' => '9876543210', 'pin' => 'secret-pin', 'device_token' => 'secret-token']);
        $answer = $this->send('/place-order', ['order_type' => 'Takeaway', 'payment_method' => 'Cash', 'customer_phone' => '9876543210', 'grand_total' => 20, 'items' => [['item_id' => $this->tea->id, 'quantity' => 1]]]);
        $answer->assertOk()->assertDontSee('secret-pin')->assertDontSee('secret-token');
        $this->assertArrayNotHasKey('pin', Customer::first()->toArray());
    }

    // --- 60 seconds -------------------------------------------------------------------

    public function test_the_server_ends_the_time_after_sixty_seconds(): void
    {
        $this->freezeSecond();
        $order = $this->order();
        $this->travel(59)->seconds();
        $this->open("/order/{$order->order_number}/success")->assertSee('id="cancelOrder"', false);
        $this->edit($order, 1)->assertOk();

        $this->travel(1)->seconds();
        $this->open("/order/{$order->order_number}/success")->assertDontSee('id="cancelOrder"', false)->assertDontSee('class="qty-btn"', false);
        $this->edit($order, 3)->assertStatus(409)->assertJsonPath('message', 'An order can only be changed within 60 seconds. Please ask our staff.');
        $this->cancel($order)->assertStatus(409);
        $this->assertSame('Pending', $order->fresh()->status);
        $this->assertEquals(70, $order->fresh()->grand_total);
        $this->assertStock(19, 19, 98.5);
    }

    public function test_changing_does_not_start_the_sixty_seconds_again(): void
    {
        $this->freezeSecond();
        $order = $this->order();
        $this->travel(50)->seconds();
        $this->edit($order, 1)->assertOk();
        $this->travel(15)->seconds();
        $this->edit($order, 2)->assertStatus(409);
    }

    public function test_cooking_ends_the_time_early(): void
    {
        $order = $this->order();
        app(OrderWorkflow::class)->move($order, 'Accepted');
        $this->edit($order, 1)->assertOk();

        app(OrderWorkflow::class)->move($order, 'Preparing');
        $this->edit($order, 2)->assertStatus(409)->assertJsonPath('message', 'The kitchen has already started your order. Please ask our staff.');
        $this->cancel($order)->assertStatus(409);
        $this->open("/order/{$order->order_number}/success")->assertSee('Being Prepared')->assertDontSee('id="cancelOrder"', false);
    }

    // --- Change quantities --------------------------------------------------------------

    public function test_new_quantities_change_total_stock_payment_and_history(): void
    {
        $order = $this->order();
        $spent = $order->customer->total_spending;

        $this->edit($order, 3, 0)->assertOk()->assertJson(['status' => true, 'total' => 150]);
        $order->refresh();
        $this->assertEquals([150, 150], [$order->total_amount, $order->grand_total]);
        $this->assertSame(1, $order->items()->count());
        $this->assertEquals(150, $order->items()->first()->total);
        $this->assertStock(17, 20, 95.5);
        $this->assertEquals(150, Payment::where('order_id', $order->id)->value('amount') ?? 150);
        $this->assertEquals($spent + 30, $order->customer->fresh()->total_spending);

        $event = OrderEvent::where('order_id', $order->id)->where('type', 'edited')->sole();
        $this->assertSame('Customer', $event->actor);
        $this->assertStringContainsString('Burger: 2 → 3', $event->note);
        $this->assertStringContainsString('Tea: 1 → removed', $event->note);

        $this->cancel($order)->assertOk();
        $this->assertStock(20, 20, 100); // everything came back, once
    }

    public function test_quantities_can_change_several_times(): void
    {
        $order = $this->order();
        foreach ([5, 1, 4] as $burgers) {
            $this->edit($order, $burgers)->assertOk();
        }
        $this->assertStock(16, 19, 94);
        $this->assertEquals(220, $order->fresh()->grand_total);

        $this->edit($order, 4)->assertOk(); // nothing different: nothing written
        $this->assertSame(3, OrderEvent::where('order_id', $order->id)->where('type', 'edited')->count());
    }

    public function test_the_price_stays_as_it_was_ordered(): void
    {
        $order = $this->order();
        $this->burger->update(['price' => 500]);
        $this->edit($order, 3)->assertOk()->assertJson(['total' => 170]);
    }

    public function test_the_discount_follows_the_new_total(): void
    {
        $coupon = Coupon::create(['code' => 'TEN', 'discount_percentage' => 10, 'min_bill_amount' => 100, 'coupon_type' => 'Internal']);
        $order = $this->order();
        $order->update(['coupon_id' => $coupon->id, 'discount_amount' => 12, 'grand_total' => 108]);

        $this->edit($order, 4)->assertOk();
        $this->assertEquals([220, 22, 198], [$order->fresh()->total_amount, $order->fresh()->discount_amount, $order->fresh()->grand_total]);
        $this->edit($order, 1)->assertOk(); // ₹70 is below the coupon's minimum
        $this->assertEquals([70, 0, 70], [$order->fresh()->total_amount, $order->fresh()->discount_amount, $order->fresh()->grand_total]);
    }

    public function test_more_than_the_stock_is_refused_but_less_is_always_possible(): void
    {
        $order = $this->order();
        $this->edit($order, 21)->assertStatus(422);
        $this->assertStock(18, 19, 97);

        $this->burger->fresh()->update(['is_available' => 0]);
        $this->edit($order, 3)->assertStatus(422)->assertJsonPath('message', "Sorry, there is not enough of 'Burger' left.");
        $this->edit($order, 1)->assertOk();
        $this->assertStock(19, 19, 98.5);
    }

    public function test_wrong_input_changes_nothing(): void
    {
        $first = $this->order();
        $order = $this->order();
        $mine = $this->line($order, $this->burger);

        foreach ([[], ['items' => []], ['items' => 'x'], ['items' => [$mine => -1]], ['items' => [$mine => 1.5]], ['items' => [$mine => 100000]],
            ['items' => [$this->line($first, $this->burger) => 1]], // a line of another order
            ['items' => [999999 => 1]], ['items' => ['abc' => 1]],
            ['items' => [$mine => 0, $this->line($order, $this->tea) => 0]]] as $data) { // an empty order is a cancelled one
            $this->send("/order/{$order->order_number}/items", $data)->assertStatus(422);
        }
        $this->assertEquals([120, 120], [$order->fresh()->grand_total, $first->fresh()->grand_total]);
        $this->assertStock(16, 18, 94);
    }

    public function test_an_order_taken_by_staff_is_not_changed_by_the_customer(): void
    {
        $this->staff();
        Shift::create(['user_id' => auth()->id(), 'opening_balance' => 0, 'status' => 'Open', 'opened_at' => now()]);
        $order = $this->order();
        $order->forceFill(['source' => 'POS'])->save();
        $this->edit($order, 1)->assertStatus(409);
        $this->cancel($order)->assertStatus(409);
    }

    // --- Cancel ------------------------------------------------------------------------

    public function test_the_customer_cancels_once(): void
    {
        $order = $this->order();
        $this->cancel($order)->assertOk()->assertJson(['status' => true, 'message' => 'Your order is cancelled.', 'order_status' => 'Cancelled']);
        $this->cancel($order)->assertStatus(409)->assertJsonPath('message', 'This order is already cancelled.');
        $this->edit($order, 1)->assertStatus(409);

        $this->assertStock(20, 20, 100);
        $event = OrderEvent::where('order_id', $order->id)->where('to_value', 'Cancelled')->sole();
        $this->assertSame('Customer', $event->actor);
        $this->open("/order/{$order->order_number}/success")->assertOk()->assertSee('Order Cancelled')->assertDontSee('Total Paid');
        $this->assertRefundCalls(0);
    }

    public function test_a_paid_order_is_not_edited_and_its_money_goes_back_once(): void
    {
        $order = $this->order(['payment_method' => 'PayU']);
        $this->edit($order, 1)->assertStatus(409); // the payment for the old amount may be running
        app(OrderPaymentRecorder::class)->markPaid($order, ['method' => 'PayU', 'transaction_id' => 'MIH1']);
        $this->edit($order, 1)->assertStatus(409)->assertJsonPath('message', 'This order is paid online, so its items cannot be changed. You can cancel it instead.');

        $this->cancel($order)->assertOk()->assertJsonPath('message', 'Your order is cancelled. Your money will be refunded.');
        $this->cancel($order)->assertStatus(409);
        $this->assertRefundCalls(1);
        $this->assertSame(['Cancelled', 'Refunded'], [$order->fresh()->status, $order->fresh()->payment_status]);
        $this->open("/order/{$order->order_number}/success")->assertSee('Your money will be refunded.');
    }

    public function test_a_failed_refund_is_told_and_stays_open_for_staff(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['*' => Http::response(['status' => 0, 'msg' => 'No balance'])]);
        $order = $this->order(['payment_method' => 'PayU']);
        app(OrderPaymentRecorder::class)->markPaid($order, ['method' => 'PayU', 'transaction_id' => 'MIH1']);
        $this->cancel($order)->assertOk()->assertJsonPath('message', 'Your order is cancelled. Please ask our staff about your refund.');
        $this->assertSame(['Cancelled', 'Paid'], [$order->fresh()->status, $order->fresh()->payment_status]);
    }

    // --- The page and the kitchen ---------------------------------------------------------

    public function test_the_upi_payment_goes_to_the_cafe(): void
    {
        $order = $this->order(['payment_method' => 'UPI']);
        $this->open("/order/{$order->order_number}/success")->assertOk()->assertSee('alpha@okbank')->assertSee('pn=Cafe%20Alpha', false)->assertDontSee('admin@upi');

        $this->cafe->update(['upi_id' => null]); // no UPI ID: through the gateway
        $this->open("/order/{$order->order_number}/success")->assertOk()->assertDontSee('upi://pay')->assertSee("/payu/pay/{$order->order_number}", false);
    }

    public function test_the_kitchen_sees_that_an_order_was_changed(): void
    {
        $order = $this->order();
        $this->staff();
        $poll = fn () => $this->send('/cp/kds/poll', [], 'GET')->assertOk()->json();
        $find = fn (array $board) => collect($board['orders'] ?? $board['data'] ?? [])->flatten(1)->firstWhere('id', $order->id) ?? collect($board['orders'])->firstWhere('id', $order->id);
        $before = $find($poll());
        $this->assertFalse($before['changed']);
        $this->assertGreaterThan(50, $before['seconds_left']);

        app(OrderEditor::class)->setQuantities($order, [$this->line($order, $this->burger) => 3]);
        $after = $find($poll());
        $this->assertTrue($after['changed']);
        $this->assertNotEquals($before['items'], $after['items']);
        $this->open("/cp/orders/{$order->id}")->assertOk()->assertSee('Items changed')->assertSee('Burger: 2 → 3');
    }

    public function test_changes_are_rate_limited(): void
    {
        $order = $this->order();
        $codes = [];
        $cookie = null;
        for ($i = 0; $i < 61; $i++) { // a browser sends its session cookie back
            if ($cookie) {
                $this->withCredentials()->withUnencryptedCookie(config('session.cookie'), $cookie);
            }
            $response = $this->send("/order/{$order->order_number}/cancel");
            $cookie = $response->getCookie(config('session.cookie'), false)?->getValue() ?? $cookie;
            $codes[] = $response->status();
        }
        $this->assertNotContains(429, array_slice($codes, 0, 59));
        $this->assertSame(429, end($codes));
    }

    public function test_online_payment_needs_the_gateway_of_this_cafe(): void
    {
        $this->createTenant('cafeb', ['online_enabled' => true]);
        $this->actingAsTenant($this->cafe);
        $other = Tenant::where('subdomain', 'cafeb')->first();
        PaymentGateway::query()->update(['tenant_id' => $other->id]); // only the other cafe has PayU

        $this->send('/place-order', ['order_type' => 'Takeaway', 'payment_method' => 'PayU', 'customer_phone' => '9876543210', 'grand_total' => 20, 'items' => [['item_id' => $this->tea->id, 'quantity' => 1]]])
            ->assertStatus(422)->assertSee('currently unavailable');
        $this->assertSame(0, Order::count());
    }
}
