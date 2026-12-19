<?php

namespace App\Services\Staff;

use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\StaffAttendance;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Leave requests. Only working days count; an approval writes them into the attendance
 * as Leave, and a cancellation takes them out again.
 */
class LeaveDesk
{
    public function __construct(private AttendanceBook $attendance)
    {
    }

    public function apply(Employee $employee, LeaveType $type, Carbon $from, Carbon $to, ?string $reason): LeaveRequest
    {
        return DB::transaction(function () use ($employee, $type, $from, $to, $reason) {
            $employee = Employee::whereKey($employee->id)->lockForUpdate()->firstOrFail();
            if (! $type->is_active) {
                throw new RuntimeException("{$type->name} is not in use any more.");
            }
            if ($to->lt($from)) {
                throw new RuntimeException('The last day of the leave is before the first day.');
            }
            if ($from->year !== $to->year) {
                throw new RuntimeException('Make one request for each year: the leave balance is counted per year.');
            }
            if (! $employee->employedOn($from) || ! $employee->employedOn($to)) {
                throw new RuntimeException("{$employee->name} is not working here on all of these days.");
            }
            $overlap = LeaveRequest::where('employee_id', $employee->id)->whereIn('status', [LeaveRequest::PENDING, LeaveRequest::APPROVED])
                ->whereDate('from_date', '<=', $to->toDateString())->whereDate('to_date', '>=', $from->toDateString())->first();
            if ($overlap) {
                throw new RuntimeException("There is already a leave request for {$overlap->period}.");
            }

            $days = count($this->workingDays($employee, $from, $to));
            $this->guardBalance($employee, $type, $from->year, $days);

            return LeaveRequest::create([
                'employee_id' => $employee->id, 'leave_type_id' => $type->id, 'from_date' => $from->toDateString(), 'to_date' => $to->toDateString(),
                'days' => $days, 'reason' => $reason, 'status' => LeaveRequest::PENDING, 'created_by' => auth()->id(),
            ]);
        });
    }

    public function approve(LeaveRequest $request, ?string $note = null): LeaveRequest
    {
        return $this->decide($request, [LeaveRequest::PENDING], function (LeaveRequest $request, Employee $employee) use ($note) {
            $dates = $this->workingDays($employee, $request->from_date, $request->to_date);
            $this->guardBalance($employee, $request->type, $request->from_date->year, count($dates));

            foreach ($dates as $date) {
                $this->attendance->guardMonth($employee, $date->format('Y-m'));
                $row = StaffAttendance::where('employee_id', $employee->id)->whereDate('date', $date->toDateString())->first();
                if ($row && $row->status !== StaffAttendance::ABSENT) {
                    throw new RuntimeException("{$employee->name} is marked {$row->status} on {$date->format('d M')}.");
                }
                $row ??= new StaffAttendance(['employee_id' => $employee->id, 'date' => $date->toDateString()]);
                $row->fill(['status' => StaffAttendance::LEAVE, 'leave_request_id' => $request->id, 'marked_by' => auth()->id()])->save();
            }
            $request->update(['status' => LeaveRequest::APPROVED, 'days' => count($dates), 'decision_note' => $note, 'decided_by' => auth()->id(), 'decided_at' => now()]);
        });
    }

    public function reject(LeaveRequest $request, ?string $note = null): LeaveRequest
    {
        return $this->decide($request, [LeaveRequest::PENDING], fn (LeaveRequest $request) => $request->update([
            'status' => LeaveRequest::REJECTED, 'decision_note' => $note, 'decided_by' => auth()->id(), 'decided_at' => now(),
        ]));
    }

    /** The days go back to the balance and are "not marked" again. */
    public function cancel(LeaveRequest $request, ?string $note = null): LeaveRequest
    {
        return $this->decide($request, [LeaveRequest::PENDING, LeaveRequest::APPROVED], function (LeaveRequest $request, Employee $employee) use ($note) {
            $rows = StaffAttendance::where('leave_request_id', $request->id)->get();
            foreach ($rows->map(fn ($r) => $r->date->format('Y-m'))->unique() as $month) {
                $this->attendance->guardMonth($employee, $month);
            }
            StaffAttendance::where('leave_request_id', $request->id)->delete();
            $request->update(['status' => LeaveRequest::CANCELLED, 'decision_note' => $note, 'decided_by' => auth()->id(), 'decided_at' => now()]);
        });
    }

    /**
     * @return Collection<int, array{type: LeaveType, used: int, pending: int, left: ?int}>  left is null without a limit
     */
    public function balances(Employee $employee, int $year): Collection
    {
        $requests = LeaveRequest::where('employee_id', $employee->id)->whereYear('from_date', $year)->get()->groupBy('leave_type_id');

        return LeaveType::orderByDesc('is_paid')->orderBy('name')->get()
            ->map(function ($type) use ($requests) {
                $own = $requests->get($type->id, collect());
                $used = (int) $own->where('status', LeaveRequest::APPROVED)->sum('days');

                return [
                    'type' => $type, 'used' => $used, 'pending' => (int) $own->where('status', LeaveRequest::PENDING)->sum('days'),
                    'left' => $type->days_per_year === null ? null : max(0, $type->days_per_year - $used),
                ];
            })
            ->filter(fn ($b) => $b['type']->is_active || $b['used'])->values();
    }

    /** @return Carbon[] days of the leave that are neither a weekly off nor a holiday */
    private function workingDays(Employee $employee, Carbon $from, Carbon $to): array
    {
        $holidays = $this->attendance->holidays($from, $to);
        $days = [];
        foreach (CarbonPeriod::create($from, $to) as $date) {
            $date = Carbon::instance($date);
            if ($employee->employedOn($date) && ! $this->attendance->offReason($employee, $date, $holidays)) {
                $days[] = $date;
            }
        }
        if (! $days) {
            throw new RuntimeException('These are all days off. No leave is needed.');
        }

        return $days;
    }

    private function guardBalance(Employee $employee, LeaveType $type, int $year, int $days): void
    {
        $balance = $this->balances($employee, $year)->first(fn ($b) => $b['type']->id === $type->id);
        if ($balance && $balance['left'] !== null && $days > $balance['left']) {
            throw new RuntimeException("{$type->name}: {$employee->name} has {$balance['left']} day(s) left in {$year}, and this is {$days}.");
        }
    }

    /** @param  string[]  $from  statuses this step is allowed in */
    private function decide(LeaveRequest $request, array $from, \Closure $step): LeaveRequest
    {
        return DB::transaction(function () use ($request, $from, $step) {
            $employee = Employee::whereKey($request->employee_id)->lockForUpdate()->firstOrFail(); // one decision at a time
            $request = LeaveRequest::with('type')->whereKey($request->id)->firstOrFail();
            if (! in_array($request->status, $from, true)) {
                throw new RuntimeException("This request is already {$request->status}.");
            }
            $step($request, $employee);

            return $request;
        });
    }
}
