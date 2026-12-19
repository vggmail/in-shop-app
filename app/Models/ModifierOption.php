<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\LogsActivity;

class ModifierOption extends Model
{
    use LogsActivity, SoftDeletes; // old orders still point here

    protected static function loggedEvents(): array
    {
        return ['updated', 'deleted']; // a new one belongs to the new group
    }

    protected $fillable = ['modifier_group_id', 'name', 'price', 'is_available', 'sort_order'];

    protected $casts = ['is_available' => 'boolean'];

    public function group()
    {
        return $this->belongsTo(ModifierGroup::class, 'modifier_group_id');
    }
}
