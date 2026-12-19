<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalaryAdjustment extends Model
{
    public const BONUS = 'Bonus';
    public const DEDUCTION = 'Deduction';
    public const ADVANCE = 'Advance';
    public const TYPES = [self::BONUS, self::DEDUCTION, self::ADVANCE];

    protected $fillable = ['employee_id', 'month', 'type', 'amount', 'note', 'carried_from_slip_id', 'created_by'];

    protected $casts = ['amount' => 'float'];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}
