<?php

namespace Tests\Unit\Orders;

use App\Services\Orders\InvalidStatusChange;
use App\Services\Orders\OrderStatus as S;
use PHPUnit\Framework\TestCase;

class OrderStatusTest extends TestCase
{
    public function test_forward_steps_may_be_skipped_but_not_reversed(): void
    {
        foreach (S::FLOW as $i => $from) {
            foreach (S::FLOW as $j => $to) {
                $undo = [$from, $to] === [S::READY, S::PREPARING] || [$from, $to] === [S::SERVED, S::READY];
                $this->assertSame($j > $i || $undo, S::canMove($from, $to), "$from > $to");
            }
        }
    }

    public function test_closed_orders_stay_closed_and_open_ones_can_be_cancelled(): void
    {
        $this->assertSame([], S::next(S::COMPLETED));
        $this->assertSame([], S::next(S::CANCELLED));
        foreach ([...S::OPEN, ...S::UNPAID_ONLINE] as $status) {
            $this->assertTrue(S::canMove($status, S::CANCELLED), $status);
        }
    }

    public function test_an_unpaid_online_order_cannot_jump_to_the_end(): void
    {
        $this->assertTrue(S::canMove(S::PENDING_PAYMENT, S::PENDING));
        $this->assertTrue(S::canMove(S::PAYMENT_FAILED, S::PENDING));
        $this->assertFalse(S::canMove(S::PENDING_PAYMENT, S::COMPLETED));
        $this->assertFalse(S::canMove(S::PENDING, S::PENDING_PAYMENT));
        $this->assertFalse(S::canMove(S::PREPARING, S::PAYMENT_FAILED));
    }

    public function test_unknown_values(): void
    {
        $this->assertFalse(S::canMove(S::PENDING, 'Hacked'));
        $this->assertTrue(S::canMove('On the way', S::COMPLETED), 'a status from before this list can still be closed');
    }

    public function test_labels_and_messages(): void
    {
        $this->assertSame(['Served', 'Handed over', 'Out for delivery', 'Ready'],
            [S::label(S::SERVED, 'Dine-in'), S::label(S::SERVED, 'Takeaway'), S::label(S::SERVED, 'Home Delivery'), S::label(S::READY, 'Takeaway')]);
        $this->assertSame('This order is already completed.', (new InvalidStatusChange(S::COMPLETED, S::READY))->getMessage());
        $this->assertStringContainsString('"Preparing" cannot be changed to "Pending"', (new InvalidStatusChange(S::PREPARING, S::PENDING))->getMessage());
    }
}
