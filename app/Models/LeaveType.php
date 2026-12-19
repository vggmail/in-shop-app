<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class LeaveType extends Model
{
    use LogsActivity;

    protected $fillable = ['name', 'is_paid', 'days_per_year', 'is_active'];

    protected $casts = ['is_paid' => 'boolean', 'is_active' => 'boolean', 'days_per_year' => 'integer'];
}
