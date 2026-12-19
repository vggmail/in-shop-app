<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** How much of an ingredient one add-on uses. Belongs to an item's own add-on or to an option of a shared group. */
class AddonIngredient extends Model
{
    protected $fillable = ['item_extra_id', 'modifier_option_id', 'ingredient_id', 'quantity'];

    protected $casts = ['quantity' => 'decimal:3'];

    public function ingredient()
    {
        return $this->belongsTo(Ingredient::class)->withTrashed();
    }

    /** "extra-5" or "option-9", as the recipe form names it. */
    public function getAddonKeyAttribute(): string
    {
        return $this->item_extra_id ? "extra-{$this->item_extra_id}" : "option-{$this->modifier_option_id}";
    }
}
