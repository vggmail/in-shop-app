<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class HappyHour extends Model
{
    use LogsActivity;

    protected $fillable = [
        'tenant_id',
        'name',
        'discount_percent',
        'start_time',
        'end_time',
        'days_of_week',
        'is_active'
    ];

    protected $casts = [
        'discount_percent' => 'decimal:2',
        'is_active' => 'boolean'
    ];

    /**
     * Check if this Happy Hour is currently active.
     */
    public function isActiveNow(): bool
    {
        if (!$this->is_active) {
            return false;
        }

        $days = array_map('trim', explode(',', $this->days_of_week));
        $time = now()->format('H:i:s');
        $today = in_array(now()->format('l'), $days, true);

        if ($this->start_time <= $this->end_time) {
            return $today && $time >= $this->start_time && $time <= $this->end_time;
        }

        // Past midnight, e.g. 22:00 to 02:00: the early hours belong to the day before
        return ($today && $time >= $this->start_time)
            || ($time <= $this->end_time && in_array(now()->subDay()->format('l'), $days, true));
    }
}
