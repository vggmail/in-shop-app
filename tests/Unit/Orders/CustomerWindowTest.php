<?php

namespace Tests\Unit\Orders;

use App\Models\Order;
use App\Services\Orders\ChangeNotAllowed;
use App\Services\Orders\CustomerWindow;
use App\Services\Orders\OrderStatus;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class CustomerWindowTest extends TestCase
{
    private function order(string $status = 'Pending', string $payment = 'Pending', string $source = 'Online', int $age = 0): Order
    {
        $order = (new Order)->forceFill(['status' => $status, 'payment_status' => $payment, 'source' => $source]);
        $order->created_at = now()->subSeconds($age);

        return $order;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 12:00:00');
    }

    public function test_it_is_open_for_exactly_sixty_seconds(): void
    {
        foreach ([0 => 60, 1 => 59, 59 => 1, 60 => 0, 61 => 0, 9999 => 0] as $age => $left) {
            $this->assertSame($left, CustomerWindow::secondsLeft($this->order(age: $age)), "after $age s");
            $this->assertSame($left > 0, CustomerWindow::canCancel($this->order(age: $age)));
            $this->assertSame($left > 0, CustomerWindow::canEdit($this->order(age: $age)));
        }
    }

    public function test_only_an_order_that_nobody_cooks_yet_can_be_changed(): void
    {
        foreach ([...OrderStatus::FLOW, ...OrderStatus::VOID, OrderStatus::PENDING_PAYMENT] as $status) {
            $this->assertSame(in_array($status, ['Pending', 'Accepted', 'Pending Payment'], true), CustomerWindow::canCancel($this->order($status)), $status);
            $this->assertSame(in_array($status, ['Pending', 'Accepted'], true), CustomerWindow::canEdit($this->order($status)), $status);
        }
        $this->assertFalse(CustomerWindow::canCancel($this->order(source: 'POS')));
    }

    public function test_a_paid_order_can_be_cancelled_but_not_edited(): void
    {
        $this->assertTrue(CustomerWindow::canCancel($this->order(payment: 'Paid')));
        $this->expectException(ChangeNotAllowed::class);
        $this->expectExceptionMessage('paid online');
        CustomerWindow::ensureCanEdit($this->order(payment: 'Paid'));
    }
}
