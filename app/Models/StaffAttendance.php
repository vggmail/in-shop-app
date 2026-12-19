<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One person on one day. A working day without a row is "not marked". */
class StaffAttendance extends Model
{
    public const PRESENT = 'Present';
    public const HALF = 'Half day';
    public const ABSENT = 'Absent';
    public const LEAVE = 'Leave'; // only through an approved leave request

    protected $fillable = [
        'employee_id', 'date', 'status', 'is_late', 'check_in', 'check_out', 'worked_minutes',
        'overtime_minutes', 'overtime_manual', 'leave_request_id', 'note', 'marked_by',
    ];

    protected $casts = ['date' => 'date:Y-m-d', 'is_late' => 'boolean', 'overtime_manual' => 'boolean', 'worked_minutes' => 'integer', 'overtime_minutes' => 'integer'];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function leaveRequest()
    {
        return $this->belongsTo(LeaveRequest::class);
    }
}
