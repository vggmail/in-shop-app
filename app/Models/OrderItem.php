<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class OrderItem extends Model {
    protected $fillable = ["order_id", "item_id", "item_variant_id", "price", "quantity", "total", "item_name", "variant_name", "default_size", "gst_rate", "station", "prepared_at"];

    protected $casts = ["prepared_at" => "datetime"];
    public function order() { return $this->belongsTo(Order::class); }
    public function item() { return $this->belongsTo(Item::class); }
    public function variant() { return $this->belongsTo(ItemVariant::class, "item_variant_id")->withTrashed(); }
    public function extras() { return $this->hasMany(OrderItemExtra::class); }

    // Names as sold. A line without a snapshot falls back to the menu.
    public function getDisplayNameAttribute(): string {
        return $this->item_name ?? $this->item?->name ?? 'Item #' . $this->item_id;
    }

    public function getDisplayVariantAttribute(): ?string {
        return $this->variant_name ?? $this->variant?->name;
    }

    /** The item's own size ("500ml"), only when no variant was chosen. */
    public function getDisplaySizeAttribute(): ?string {
        if ($this->display_variant) {
            return null;
        }

        return ($this->item_name !== null ? $this->default_size : $this->item?->default_size) ?: null;
    }

    public function getExtraNamesAttribute(): string {
        return $this->extras->map(fn ($e) => $e->display_name)->join(', ');
    }
}