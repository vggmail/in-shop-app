<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One row per cafe: the rules for hours, overtime and late arrival. */
class HrSettings extends Model
{
    protected $table = 'hr_settings';

    protected $fillable = ['standard_hours', 'overtime_multiplier', 'overtime_after_minutes', 'late_after_minutes'];

    protected $casts = ['standard_hours' => 'float', 'overtime_multiplier' => 'float', 'overtime_after_minutes' => 'integer', 'late_after_minutes' => 'integer'];

    public static function current(): self
    {
        return self::orderBy('id')->first() ?? self::create(['standard_hours' => 8, 'overtime_multiplier' => 1, 'overtime_after_minutes' => 30, 'late_after_minutes' => 10]);
    }
}
