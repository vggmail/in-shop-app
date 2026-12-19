<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\LogsActivity;

class Coupon extends Model {
    use LogsActivity, SoftDeletes;

    public function activityName(): ?string { return $this->code; }

    protected $fillable = ["code", "discount_percentage", "expiry_date", "min_bill_amount", "coupon_type", "show_on_home"];

    /** Why this coupon cannot be used on a bill of this amount, or null. */
    public function problemFor(float $subtotal): ?string {
        if ($this->expiry_date && $this->expiry_date < date('Y-m-d')) {
            return "This coupon has expired on " . $this->expiry_date;
        }

        return $this->min_bill_amount > $subtotal ? "Minimum bill amount required: ₹" . number_format($this->min_bill_amount, 2) : null;
    }

    /** Never more than the bill itself. */
    public function discountOn(float $subtotal): float {
        return round($subtotal * min(100, max(0, (float) $this->discount_percentage)) / 100, 2);
    }
}
