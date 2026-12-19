<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class ItemExtra extends Model {
    use SoftDeletes; // old orders and recipes still point here
    protected $fillable = ["item_id", "name", "price", "sort_order", "is_available"];
    protected $casts = ["is_available" => "boolean"];
    public function item() { return $this->belongsTo(Item::class); }
}