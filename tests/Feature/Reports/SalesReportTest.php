<?php

namespace Tests\Feature\Reports;

use App\Models\Item;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Services\Payments\OrderPaymentRecorder;
use App\Services\Reports\SalesReport;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Staff\StaffTestCase;

class SalesReportTest extends StaffTestCase
{
    private int $n = 0;

    /** An order placed at $at; with $paidAt it is paid at that time. */
    private function order(string $at, float $total, array $values = [], string $method = 'Cash', ?string $paidAt = null): Order
    {
        $now = now();
        $this->travelTo(Carbon::parse($at));
        $order = Order::create($values + ['order_number' => 'R'.(++$this->n), 'order_type' => 'Takeaway', 'total_amount' => $total, 'discount_amount' => 0, 'grand_total' => $total - ($values['discount_amount'] ?? 0),
            'payment_method' => $method, 'payment_status' => 'Pending', 'status' => 'Pending', 'source' => 'POS']);
        Payment::create(['order_id' => $order->id, 'method' => $method, 'amount' => $order->grand_total, 'date' => now()->toDateString(), 'status' => 'Pending']);
        if ($paidAt) {
            $this->travelTo(Carbon::parse($paidAt));
            Payment::where('order_id', $order->id)->sole()->update(['status' => 'Paid']);
            $order->update(['payment_status' => 'Paid']);
        }
        $this->travelTo($now);

        return $order;
    }

    public function test_today_keeps_orders_and_money_apart(): void
    {
        $this->order('2026-12-19 09:00', 100, ['discount_amount' => 10], 'Cash', '2026-12-19 09:30');
        $this->order('2026-12-19 10:00', 200, [], 'UPI', '2026-12-19 10:05');
        $this->order('2026-12-19 10:30', 50, [], 'PayU', '2026-12-19 10:31');
        $this->order('2026-12-19 11:00', 300); // not paid
        $this->order('2026-12-18 22:00', 400, [], 'Cash', '2026-12-19 08:00'); // yesterday's order, paid today
        $this->order('2026-12-19 11:10', 999, ['status' => 'Cancelled']);
        $this->order('2026-12-19 11:20', 777, ['status' => 'Pending Payment']); // online payment never finished
        $this->order('2026-12-19 11:25', 666, ['status' => 'Payment Failed']);

        $t = app(SalesReport::class)->today();
        $this->assertEquals([4, 650, 10, 640, 300, 1, 999], [$t['orders'], $t['gross'], $t['discount'], $t['net'], $t['pending'], $t['cancelled'], $t['cancelled_value']]);
        $this->assertEquals([490, 200, 50, 740, 0, 0], [$t['cash'], $t['upi'], $t['other'], $t['collected'], $t['refunded'], $t['tax']]);
    }

    public function test_a_refund_is_counted_on_its_own_day(): void
    {
        $order = $this->order('2026-12-17 10:00', 500, [], 'Cash', '2026-12-17 10:10');
        app(OrderPaymentRecorder::class)->correct($order, 'Refunded');

        $days = app(SalesReport::class)->days(Carbon::parse('2026-12-17'), now());
        $this->assertEquals([500, 0, 0], [$days['2026-12-17']['collected'], $days['2026-12-17']['refunded'], $days['2026-12-17']['net']]);
        $this->assertEquals([0, 500], [$days['2026-12-19']['collected'], $days['2026-12-19']['refunded']]);
    }

    public function test_the_live_figures_answer_304_until_something_changes(): void
    {
        $this->order('2026-12-19 09:00', 100);
        $first = $this->send('/cp/live-income', [], 'GET')->assertOk()->assertJson(['orders' => 1, 'pending' => 100, 'collected' => 0]);
        $this->getJson($this->tenantUrl($this->cafe, '/cp/live-income'), ['If-None-Match' => $first->headers->get('ETag')])->assertStatus(304);
        $this->actingAsTenant($this->cafe);
        $this->order('2026-12-19 11:00', 60, [], 'UPI', '2026-12-19 11:01');
        $this->send('/cp/live-income', [], 'GET')->assertOk()->assertJson(['orders' => 2, 'upi' => 60]);

        $this->page('/cp/dashboard')->assertOk()->assertSee('Today, live')->assertSee('160.00');
        $this->page('/cp/dashboard?tab=classic')->assertOk()->assertSee('Today, live');
        $this->as('Waiter');
        $this->send('/cp/live-income', [], 'GET')->assertForbidden();
    }

    public function test_the_daily_report_and_its_file(): void
    {
        $this->order('2026-12-10 10:00', 120, [], 'Cash', '2026-12-10 10:00');
        $this->order('2026-12-12 10:00', 80, [], 'UPI', '2026-12-12 10:00');
        $this->order('2026-12-13 00:00:01', 1000, [], 'UPI', '2026-12-13 00:00:01'); // outside

        $this->as('Accountant');
        $this->page('/cp/reports/daily?from=2026-12-10&to=2026-12-12')->assertOk()->assertSee('200.00')->assertDontSee('1,000.00');
        $lines = explode("\n", trim($this->page('/cp/reports/daily?from=2026-12-10&to=2026-12-12&export=csv')->assertOk()->streamedContent()));
        $this->assertCount(5, $lines, 'head, three days, total');
        $this->assertStringStartsWith('2026-12-10,1,120,0,120,0,0,0,120,0,0,120,0,0', $lines[1]);
        $this->assertStringStartsWith('2026-12-11,0,0', $lines[2]);
        $this->assertStringStartsWith('Total,2,200', $lines[4]);

        $this->page('/cp/reports/daily?from=2020-01-01&to=2026-12-12')->assertRedirect();
        $this->page('/cp/reports/daily')->assertOk();
        foreach (['classic', 'analytics'] as $tab) {
            $this->page("/cp/reports?tab={$tab}")->assertOk()->assertSee('Week-wise');
        }
        $this->as('Cashier');
        $this->page('/cp/reports/daily')->assertForbidden();
    }

    public function test_the_week_is_compared_with_the_same_days_before(): void
    {
        $category = \App\Models\Category::create(['name' => 'Food', 'slug' => 'food', 'status' => 'Active']);
        $item = Item::create(['name' => 'Burger', 'category_id' => $category->id, 'price' => 50, 'status' => 'Active']);
        $order = $this->order('2026-12-14 10:00', 150, [], 'Cash', '2026-12-14 10:00'); // Monday of this week
        OrderItem::create(['order_id' => $order->id, 'item_id' => $item->id, 'item_name' => 'Burger', 'price' => 50, 'quantity' => 3, 'total' => 150]);
        $void = $this->order('2026-12-15 10:00', 500, ['status' => 'Cancelled']);
        OrderItem::create(['order_id' => $void->id, 'item_id' => $item->id, 'item_name' => 'Burger', 'price' => 50, 'quantity' => 10, 'total' => 500]);
        $this->order('2026-12-08 10:00', 100); // Tuesday before
        $this->order('2026-12-13 10:00', 900); // Sunday before: that day has not come yet this week

        $page = $this->page('/cp/reports/weekly')->assertOk()->assertSee('14 Dec')->assertSee('Same days last week: ₹100.00 (+50%)');
        $page->assertViewHas('items', fn ($items) => $items->count() === 1 && (int) $items[0]->quantity === 3);
        $page->assertViewHas('weeks', fn ($weeks) => $weeks->count() === 8);
        $this->page('/cp/reports/weekly?date=2026-12-09')->assertOk()->assertSee('1,000.00')->assertSee('Week before: ₹0.00');
        $this->assertStringContainsString('Total,1,150', $this->page('/cp/reports/weekly?export=csv')->streamedContent());
    }

    public function test_old_payments_get_their_time_from_the_order_history(): void
    {
        $order = $this->order('2026-12-10 10:00', 100, [], 'Cash', '2026-12-10 12:00');
        $plain = $this->order('2026-12-11 10:00', 100, [], 'Cash', '2026-12-11 10:00');
        DB::table('order_events')->insert(['order_id' => $order->id, 'type' => 'payment', 'from_value' => 'Pending', 'to_value' => 'Paid', 'created_at' => '2026-12-10 12:30:00']);
        DB::table('payments')->update(['paid_at' => null]);

        $migration = require database_path('migrations/2026_12_21_100000_add_paid_at_to_payments.php');
        $migration->up();
        $migration->up();
        $this->assertSame('2026-12-10 12:30:00', DB::table('payments')->where('order_id', $order->id)->value('paid_at'));
        $this->assertSame('2026-12-11 10:00:00', DB::table('payments')->where('order_id', $plain->id)->value('paid_at'));
    }
}
