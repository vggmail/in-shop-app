<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class OrderItemExtra extends Model {
    protected $fillable = ["order_item_id", "item_extra_id", "modifier_option_id", "price", "name"];
    public function extra() { return $this->belongsTo(ItemExtra::class, "item_extra_id")->withTrashed(); }
    public function getDisplayNameAttribute(): string { return $this->name ?? $this->extra?->name ?? 'Extra'; }
}