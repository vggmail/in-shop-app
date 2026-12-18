<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ModifierOption extends Model
{
    use SoftDeletes; // old orders still point here

    protected $fillable = ['modifier_group_id', 'name', 'price', 'is_available', 'sort_order'];

    protected $casts = ['is_available' => 'boolean'];

    public function group()
    {
        return $this->belongsTo(ModifierGroup::class, 'modifier_group_id');
    }
}
