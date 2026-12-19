<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class LeaveRequest extends Model
{
    use LogsActivity;

    public const PENDING = 'Pending';
    public const APPROVED = 'Approved';
    public const REJECTED = 'Rejected';
    public const CANCELLED = 'Cancelled';

    public const BADGES = [self::PENDING => 'bg-warning text-dark', self::APPROVED => 'bg-success', self::REJECTED => 'bg-danger', self::CANCELLED => 'bg-secondary'];

    protected $fillable = ['employee_id', 'leave_type_id', 'from_date', 'to_date', 'days', 'reason', 'status', 'decision_note', 'created_by', 'decided_by', 'decided_at'];

    protected $casts = ['from_date' => 'date:Y-m-d', 'to_date' => 'date:Y-m-d', 'days' => 'integer', 'decided_at' => 'datetime'];

    public function activityName(): ?string
    {
        return $this->employee?->name.', '.$this->period;
    }

    public function getPeriodAttribute(): string
    {
        return $this->from_date->equalTo($this->to_date)
            ? $this->from_date->format('d M Y')
            : $this->from_date->format('d M').' to '.$this->to_date->format('d M Y');
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function type()
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }

    public function decider()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
