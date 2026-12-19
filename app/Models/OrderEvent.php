<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One line of an order's history. Never changed after it is written. */
class OrderEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['order_id', 'type', 'from_value', 'to_value', 'note', 'user_id', 'actor'];

    public static function log(Order $order, string $type, ?string $from, ?string $to, ?string $note = null, ?string $actor = null): self
    {
        return self::create([
            'order_id' => $order->id,
            'type' => $type,
            'from_value' => $from,
            'to_value' => $to,
            'note' => $note === null ? null : mb_substr($note, 0, 255),
            'user_id' => $actor === null ? auth()->id() : null,
            'actor' => $actor ?? auth()->user()?->name ?? 'System',
        ]);
    }
}
