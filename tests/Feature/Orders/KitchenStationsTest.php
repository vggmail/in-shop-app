<?php

namespace Tests\Feature\Orders;

use App\Authorization\RolePermissionSync;
use App\Models\Category;
use App\Models\Item;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Tenant;
use App\Models\User;
use App\Repositories\ItemRepository;
use App\Repositories\OrderRepository;
use App\Services\Orders\OrderWorkflow;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/** Step 3.5: kitchen and bar make their own lines; the order is ready when both have finished. */
class KitchenStationsTest extends TestCase
{
    use InteractsWithTenancy;

    private Tenant $cafe;
    private Item $burger;
    private Item $coffee;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->cafe = $this->createTenant('cafea', ['cash_enabled' => true, 'dine_in_enabled' => true, 'takeaway_enabled' => true]);
        $this->actingAsTenant($this->cafe);
        RolePermissionSync::run();
        $items = app(ItemRepository::class);
        $food = Category::create(['name' => 'Food', 'is_active' => 1])->id;
        $drinks = Category::create(['name' => 'Drinks', 'is_active' => 1])->id;
        $this->burger = $items->create(['name' => 'Burger', 'price' => 50, 'category_id' => $food, 'stock_quantity' => 50, 'is_available' => 1, 'station' => 'kitchen']);
        $this->coffee = $items->create(['name' => 'Cold Coffee', 'price' => 120, 'category_id' => $drinks, 'stock_quantity' => 50, 'is_available' => 1, 'station' => 'bar']);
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

    /** A counter order: one burger (kitchen) and two cold coffees (bar). */
    private function order(string $source = 'POS', string $payment = 'Pending', string $method = 'Card'): Order
    {
        return app(OrderRepository::class)->createOrder([
            'order_type' => 'Dine-in', 'table_number' => '3', 'payment_method' => $method, 'payment_status' => $payment, 'source' => $source,
            'items' => [['item_id' => $this->burger->id, 'quantity' => 1], ['item_id' => $this->coffee->id, 'quantity' => 2]],
        ])->fresh();
    }

    /** @return string[] the names of the lines a screen shows */
    private function linesOn(string $path): array
    {
        $board = $this->send($path, [], 'GET')->assertOk()->json();

        return collect($board['orders'])->flatMap(fn ($o) => collect($o['items'])->pluck('name'))->values()->all();
    }

    public function test_each_station_sees_only_its_own_lines(): void
    {
        $this->order();
        $this->assertSame(['Cold Coffee'], $this->linesOn('/cp/kds/poll?station=bar'));
        $this->assertSame(['Burger'], $this->linesOn('/cp/kds/poll?station=kitchen'));
        $this->assertEqualsCanonicalizing(['Burger', 'Cold Coffee'], $this->linesOn('/cp/kds/poll'));
    }

    public function test_a_station_finishes_its_lines_and_the_order_waits_for_the_other_one(): void
    {
        $order = $this->order();

        $this->send("/cp/kds/{$order->id}/status", ['status' => 'Ready', 'station' => 'bar'])->assertOk()->assertJsonPath('status', 'Preparing');

        $this->assertSame('Preparing', $order->fresh()->status);
        $this->assertNotNull(OrderItem::where('order_id', $order->id)->where('station', 'bar')->value('prepared_at'));
        $this->assertNull(OrderItem::where('order_id', $order->id)->where('station', 'kitchen')->value('prepared_at'));

        $bar = $this->send('/cp/kds/poll?station=bar', [], 'GET')->json('orders.0');
        $kitchen = $this->send('/cp/kds/poll?station=kitchen', [], 'GET')->json('orders.0');
        $this->assertTrue($bar['station_done']);
        $this->assertFalse($kitchen['station_done']);
    }

    public function test_the_order_is_ready_once_every_station_is_done(): void
    {
        $order = $this->order();
        $this->send("/cp/kds/{$order->id}/status", ['status' => 'Ready', 'station' => 'bar'])->assertOk();
        $this->send("/cp/kds/{$order->id}/status", ['status' => 'Ready', 'station' => 'kitchen'])->assertOk()->assertJsonPath('status', 'Ready');

        $this->assertSame('Ready', $order->fresh()->status);
        $this->assertSame(0, OrderItem::where('order_id', $order->id)->whereNull('prepared_at')->count());
        $this->assertSame('Ready', \App\Models\OrderEvent::where("order_id", $order->id)->where('type', 'status')->latest('id')->value('to_value'));
    }

    public function test_a_station_cannot_finish_an_order_nobody_started(): void
    {
        $order = $this->order('Online', 'Pending', 'Cash');
        $this->assertSame('Pending', $order->status);

        $this->send("/cp/kds/{$order->id}/status", ['status' => 'Ready', 'station' => 'bar'])
            ->assertStatus(409)->assertJsonPath('message', 'An order that is "Pending" cannot be changed to "Ready".');
        $this->assertNull(OrderItem::where('order_id', $order->id)->value('prepared_at'));
    }

    public function test_the_main_screen_finishes_every_line_at_once(): void
    {
        $order = $this->order();
        $this->send("/cp/kds/{$order->id}/status", ['status' => 'Ready'])->assertOk()->assertJsonPath('status', 'Ready');

        $this->assertSame('Ready', $order->fresh()->status);
        $this->assertSame(0, OrderItem::where('order_id', $order->id)->whereNull('prepared_at')->count());
    }

    public function test_a_line_keeps_the_station_it_was_made_at(): void
    {
        $order = $this->order();
        $this->coffee->update(['station' => 'kitchen']);

        $this->assertSame(2, (int) OrderItem::where('order_id', $order->id)->where('station', 'bar')->sum('quantity'));
        $this->assertSame(['Cold Coffee'], $this->linesOn('/cp/kds/poll?station=bar'));
    }

    public function test_the_screen_changes_when_a_station_finishes_even_within_the_same_second(): void
    {
        $order = $this->order();
        $first = $this->send('/cp/kds/poll?station=bar', [], 'GET');
        $etag = $first->headers->get('ETag');
        $this->assertNotEmpty($etag);

        $this->send("/cp/kds/{$order->id}/status", ['status' => 'Ready', 'station' => 'bar'])->assertOk();

        $this->withHeaders(['If-None-Match' => $etag])->call('GET', $this->tenantUrl($this->cafe, '/cp/kds/poll?station=bar'))->assertOk();
        $this->actingAsTenant($this->cafe);
    }

    public function test_the_history_shows_when_each_station_finished(): void
    {
        $order = $this->order();
        $this->send("/cp/kds/{$order->id}/status", ['status' => 'Ready', 'station' => 'bar'])->assertOk();
        $this->send("/cp/kds/{$order->id}/status", ['status' => 'Ready', 'station' => 'kitchen'])->assertOk();
        app(OrderWorkflow::class)->move($order->fresh(), 'Served');

        $this->call('GET', $this->tenantUrl($this->cafe, '/cp/kds/history'))->assertOk()
            ->assertSee($order->order_number)->assertSee('Bar: ')->assertSee('Kitchen: ')->assertSee('Placed to ready');
        $this->actingAsTenant($this->cafe);
    }

    public function test_a_waiter_cannot_open_the_kitchen_screens(): void
    {
        $this->order();
        $this->as('Waiter');
        $this->send('/cp/kds/poll?station=bar', [], 'GET')->assertForbidden();
        $this->call('GET', $this->tenantUrl($this->cafe, '/cp/kds/history'))->assertForbidden();
    }
}
