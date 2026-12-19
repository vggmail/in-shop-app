<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Payment extends Model {
    protected $fillable = ["order_id", "method", "amount", "date", "status", "transaction_id", "refund_id", "refund_status", "refund_amount"];
    protected $casts = ["paid_at" => "datetime", "refunded_at" => "datetime"];

    /** created_at is when the order was placed. paid_at and refunded_at follow the status, whoever changes it. */
    protected static function booted(): void {
        static::saving(function (Payment $payment) {
            if (! $payment->isDirty("status")) {
                return;
            }
            if ($payment->status === "Paid") {
                $payment->paid_at = now();
                $payment->refunded_at = null;
            } elseif ($payment->status === "Refunded") {
                $payment->paid_at ??= now();
                $payment->refunded_at = now();
                $payment->refund_amount ??= $payment->amount;
            } else {
                $payment->paid_at = $payment->refunded_at = null;
            }
        });
    }

    public function order() { return $this->belongsTo(Order::class); }
}
