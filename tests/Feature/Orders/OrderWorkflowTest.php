<?php

namespace Tests\Feature\Orders;

use App\Authorization\RolePermissionSync;
use App\Models\Category;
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
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\User;
use App\Repositories\ItemRepository;
use App\Services\Orders\InvalidStatusChange;
use App\Services\Orders\OrderWorkflow;
use App\Services\Payments\OrderPaymentRecorder;
use App\Services\Tables\TableBoard;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/** Step 3.2: status flow, history, and stock that comes back. */
class OrderWorkflowTest extends TestCase
{
    use InteractsWithTenancy;

    private Tenant $cafe;
    private Item $burger;
    private Ingredient $bun;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Mail::fake();
        $this->cafe = $this->createTenant('cafea', ['cash_enabled' => true, 'online_enabled' => true, 'dine_in_enabled' => true, 'takeaway_enabled' => true, 'home_delivery_enabled' => true]);
        $this->actingAsTenant($this->cafe);
        RolePermissionSync::run();
        PaymentGateway::create(['tenant_id' => $this->cafe->id, 'gateway_name' => 'PayU', 'is_active' => 1, 'settings' => ['key' => 'k', 'salt' => 's']]);
        $this->burger = app(ItemRepository::class)->create(['name' => 'Burger', 'price' => 50, 'category_id' => Category::create(['name' => 'Food', 'is_active' => 1])->id, 'stock_quantity' => 20, 'is_available' => 1]);
        $this->bun = Ingredient::create(['name' => 'Bun', 'unit' => 'pcs', 'stock_quantity' => 100, 'cost_per_unit' => 5]);
        ItemIngredient::create(['item_id' => $this->burger->id, 'ingredient_id' => $this->bun->id, 'quantity' => 1.5]);
        $this->as('Admin');
        Shift::create(['user_id' => auth()->id(), 'opening_balance' => 0, 'status' => 'Open', 'opened_at' => now()]);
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

    /** An order of two burgers: 20 > 18 in stock, 100 > 97 buns. */
    private function order(string $path = '/place-order', array $more = []): Order
    {
        $this->send($path, $more + ['order_type' => 'Takeaway', 'payment_method' => 'Cash', 'grand_total' => 100, 'items' => [['item_id' => $this->burger->id, 'quantity' => 2]]])->assertOk();

        return Order::latest('id')->first();
    }

    private function assertStock(float $items, float $buns, string $message = ''): void
    {
        $this->assertEquals([$items, $buns], [$this->burger->fresh()->stock_quantity, $this->bun->fresh()->stock_quantity], $message);
    }

    private function move(Order $order, string $to, ...$more): bool
    {
        return app(OrderWorkflow::class)->move($order, $to, ...$more);
    }

    // --- Flow -------------------------------------------------------------------

    public function test_an_online_order_goes_through_every_step_with_its_history(): void
    {
        $order = $this->order();
        $this->assertSame('Pending', $order->status);

        $this->as('Cashier');
        $this->send("/cp/cds/handover/{$order->id}", ['status' => 'Accepted'])->assertOk()->assertJson(['success' => true, 'status' => 'Accepted']);
        $this->as('Kitchen');
        foreach (['Preparing', 'Ready', 'Served'] as $status) {
            $this->send("/cp/kds/{$order->id}/status", ['status' => $status])->assertOk()->assertJson(['status' => $status]);
        }
        $this->as('Cashier');
        $this->send("/cp/cds/pay/{$order->id}")->assertOk()->assertJson(['status' => 'Completed', 'payment_status' => 'Paid']);

        $this->assertSame([
            ['placed', null, 'Pending', 'Customer'],
            ['status', 'Pending', 'Accepted', 'Cashier Person'],
            ['status', 'Accepted', 'Preparing', 'Kitchen Person'],
            ['status', 'Preparing', 'Ready', 'Kitchen Person'],
            ['status', 'Ready', 'Served', 'Kitchen Person'],
            ['payment', 'Pending', 'Paid', 'Cashier Person'],
            ['status', 'Served', 'Completed', 'Cashier Person'],
        ], $order->events()->get()->map(fn ($e) => [$e->type, $e->from_value, $e->to_value, $e->actor])->all());
        $this->assertSame('Paid', Payment::where('order_id', $order->id)->value('status'));

        $this->as('Admin');
        $this->get($this->tenantUrl($this->cafe, "/cp/orders/{$order->id}"))->assertOk()->assertSeeInOrder(['History', 'Order placed', 'Kitchen Person', 'Completed']);
    }

    public function test_counter_orders_start_in_the_kitchen_and_close_when_handed_over(): void
    {
        $order = $this->order('/cp/pos/store');
        $this->assertSame(['Preparing', 'Paid'], [$order->status, $order->payment_status]);

        $this->move($order, 'Ready');
        $this->send("/cp/kds/{$order->id}/status", ['status' => 'Completed'])->assertOk()->assertJson(['status' => 'Completed']);
        $this->assertSame(['Served', 'Completed'], $order->events()->reorder('id', 'desc')->limit(2)->pluck('to_value')->reverse()->values()->all());
    }

    public function test_an_unpaid_order_stays_on_the_counter_until_it_is_paid(): void
    {
        $order = $this->order();
        $this->move($order, 'Served');
        $this->send('/cp/kds/poll', [], 'GET')->assertOk()->assertJsonCount(0, 'orders');
        $this->send('/cp/cds/poll', [], 'GET')->assertOk()->assertJsonPath('orders.0.status', 'Served');
        $this->get($this->tenantUrl($this->cafe, '/cp/cds'))->assertOk()->assertSee('Handed over')->assertSee('2 items');
    }

    public function test_a_paid_delivery_is_only_complete_when_it_arrived(): void
    {
        $order = $this->order('/cp/pos/store', ['order_type' => 'Home Delivery', 'delivery_address' => 'MG Road']);
        $this->send("/cp/cds/handover/{$order->id}")->assertOk()->assertJson(['status' => 'Served']);
        $this->send("/cp/cds/handover/{$order->id}", ['status' => 'Completed'])->assertOk()->assertJson(['status' => 'Completed']);
    }

    public function test_wrong_steps_are_refused_on_every_screen(): void
    {
        $order = $this->order();
        $this->move($order, 'Completed');

        $this->send("/cp/kds/{$order->id}/status", ['status' => 'Ready'])->assertStatus(409)->assertJson(['success' => false, 'status' => 'Completed', 'message' => 'This order is already completed.']);
        $this->send("/cp/cds/handover/{$order->id}", ['status' => 'Accepted'])->assertStatus(409);
        $this->send("/cp/orders/{$order->id}/status", ['status' => 'Preparing'])->assertSessionHas('error', 'This order is already completed.');
        $this->send("/cp/orders/{$order->id}/status", ['status' => 'Anything'])->assertStatus(422);
        $this->send("/cp/kds/{$order->id}/status", ['status' => 'Cancelled'])->assertStatus(422);
        $this->assertSame('Completed', $order->fresh()->status);
    }

    public function test_the_same_tap_twice_is_written_once(): void
    {
        $order = $this->order();
        $this->assertTrue($this->move($order, 'Ready'));
        $this->assertFalse($this->move(Order::find($order->id), 'Ready'));
        $this->assertSame(1, OrderEvent::where('order_id', $order->id)->where('type', 'status')->count());
    }

    // --- Permissions --------------------------------------------------------------

    public function test_who_may_do_what(): void
    {
        $order = $this->order();

        $this->as('Cashier'); // may change the status, may not cancel
        $this->send("/cp/orders/{$order->id}/status", ['status' => 'Cancelled'])->assertStatus(422);
        $this->send("/cp/orders/{$order->id}/cancel")->assertForbidden();
        $page = $this->get($this->tenantUrl($this->cafe, '/cp/orders'))->assertOk()->getContent();
        $this->assertStringNotContainsString('/cancel"', $page);
        $this->assertStringContainsString('<option value="Accepted">', $page);
        $this->actingAsTenant($this->cafe);

        $this->as('Waiter'); // may look only
        $this->send("/cp/orders/{$order->id}/status", ['status' => 'Ready'])->assertForbidden();
        $this->send("/cp/cds/pay/{$order->id}")->assertForbidden();
        $page = $this->get($this->tenantUrl($this->cafe, '/cp/orders'))->assertOk()->getContent();
        $this->assertStringNotContainsString('<option value="Accepted">', $page);
        $this->actingAsTenant($this->cafe);

        $this->as('Kitchen');
        $this->send("/cp/orders/{$order->id}/status", ['status' => 'Ready'])->assertForbidden();

        \Spatie\Permission\Models\Role::findByName('Waiter')->givePermissionTo('orders.update_status'); // but not payments.collect
        $this->as('Waiter');
        $this->send("/cp/orders/{$order->id}/status", ['payment_status' => 'Paid'])->assertForbidden();
        $this->assertSame(['Pending', 'Pending'], [$order->fresh()->status, $order->fresh()->payment_status]);
    }

    // --- Stock --------------------------------------------------------------------

    public function test_cancelling_returns_exactly_what_the_order_took(): void
    {
        $customer = Customer::create(['name' => 'Asha', 'phone' => '9876543210']);
        $order = $this->order('/cp/pos/store', ['customer_id' => $customer->id]);
        $this->assertStock(18, 97);
        $this->assertEquals([1, 100], [$customer->fresh()->total_orders, $customer->fresh()->total_spending]);

        ItemIngredient::query()->update(['quantity' => 9]); // the recipe changes before the order is cancelled
        $this->send("/cp/orders/{$order->id}/cancel", ['reason' => 'Wrong table'])->assertSessionHas('warning'); // 100 in cash to give back
        $this->assertStock(20, 100);
        $this->assertEquals([0, 0], [$customer->fresh()->total_orders, $customer->fresh()->total_spending]);
        $this->assertSame('Wrong table', $order->events()->reorder('id', 'desc')->value('note'));

        $this->send("/cp/orders/{$order->id}/cancel")->assertSessionHas('error', 'This order is already cancelled.');
        $this->assertStock(20, 100, 'a second click returns nothing more');
    }

    public function test_food_already_made_is_not_put_back(): void
    {
        $made = $this->order();
        $this->move($made, 'Ready');
        $this->send("/cp/orders/{$made->id}/cancel")->assertSessionHas('success');
        $this->assertStock(18, 97);

        $cans = $this->order(); // staff decide themselves
        $this->move($cans, 'Ready');
        $this->send("/cp/orders/{$cans->id}/cancel", ['return_stock' => 1]);
        $this->assertStock(18, 97);

        $wasted = $this->order();
        $this->send("/cp/orders/{$wasted->id}/cancel", ['return_stock' => 0]);
        $this->assertStock(16, 94);
    }

    public function test_an_order_from_before_this_update_can_be_cancelled(): void
    {
        $order = $this->order();
        StockMovement::query()->delete(); // none were recorded then
        $this->move($order, 'Cancelled');
        $this->assertStock(20, 100);

        $old = $this->order();
        StockMovement::query()->delete();
        Order::whereKey($old->id)->update(['created_at' => now()->subDays(9)]);
        $this->move($old->fresh(), 'Cancelled');
        $this->assertStock(18, 97, 'nine days later the stock has been counted again');
    }

    // --- Online payments ----------------------------------------------------------

    public function test_a_paid_online_order_goes_to_the_staff(): void
    {
        $order = $this->order(more: ['payment_method' => 'PayU']);
        $this->assertSame('Pending Payment', $order->status);
        $this->send('/cp/kds/poll', [], 'GET')->assertJsonCount(0, 'orders');

        app(OrderPaymentRecorder::class)->markPaid($order, ['method' => 'PayU', 'amount' => 100]);
        $this->assertSame('Pending', $order->fresh()->status);
        $this->send('/cp/kds/poll', [], 'GET')->assertJsonCount(1, 'orders')->assertJsonPath('new_count', 1);
    }

    public function test_an_unfinished_payment_frees_its_stock_and_a_late_payment_takes_it_again(): void
    {
        $customer = Customer::create(['name' => 'Asha', 'phone' => '9876543210']);
        $order = $this->order('/cp/pos/store', ['customer_id' => $customer->id]);
        Order::whereKey($order->id)->update(['status' => 'Pending Payment', 'payment_status' => 'Pending', 'payment_method' => 'PayU', 'created_at' => now()->subMinutes(20)]);

        $this->order();
        $this->assertStock(16, 94, 'still within 30 minutes');
        Order::whereKey($order->id)->update(['created_at' => now()->subMinutes(31)]);
        $this->order();
        $this->assertSame('Payment Failed', $order->fresh()->status);
        $this->assertStock(16, 94, 'two more went, two came back');
        $this->assertEquals(0, $customer->fresh()->total_orders);

        app(OrderPaymentRecorder::class)->markPaid($order->fresh(), ['method' => 'PayU', 'amount' => 100]);
        $this->assertSame('Pending', $order->fresh()->status);
        $this->assertStock(14, 91);
        $this->assertEquals([1, 100], [$customer->fresh()->total_orders, $customer->fresh()->total_spending]);

        $this->move($order->fresh(), 'Cancelled');
        $this->assertStock(16, 94);
    }

    public function test_upi_paid_directly_to_the_cafe_waits_for_the_staff(): void
    {
        $this->cafe->update(['upi_id' => 'cafe@upi']);
        $order = $this->order(more: ['payment_method' => 'UPI']);
        Order::whereKey($order->id)->update(['created_at' => now()->subHours(2)]);
        $this->order();
        $this->assertSame('Pending Payment', $order->fresh()->status);

        $this->send("/cp/orders/{$order->id}/status", ['payment_status' => 'Paid'])->assertSessionHas('success');
        $this->assertSame(['Pending', 'Paid', 'Paid'], [$order->fresh()->status, $order->fresh()->payment_status, Payment::where('order_id', $order->id)->value('status')]);
    }

    public function test_only_payu_can_fail_an_order(): void
    {
        $order = $this->order(more: ['payment_method' => 'PayU']);
        $data = ['status' => 'failure', 'txnid' => $order->order_number.'T1234', 'amount' => '100.00', 'key' => 'k', 'firstname' => 'A', 'email' => 'a@b.c', 'productinfo' => 'X'];

        \App\Models\PaymentAttempt::create(['order_id' => $order->id, 'txnid' => $data['txnid'], 'status' => 'Initiated', 'amount' => 100]);

        $this->send('/payu/failure', $data)->assertOk();
        $this->send('/payu/failure', $data + ['hash' => str_repeat('a', 128)])->assertOk();
        $this->assertSame('Pending Payment', $order->fresh()->status, 'anyone can open that address');

        $this->send('/payu/failure', $data + ['hash' => hash('sha512', 's|failure|||||||||||a@b.c|A|X|100.00|'.$data['txnid'].'|k')])->assertOk();
        $this->assertSame('Payment Failed', $order->fresh()->status);
        $this->assertStock(20, 100);
    }

    public function test_a_cancelled_order_cannot_be_paid_online(): void
    {
        $order = $this->order(more: ['payment_method' => 'PayU']);
        $this->move($order, 'Cancelled');
        $this->get($this->tenantUrl($this->cafe, "/payu/pay/{$order->order_number}"))->assertRedirect();
    }

    // --- Other screens ---------------------------------------------------------------

    public function test_bell_table_and_token_follow_the_status(): void
    {
        $order = $this->order(more: ['order_type' => 'Dine-in', 'table_number' => '5']);
        $count = fn () => $this->send('/cp/orders/check-pending', [], 'GET')->json('count');
        $this->assertSame(1, $count());
        $this->assertCount(1, TableBoard::openOrders()->get());

        $this->move($order, 'Served');
        $this->assertCount(1, TableBoard::openOrders()->get(), 'the guests still have to pay');
        $this->move($order, 'Cancelled');
        $this->assertSame(0, $count(), 'cancelled orders are not pending');
        $this->assertCount(0, TableBoard::openOrders()->get());
        $this->assertSame($order->token_number, $this->order()->token_number, 'its token is free again');
    }

    public function test_a_change_that_is_not_allowed_changes_nothing(): void
    {
        $order = $this->order();
        $this->move($order, 'Ready');
        $this->expectException(InvalidStatusChange::class);
        try {
            $this->move($order, 'Accepted');
        } finally {
            $this->assertSame('Ready', $order->fresh()->status);
            $this->assertSame(2, $order->events()->count());
        }
    }
}
