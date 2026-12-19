<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class SalaryPayment extends Model
{
    use SoftDeletes;

    public const METHODS = ['Cash', 'Bank transfer', 'UPI', 'Cheque'];

    protected $fillable = ['salary_slip_id', 'employee_id', 'amount', 'paid_on', 'method', 'reference', 'note', 'created_by'];

    protected $casts = ['amount' => 'float', 'paid_on' => 'date:Y-m-d'];

    public function slip()
    {
        return $this->belongsTo(SalarySlip::class, 'salary_slip_id');
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}
