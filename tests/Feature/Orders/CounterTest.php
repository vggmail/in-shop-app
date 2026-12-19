<?php

namespace Tests\Feature\Orders;

use App\Authorization\RolePermissionSync;
use App\Models\Category;
use App\Models\Item;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\Payment;
use App\Models\RestaurantTable;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Tenant;
use App\Models\User;
use App\Repositories\ItemRepository;
use App\Repositories\OrderRepository;
use App\Services\Orders\OrderWorkflow;
use App\Services\Orders\TableBill;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/** Step 3.4: the cash counter takes the bill of a table, staff may change an unpaid order, and cash counts per shift. */
class CounterTest extends TestCase
{
    use InteractsWithTenancy;

    private Tenant $cafe;
    private Item $burger;
    private RestaurantTable $three;
    private RestaurantTable $four;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->cafe = $this->createTenant('cafea', ['cash_enabled' => true, 'dine_in_enabled' => true, 'takeaway_enabled' => true]);
        $this->actingAsTenant($this->cafe);
        RolePermissionSync::run();
        $this->burger = app(ItemRepository::class)->create(['name' => 'Burger', 'price' => 50, 'category_id' => Category::create(['name' => 'Food', 'is_active' => 1])->id, 'stock_quantity' => 50, 'is_available' => 1]);
        $this->three = RestaurantTable::create(['name' => '3', 'section' => 'Hall', 'seats' => 4, 'is_active' => true]);
        $this->four = RestaurantTable::create(['name' => '4', 'section' => 'Hall', 'seats' => 4, 'is_active' => true]);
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

    private function page(string $path): TestResponse
    {
        $response = $this->call('GET', $this->tenantUrl($this->cafe, $path));
        $this->actingAsTenant($this->cafe);

        return $response;
    }

    /** Two burgers (₹100): at the counter, unpaid unless $payment says otherwise. */
    private function order(string $table = '3', string $payment = 'Pending', string $type = 'Dine-in', string $method = 'Card'): Order
    {
        return app(OrderRepository::class)->createOrder([
            'order_type' => $type, 'table_number' => $table, 'payment_method' => $method, 'payment_status' => $payment, 'source' => 'POS',
            'items' => [['item_id' => $this->burger->id, 'quantity' => 2]],
        ])->fresh();
    }

    private function line(Order $order): int
    {
        return $order->items()->value('id');
    }

    // --- The table bill -------------------------------------------------------------

    public function test_unpaid_orders_are_grouped_per_table_and_takeaway_is_left_out(): void
    {
        $this->order('3');
        $this->order('3');
        $this->order('4');
        $this->order('3', 'Paid', 'Dine-in', 'Cash');
        $this->order('', 'Pending', 'Takeaway', 'Card');

        $groups = app(TableBill::class)->groups();
        $this->assertCount(2, $groups);
        $this->assertEquals([['Table 3', 2, 200.0], ['Table 4', 1, 100.0]], $groups->map(fn ($g) => [$g['label'], $g['count'], $g['due']])->all());
    }

    public function test_the_whole_table_is_paid_at_once_and_every_order_gets_its_payment(): void
    {
        $served = $this->order('3');
        app(OrderWorkflow::class)->move($served, 'Ready');
        app(OrderWorkflow::class)->move($served, 'Served');
        $preparing = $this->order('3');
        $other = $this->order('4');

        $this->send('/cp/cds/table-pay', ['table_id' => $this->three->id, 'method' => 'UPI'])
            ->assertOk()->assertJson(['success' => true, 'orders' => 2, 'total' => 200]);

        $this->assertSame(['Paid', 'UPI'], [$served->fresh()->payment_status, $served->fresh()->payment_method]);
        $this->assertSame(['Paid', 'UPI'], [$preparing->fresh()->payment_status, $preparing->fresh()->payment_method]);
        $this->assertSame('Completed', $served->fresh()->status, 'a served order is done once it is paid');
        $this->assertSame('Preparing', $preparing->fresh()->status, 'the kitchen still has this one');
        $this->assertSame('Pending', $other->fresh()->payment_status, 'the other table is not touched');
        $this->assertSame(2, Payment::where('method', 'UPI')->where('status', 'Paid')->whereIn('order_id', [$served->id, $preparing->id])->count());
        $this->assertSame(2, OrderEvent::where('type', 'payment')->whereIn('order_id', [$served->id, $preparing->id])->count());
    }

    public function test_paying_the_same_table_again_pays_nothing(): void
    {
        $order = $this->order('3');
        $this->send('/cp/cds/table-pay', ['table_id' => $this->three->id, 'method' => 'Cash'])->assertOk();

        $this->send('/cp/cds/table-pay', ['table_id' => $this->three->id, 'method' => 'Cash'])
            ->assertStatus(409)->assertJsonPath('message', 'Nothing to pay on this table. It may have been paid already.');
        $this->assertSame(1, Payment::where('order_id', $order->id)->count());
        $this->assertSame(1, OrderEvent::where('order_id', $order->id)->where('type', 'payment')->count());
    }

    public function test_a_number_typed_at_the_counter_is_a_table_too(): void
    {
        $this->order('Window 9');
        $this->assertSame('Table Window 9', app(TableBill::class)->groups()->first()['label']);

        $this->send('/cp/cds/table-pay', ['table_number' => 'Window 9', 'method' => 'Card'])->assertOk()->assertJsonPath('orders', 1);
        $this->assertSame('Paid', Order::where('table_number', 'Window 9')->value('payment_status'));
    }

    public function test_a_waiter_cannot_take_money_but_a_cashier_can(): void
    {
        $this->order('3');
        $this->as('Waiter');
        $this->send('/cp/cds/table-pay', ['table_id' => $this->three->id, 'method' => 'Cash'])->assertForbidden();
        $this->assertSame(0, Payment::where('status', 'Paid')->count());

        $this->as('Cashier');
        $this->send('/cp/cds/table-pay', ['table_id' => $this->three->id, 'method' => 'Cash'])->assertOk();
    }

    public function test_only_known_payment_methods_are_accepted(): void
    {
        $this->order('3');
        $this->send('/cp/cds/table-pay', ['table_id' => $this->three->id, 'method' => 'PayU'])->assertStatus(422);
        $this->send('/cp/cds/table-pay', ['method' => 'Cash'])->assertStatus(422);
        $this->assertSame(0, Payment::where('status', 'Paid')->count());
    }

    public function test_the_bill_lists_the_open_orders_and_what_is_still_to_pay(): void
    {
        $paid = $this->order('3', 'Paid', 'Dine-in', 'Cash');
        $due = $this->order('3');
        $elsewhere = $this->order('4');

        $this->page("/cp/cds/table-bill?table_id={$this->three->id}")->assertOk()
            ->assertSee($paid->order_number)->assertSee($due->order_number)->assertDontSee($elsewhere->order_number)
            ->assertSee('TO PAY')->assertSee('Table 3');
    }

    public function test_the_counter_screen_shows_the_table_bill_only_to_those_who_may_pay(): void
    {
        $this->order('3');
        $this->page('/cp/cds')->assertOk()->assertSee('Table bills')->assertSee('payTable(this', false);

        $this->as('Waiter');
        $this->page('/cp/cds')->assertOk()->assertSee('Table bills')->assertDontSee('payTable(this', false);
    }

    // --- Cash per shift ---------------------------------------------------------------

    public function test_cash_counts_in_the_shift_in_which_it_was_taken_not_when_it_was_ordered(): void
    {
        $shift = Shift::query()->firstOrFail();
        $shift->update(['opened_at' => now()->subHour()]);

        $old = $this->order('3', 'Paid', 'Dine-in', 'Cash');            // paid before this shift
        Payment::where('order_id', $old->id)->update(['created_at' => now()->subHours(3), 'paid_at' => now()->subHours(3)]);

        $late = $this->order('4');                                       // ordered before this shift, paid in it
        Order::whereKey($late->id)->update(['created_at' => now()->subHours(2)]);
        Payment::where('order_id', $late->id)->update(['created_at' => now()->subHours(2)]); // the row is written with the order
        app(TableBill::class)->settle(collect([$late->fresh()]), 'Cash');

        $card = $this->order('3', 'Pending', 'Dine-in', 'Card');
        app(TableBill::class)->settle(collect([$card->fresh()]), 'Card');

        $this->assertEquals(100.0, $shift->fresh()->cashCollected());
        $this->page('/cp/shifts/close')->assertOk()->assertSee('100.00');

        app(\App\Services\Payments\OrderPaymentRecorder::class)->correct($old->fresh(), 'Refunded'); // cash of an earlier shift, given back now
        $this->assertEquals(0.0, $shift->fresh()->cashCollected());
    }

    // --- Staff change items ---------------------------------------------------------

    public function test_staff_change_an_unpaid_order_after_the_customer_time_is_over(): void
    {
        $order = $this->order('3');
        app(OrderWorkflow::class)->move($order, 'Preparing');
        $order->forceFill(['created_at' => now()->subMinutes(10)])->save();

        $this->as('Manager');
        $this->send("/cp/orders/{$order->id}/items", ['items' => [$this->line($order) => 3]])->assertSessionHas('success');

        $order->refresh();
        $this->assertEquals([150.0, 150.0], [(float) $order->grand_total, (float) $order->total_amount]);
        $this->assertEquals(47.0, (float) $this->burger->fresh()->stock_quantity, 'two were taken, one more is taken now');
        $this->assertEquals(150.0, (float) Payment::where('order_id', $order->id)->value('amount'));

        $event = OrderEvent::where('order_id', $order->id)->where('type', 'edited')->sole();
        $this->assertSame('Manager Person', $event->actor);
        $this->assertNotNull($event->user_id);
    }

    public function test_a_cashier_cannot_change_items(): void
    {
        $order = $this->order('3');
        $this->as('Cashier');
        $this->send("/cp/orders/{$order->id}/items", ['items' => [$this->line($order) => 1]])->assertForbidden();
        $this->assertEquals(100.0, (float) $order->fresh()->grand_total);
    }

    public function test_a_paid_order_or_a_cancelled_one_is_not_changed_by_staff(): void
    {
        $this->as('Manager');
        $paid = $this->order('3', 'Paid', 'Dine-in', 'Cash');
        $this->send("/cp/orders/{$paid->id}/items", ['items' => [$this->line($paid) => 1]])
            ->assertSessionHas('error', 'This order is paid. Refund or cancel it, then make a new order.');

        $cancelled = $this->order('4');
        app(OrderWorkflow::class)->move($cancelled, 'Cancelled', 'Test');
        $this->send("/cp/orders/{$cancelled->id}/items", ['items' => [$this->line($cancelled) => 1]])
            ->assertSessionHas('error', 'This order is cancelled, so its items cannot be changed.');

        $this->assertEquals([100.0, 100.0], [(float) $paid->fresh()->grand_total, (float) $cancelled->fresh()->grand_total]);
    }

    public function test_staff_cannot_add_more_than_is_in_stock(): void
    {
        $order = $this->order('3');
        $this->burger->update(['stock_quantity' => 0]);

        $this->as('Manager');
        $this->send("/cp/orders/{$order->id}/items", ['items' => [$this->line($order) => 3]])
            ->assertSessionHas('error', "Sorry, there is not enough of 'Burger' left.");
        $this->assertEquals(100.0, (float) $order->fresh()->grand_total);
    }

    public function test_the_order_page_offers_the_item_form_only_to_those_who_may_change_it(): void
    {
        $order = $this->order('3');
        $this->as('Manager');
        $this->page("/cp/orders/{$order->id}")->assertOk()->assertSee('id="staff-items"', false);

        $this->as('Cashier');
        $this->page("/cp/orders/{$order->id}")->assertOk()->assertDontSee('id="staff-items"', false);
    }
}
