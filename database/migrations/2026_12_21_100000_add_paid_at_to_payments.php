<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * When the money came in, and when it went back. A payments row is written with
 * the order, so its created_at is the time of the order, not of the payment.
 *
 * Old rows: the time of the "Paid" entry in the order history, else the time of the
 * row. Additive; running it again changes nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('payments')) {
            return;
        }
        if (! Schema::hasColumn('payments', 'paid_at')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->timestamp('paid_at')->nullable()->index();
                $table->timestamp('refunded_at')->nullable()->index();
            });
        }

        $this->backfill();
    }

    public function backfill(): void
    {
        DB::table('payments')->whereIn('status', ['Paid', 'Refunded'])->whereNull('paid_at')->orderBy('id')->chunkById(200, function ($payments) {
            $events = Schema::hasTable('order_events')
                ? DB::table('order_events')->where('type', 'payment')->whereIn('order_id', $payments->pluck('order_id'))->orderBy('id')->get()->groupBy('order_id')
                : collect();

            foreach ($payments as $payment) {
                $history = $events->get($payment->order_id, collect());
                $refunded = $payment->status === 'Refunded';
                DB::table('payments')->where('id', $payment->id)->update([
                    'paid_at' => $history->where('to_value', 'Paid')->last()?->created_at ?? $payment->created_at,
                    'refunded_at' => $refunded ? ($history->where('to_value', 'Refunded')->last()?->created_at ?? $payment->updated_at) : null,
                    'refund_amount' => $refunded ? ($payment->refund_amount ?? $payment->amount) : $payment->refund_amount,
                    'updated_at' => $payment->updated_at,
                ]);
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('payments', 'paid_at')) {
            Schema::table('payments', fn (Blueprint $table) => $table->dropColumn(['paid_at', 'refunded_at']));
        }
    }
};
