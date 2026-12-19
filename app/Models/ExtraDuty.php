<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Work outside the normal day, agreed beforehand and paid by the hour once it is done. */
class ExtraDuty extends Model
{
    public const ASSIGNED = 'Assigned';
    public const DONE = 'Done';
    public const CANCELLED = 'Cancelled';

    protected $fillable = ['employee_id', 'date', 'reason', 'hours', 'rate', 'amount', 'status', 'created_by'];

    protected $casts = ['date' => 'date:Y-m-d', 'hours' => 'float', 'rate' => 'float', 'amount' => 'float'];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}
