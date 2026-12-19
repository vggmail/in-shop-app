<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\LogsActivity;
class ItemVariant extends Model {
    use LogsActivity, SoftDeletes; // old orders and recipes still point here

    protected static function loggedEvents(): array { return ['updated', 'deleted']; } // a new one belongs to the new item
    public function activityName(): ?string { return trim($this->name . ' (' . $this->item()->withTrashed()->value('name') . ')'); }

    protected $fillable = ["item_id", "name", "price", "sort_order", "is_available"];
    protected $casts = ["is_available" => "boolean"];
    public function item()
    {
        return $this->belongsTo(Item::class);
    }

    public function ingredients()
    {
        return $this->hasMany(ItemIngredient::class, 'variant_id');
    }
}