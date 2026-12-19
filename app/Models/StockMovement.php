<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A quantity of an item or ingredient that went out (negative) or came back (positive). */
class StockMovement extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['item_id', 'ingredient_id', 'quantity', 'reason', 'order_id', 'user_id'];

    protected $casts = ['quantity' => 'float'];
}
