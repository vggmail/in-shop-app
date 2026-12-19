<?php

namespace Tests\Feature\Realtime;

use App\Models\Order;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Carbon;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/**
 * Step 1.7: live screens poll through one client (public/js/realtime.js) and
 * the server answers "304 Not Modified" while nothing on that screen changed.
 */
class PollingTest extends TestCase
{
    use InteractsWithTenancy;

    private Tenant $cafe;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cafe = $this->createTenant('cafea');
        $this->actingAsTenant($this->cafe);
        \App\Authorization\RolePermissionSync::run();
        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'Admin')->value('id')]);
    }

    private function order(string $status = 'Preparing', string $payment = 'Pending'): Order
    {
        static $n = 0;
        $n++;

        return Order::create([
            'order_number' => 'ORD-TEST-'.$n, 'token_number' => 100 + $n, 'order_type' => 'Takeaway',
            'source' => 'Online', 'total_amount' => 50, 'grand_total' => 50, 'payment_method' => 'Cash',
            'payment_status' => $payment, 'status' => $status, 'note' => '<img src=x onerror=alert(1)>',
        ]);
    }

    private function poll(string $path, ?string $etag = null)
    {
        $headers = ['Accept' => 'application/json'];
        if ($etag) {
            $headers['If-None-Match'] = $etag;
        }

        return $this->actingAs($this->admin)->get($this->tenantUrl($this->cafe, $path), $headers);
    }

    /** @return array<string, array{0: string}> */
    public static function screens(): array
    {
        return ['kitchen' => ['/cp/kds/poll'], 'counter' => ['/cp/cds/poll'], 'order badge' => ['/cp/orders/check-pending']];
    }

    /** @dataProvider screens */
    public function test_unchanged_screen_gets_304_and_a_change_gets_new_data(string $path): void
    {
        $order = $this->order();

        $first = $this->poll($path)->assertOk();
        $etag = $first->headers->get('ETag');
        $this->assertNotEmpty($etag);

        $this->poll($path, $etag)->assertStatus(304)->assertHeader('ETag', $etag);
        $this->assertSame('', $this->poll($path, $etag)->getContent(), '304 carries no body');

        // A new order shows up on every screen
        Carbon::setTestNow(now()->addSecond());
        $this->order();
        $changed = $this->poll($path, $etag)->assertOk();
        $this->assertNotSame($etag, $changed->headers->get('ETag'));
        Carbon::setTestNow();
    }

    public function test_kitchen_and_counter_see_a_status_or_payment_change(): void
    {
        $order = $this->order();
        $kds = $this->poll('/cp/kds/poll')->headers->get('ETag');
        $cds = $this->poll('/cp/cds/poll')->headers->get('ETag');

        // Same second, so updated_at alone would not show it: the status must
        Order::whereKey($order->id)->update(['status' => 'Ready']);
        $this->poll('/cp/kds/poll', $kds)->assertOk()->assertJsonPath('orders.0.status', 'Ready');

        $cds2 = $this->poll('/cp/cds/poll', $cds)->assertOk()->headers->get('ETag');
        Order::whereKey($order->id)->update(['payment_status' => 'Paid']);
        $this->poll('/cp/cds/poll', $cds2)->assertOk()->assertJsonPath('orders.0.payment_status', 'Paid');
    }

    public function test_screens_use_the_shared_live_feed(): void
    {
        $page = $this->actingAs($this->admin)->get($this->tenantUrl($this->cafe, '/cp/dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('js/realtime.js', $page);
        $this->assertStringContainsString('window.AppRealtimeConfig', $page);
        $this->assertStringContainsString("AppRealtime.subscribe('orders-badge'", $page);

        $kds = $this->actingAs($this->admin)->get($this->tenantUrl($this->cafe, '/cp/kds'))->assertOk()->getContent();
        $this->assertStringContainsString("AppRealtime.subscribe('kds'", $kds);
        $this->assertStringNotContainsString('setInterval(pollNewOrders', $kds);

        $cds = $this->actingAs($this->admin)->get($this->tenantUrl($this->cafe, '/cp/cds'))->assertOk()->getContent();
        $this->assertStringContainsString("AppRealtime.subscribe('cds'", $cds);
        $this->assertStringNotContainsString('setInterval(pollCDS', $cds);
    }

    public function test_kitchen_cards_escape_customer_text(): void
    {
        $src = file_get_contents(resource_path('views/admin/kds/index.blade.php'));

        $this->assertStringContainsString('${esc(o.note)}', $src);
        $this->assertStringContainsString('esc(item.name)', $src);
        $this->assertStringContainsString('esc(o.customer)', $src);
        $this->assertStringNotContainsString('${o.note}', $src);
    }
}
