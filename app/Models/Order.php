<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\LogsActivity;

class Order extends Model {
    use LogsActivity, SoftDeletes;
    protected $fillable = ["order_number", "token_number", "customer_id", "coupon_id", "order_type", "table_number", "table_id", "delivery_address", "total_amount", "discount_amount", "grand_total", "payment_method", "payment_status", "status", "note", "source", "idempotency_key", "idempotency_hash"];
    protected $hidden = ["idempotency_hash"];

    /** Set (not saved) when createOrder returned an existing order for a repeated submit. */
    public bool $idempotentReplay = false;

    public function customer() { return $this->belongsTo(Customer::class); }
    public function table() { return $this->belongsTo(RestaurantTable::class, "table_id")->withTrashed(); }
    public function items() { return $this->hasMany(OrderItem::class); }
    public function payments() { return $this->hasMany(Payment::class); }
}