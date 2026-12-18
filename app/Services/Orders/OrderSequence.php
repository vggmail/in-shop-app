<?php

namespace App\Services\Orders;

use App\Models\Order;
use Illuminate\Support\Facades\DB;

/**
 * Hands out order numbers and token numbers without collisions.
 *
 * lockDay() locks today's row in order_sequences for the rest of the current
 * transaction, so two orders created at the same moment are numbered one
 * after the other instead of picking the same number. Call it first inside the
 * order's transaction; the lock is released on commit or rollback, and a
 * rollback also gives the number back (no gaps from failed orders).
 */
class OrderSequence
{
    public const SCOPE = 'order';

    /** Makes every other order wait until this transaction ends. Returns the last number given out. */
    public function lock(): int
    {
        $this->assertInTransaction();
        DB::table('order_sequences')->insertOrIgnore(['scope' => self::SCOPE, 'period' => now()->format('Y-m-d'), 'last_value' => 0]);

        return (int) $this->today()->lockForUpdate()->value('last_value');
    }

    private function today(): \Illuminate\Database\Query\Builder
    {
        return DB::table('order_sequences')->where('scope', self::SCOPE)->where('period', now()->format('Y-m-d'));
    }

    /** Lock today's sequence row and return the next order number, e.g. ORD-20261217-0001. */
    public function nextOrderNumber(): string
    {
        $next = $this->lock() + 1;
        $this->today()->update(['last_value' => $next]);

        return sprintf('ORD-%s-%04d', now()->format('Ymd'), $next);
    }

    /**
     * Lowest token from the cafe's starting token that no open order holds.
     * Must run after nextOrderNumber() in the same transaction (it relies on that lock).
     */
    public function nextToken(int $startToken): int
    {
        $this->assertInTransaction();

        $active = Order::whereNotIn('status', OrderStatus::CLOSED)
            // A failed payment may still be tried again, but not days later
            ->where(fn ($q) => $q->where('status', '<>', OrderStatus::PAYMENT_FAILED)->orWhere('created_at', '>=', now()->subDay()))
            ->whereNotNull('token_number')
            ->sharedLock() // read the latest committed rows, not an older snapshot
            ->pluck('token_number')
            ->map(fn ($t) => (int) $t)
            ->flip();

        $token = max(1, $startToken);
        while ($active->has($token)) {
            $token++;
        }

        return $token;
    }

    private function assertInTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Order numbers must be taken inside the order\'s database transaction.');
        }
    }
}
