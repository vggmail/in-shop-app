<?php

namespace App\Models;

use App\Models\Concerns\HasMenuOrder;
use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Add-ons shared by several items, with how many a customer must / may choose. */
class ModifierGroup extends Model
{
    use HasMenuOrder, LogsActivity, SoftDeletes;

    protected $fillable = ['name', 'min_select', 'max_select', 'sort_order'];

    protected $casts = ['min_select' => 'integer', 'max_select' => 'integer'];

    public function options()
    {
        return $this->hasMany(ModifierOption::class)->orderBy('sort_order')->orderBy('id');
    }

    public function items()
    {
        return $this->belongsToMany(Item::class);
    }

    /** The rule in words, e.g. "Choose 1" or "Choose up to 3". */
    public function getRuleTextAttribute(): string
    {
        [$min, $max] = [$this->min_select, $this->max_select];

        return match (true) {
            $min === 0 && $max === null => 'Optional',
            $min === 0 => "Choose up to $max",
            $max === null => "Choose at least $min",
            $min === $max => "Choose $min",
            default => "Choose $min to $max",
        };
    }
}
