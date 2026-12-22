<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\LogsActivity;

class Order extends Model {
    use LogsActivity, SoftDeletes;
    protected $fillable = ["order_number", "token_number", "customer_id", "coupon_id", "order_type", "table_number", "table_id", "delivery_address", "total_amount", "discount_amount", "tax_amount", "tax_included", "grand_total", "payment_method", "payment_status", "status", "note", "source", "idempotency_key", "idempotency_hash"];
    protected $hidden = ["idempotency_hash"];
    protected $casts = ["tax_included" => "boolean"];

    /** Set (not saved) when createOrder returned an existing order for a repeated submit. */
    public bool $idempotentReplay = false;

    public function activityName(): ?string { return $this->order_number; }

    public function customer() { return $this->belongsTo(Customer::class); }
    public function table() { return $this->belongsTo(RestaurantTable::class, "table_id")->withTrashed(); }
    public function items() { return $this->hasMany(OrderItem::class); }
    public function payments() { return $this->hasMany(Payment::class); }
    public function events() { return $this->hasMany(OrderEvent::class)->orderBy("id"); }

    public function getStatusLabelAttribute(): string { return \App\Services\Orders\OrderStatus::label($this->status, $this->order_type); }

    /** GST for the bill: [[label, amount], ...], empty without GST. */
    public function gstLines(): array { return \App\Services\Orders\Gst::billLines($this); }

    /** Online orders the staff still has to do something for (bell and sidebar badge). */
    public function scopeOpenOnline($query) { return $query->where("source", "Online")->whereIn("status", \App\Services\Orders\OrderStatus::OPEN); }
}