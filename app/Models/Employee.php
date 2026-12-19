<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/** A person who works in the cafe. Their login account, if they have one, is `user`. */
class Employee extends Model
{
    use LogsActivity;

    public const ACTIVE = 'Active';
    public const INACTIVE = 'Inactive';
    public const SALARY_TYPES = ['Monthly', 'Daily', 'Hourly'];
    public const WEEKDAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

    /** Only someone with payroll.manage may see or change these. */
    public const SALARY_FIELDS = ['salary_type', 'basic_salary', 'overtime_rate'];

    protected $fillable = [
        'user_id', 'name', 'phone', 'email', 'address', 'emergency_contact', 'designation', 'department', 'joined_on', 'left_on',
        'salary_type', 'basic_salary', 'daily_hours', 'overtime_rate', 'shift_start', 'shift_end', 'weekly_off', 'status',
    ];

    protected $hidden = ['basic_salary', 'overtime_rate'];

    protected $casts = [
        'joined_on' => 'date', 'left_on' => 'date', 'basic_salary' => 'float', 'daily_hours' => 'float',
        'overtime_rate' => 'float', 'weekly_off' => 'integer',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function attendances()
    {
        return $this->hasMany(StaffAttendance::class);
    }

    public function leaveRequests()
    {
        return $this->hasMany(LeaveRequest::class)->orderByDesc('from_date')->orderByDesc('id');
    }

    public function extraDuties()
    {
        return $this->hasMany(ExtraDuty::class)->orderByDesc('date')->orderByDesc('id');
    }

    public function adjustments()
    {
        return $this->hasMany(SalaryAdjustment::class);
    }

    public function slips()
    {
        return $this->hasMany(SalarySlip::class)->orderByDesc('month');
    }

    /** People who worked here on at least one day of the period. */
    public function scopeWorkingBetween($query, string $from, string $to)
    {
        return $query->whereDate('joined_on', '<=', $to)->where(fn ($q) => $q->whereNull('left_on')->orWhereDate('left_on', '>=', $from));
    }

    public function employedOn(CarbonInterface $date): bool
    {
        $day = $date->toDateString();

        return $this->joined_on->toDateString() <= $day && (! $this->left_on || $this->left_on->toDateString() >= $day);
    }

    public function hoursPerDay(HrSettings $settings): float
    {
        return $this->daily_hours ?: $settings->standard_hours;
    }
}
