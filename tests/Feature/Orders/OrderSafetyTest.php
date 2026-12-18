<?php

namespace Tests\Feature\Orders;

use App\Models\Category;
use App\Models\Item;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Orders\OrderSequence;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/**
 * Step 1.6: order numbers and tokens never collide, and a repeated submit
 * (double click, retry, lost response) never creates a second order.
 */
class OrderSafetyTest extends TestCase
{
    use InteractsWithTenancy;

    private Tenant $cafe;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(); // WhatsApp / mail side calls never leave the test
        $this->cafe = $this->createTenant('cafea');
        $this->actingAsTenant($this->cafe);
        \App\Authorization\RolePermissionSync::run();
        $this->cashier = User::factory()->create(['role_id' => Role::where('name', 'Cashier')->value('id')]);
        \App\Models\Shift::create(['user_id' => $this->cashier->id, 'opening_balance' => 0, 'status' => 'Open', 'opened_at' => now()]); // POS needs an open shift
        Carbon::setTestNow('2026-12-17 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function item(int $stock = 10, float $price = 50): Item
    {
        $category = Category::firstOrCreate(['slug' => 'drinks'], ['name' => 'Drinks']);

        return Item::create([
            'category_id' => $category->id, 'name' => 'Coffee '.uniqid(), 'slug' => 'coffee-'.uniqid(),
            'price' => $price, 'stock_quantity' => $stock, 'is_available' => true,
        ]);
    }

    private function payload(Item $item, int $qty = 1): array
    {
        $total = $item->price * $qty;

        return [
            'order_type' => 'Takeaway', 'payment_method' => 'Cash',
            'items' => [['item_id' => $item->id, 'quantity' => $qty, 'price' => $item->price, 'total' => $total]],
            'total_amount' => $total, 'grand_total' => $total,
        ];
    }

    private function placePos(array $payload, ?string $key = null)
    {
        $headers = ['Accept' => 'application/json'];
        if ($key !== null) {
            $headers['Idempotency-Key'] = $key;
        }

        return $this->actingAs($this->cashier)
            ->postJson($this->tenantUrl($this->cafe, '/cp/pos/store'), $payload, $headers);
    }

    // ---- order numbers ---------------------------------------------------

    public function test_order_numbers_follow_a_daily_sequence(): void
    {
        $item = $this->item();

        $this->placePos($this->payload($item))->assertOk()->assertJsonPath('order_number', 'ORD-20261217-0001');
        $this->placePos($this->payload($item))->assertOk()->assertJsonPath('order_number', 'ORD-20261217-0002');

        Carbon::setTestNow('2026-12-18 09:00:00');
        $this->placePos($this->payload($item))->assertOk()->assertJsonPath('order_number', 'ORD-20261218-0001');
    }

    public function test_a_failed_order_gives_its_number_back(): void
    {
        $item = $this->item(stock: 1);

        $this->placePos($this->payload($item, qty: 5))->assertStatus(422); // out of stock: rolled back
        $this->assertSame(0, Order::count());

        $this->placePos($this->payload($item))->assertOk()->assertJsonPath('order_number', 'ORD-20261217-0001');
    }

    public function test_numbers_can_only_be_taken_inside_the_order_transaction(): void
    {
        $this->expectException(\LogicException::class);
        app(OrderSequence::class)->nextOrderNumber();
    }

    public function test_a_second_order_waits_for_the_first_ones_number(): void
    {
        // Connection A takes today's number and keeps its transaction open...
        DB::beginTransaction();
        app(OrderSequence::class)->nextOrderNumber();

        // ...connection B (another request at the same moment) cannot take one until A finishes.
        config(['database.connections.tenant_b' => config('database.connections.tenant')]);
        $b = DB::connection('tenant_b');
        $b->statement('SET SESSION innodb_lock_wait_timeout = 1');
        $b->beginTransaction();
        try {
            $b->table('order_sequences')->where('scope', 'order')->where('period', '2026-12-17')->lockForUpdate()->first();
            $this->fail('the second writer should have had to wait for the lock');
        } catch (QueryException $e) {
            $this->assertStringContainsString('Lock wait timeout', $e->getMessage());
        } finally {
            $b->rollBack();
            DB::rollBack();
            DB::purge('tenant_b');
        }
    }

    // ---- tokens ------------------------------------------------------------

    public function test_tokens_are_unique_among_open_orders_and_reused_once_closed(): void
    {
        $item = $this->item();
        $start = (int) ($this->cafe->starting_token ?: 100);

        $first = $this->placePos($this->payload($item))->assertOk()->json('data.token_number');
        $second = $this->placePos($this->payload($item))->assertOk()->json('data.token_number');
        $this->assertSame([$start, $start + 1], [$first, $second]);

        Order::where('token_number', $first)->update(['status' => 'Completed']);
        $this->assertSame($start, $this->placePos($this->payload($item))->assertOk()->json('data.token_number'));
    }

    // ---- idempotency -------------------------------------------------------

    public function test_the_same_submit_twice_creates_one_order(): void
    {
        $item = $this->item(stock: 10);
        $key = 'pos-key-123456';

        $first = $this->placePos($this->payload($item, 2), $key)->assertOk()->assertJsonPath('replayed', false);
        $second = $this->placePos($this->payload($item, 2), $key)->assertOk()
            ->assertJsonPath('replayed', true)
            ->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame($first->json('order_id'), $second->json('order_id'));
        $this->assertSame(1, Order::count());
        $this->assertSame(1, Payment::count());
        $this->assertSame(8, $item->fresh()->stock_quantity, 'stock taken once');
    }

    public function test_the_same_key_with_a_different_cart_is_refused(): void
    {
        $item = $this->item();
        $this->placePos($this->payload($item, 1), 'pos-key-abcdef')->assertOk();

        $this->placePos($this->payload($item, 3), 'pos-key-abcdef')
            ->assertStatus(409)
            ->assertJsonPath('status', false);
        $this->assertSame(1, Order::count());
    }

    public function test_submits_without_a_key_still_work_as_before(): void
    {
        $item = $this->item();
        $this->placePos($this->payload($item))->assertOk();
        $this->placePos($this->payload($item))->assertOk();

        $this->assertSame(2, Order::count());
    }

    public function test_a_malformed_key_is_rejected(): void
    {
        $this->placePos($this->payload($this->item()), 'bad key!')->assertStatus(422);
        $this->assertSame(0, Order::count());
    }

    public function test_storefront_checkout_sent_twice_creates_one_order(): void
    {
        $item = $this->item();
        $form = [
            'customer_name' => 'Asha', 'customer_phone' => '9876543210',
            'order_type' => 'Takeaway', 'payment_method' => 'Cash',
            'items' => json_encode([['item_id' => $item->id, 'quantity' => 1, 'price' => 50, 'total' => 50]]),
            'total_amount' => 50, 'grand_total' => 50,
            'idempotency_key' => 'checkout-key-777',
        ];

        $a = $this->postJson($this->tenantUrl($this->cafe, '/place-order'), $form)->assertOk();
        $b = $this->postJson($this->tenantUrl($this->cafe, '/place-order'), $form)->assertOk();

        $this->assertSame($a->json('order_number'), $b->json('order_number'));
        $this->assertSame(1, Order::count());
    }

    public function test_order_pages_send_the_key(): void
    {
        foreach (['admin/pos/index', 'admin/pos/express', 'welcome'] as $view) {
            $src = file_get_contents(resource_path("views/{$view}.blade.php"));
            $this->assertStringContainsString('AppIdempotency.key(', $src, $view);
            $this->assertStringContainsString('AppIdempotency.reset(', $src, $view);
        }
    }
}
