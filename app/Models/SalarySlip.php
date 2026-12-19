<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/** An approved month. The breakdown is kept as it was, so a later change of salary does not touch it. */
class SalarySlip extends Model
{
    public const UNPAID = 'Unpaid';
    public const PARTLY_PAID = 'Partly paid';
    public const PAID = 'Paid';

    public const BADGES = [self::UNPAID => 'bg-danger', self::PARTLY_PAID => 'bg-warning text-dark', self::PAID => 'bg-success'];

    protected $fillable = ['employee_id', 'month', 'gross', 'net', 'paid_amount', 'status', 'breakdown', 'approved_by', 'approved_at'];

    protected $casts = ['gross' => 'float', 'net' => 'float', 'paid_amount' => 'float', 'breakdown' => 'array', 'approved_at' => 'datetime'];

    public function getDueAttribute(): float
    {
        return round($this->net - $this->paid_amount, 2);
    }

    public function getMonthLabelAttribute(): string
    {
        return Carbon::createFromFormat('!Y-m', $this->month)->format('F Y');
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function payments()
    {
        return $this->hasMany(SalaryPayment::class)->orderByDesc('paid_on')->orderByDesc('id');
    }
}
