<?php

namespace App\Services\Staff;

use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\HrSettings;
use App\Models\SalarySlip;
use App\Models\StaffAttendance;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Daily attendance and the count of a month. Days are never guessed: a working day
 * nobody marked stays "not marked". An approved salary slip closes its month.
 */
class AttendanceBook
{
    /**
     * @param  array{status: string, check_in?: ?string, check_out?: ?string, overtime_minutes?: ?int, note?: ?string}  $data
     */
    public function mark(Employee $employee, Carbon $date, array $data): StaffAttendance
    {
        return DB::transaction(function () use ($employee, $date, $data) {
            $employee = Employee::whereKey($employee->id)->lockForUpdate()->firstOrFail();
            $this->guardDay($employee, $date);
            $row = $this->row($employee, $date);
            if ($row?->status === StaffAttendance::LEAVE) {
                throw new RuntimeException("{$employee->name} is on approved leave on {$date->format('d M')}. Cancel the leave first.");
            }

            $status = $data['status'];
            if (! in_array($status, [StaffAttendance::PRESENT, StaffAttendance::HALF, StaffAttendance::ABSENT], true)) {
                throw new RuntimeException('Choose present, half day or absent.');
            }
            if ($status === StaffAttendance::ABSENT && $this->offReason($employee, $date)) {
                throw new RuntimeException("{$date->format('d M')} is a day off for {$employee->name}. There is nothing to mark.");
            }

            $values = $this->values($employee, $status, $data) + ['note' => $data['note'] ?? null, 'marked_by' => auth()->id()];
            $row ??= new StaffAttendance(['employee_id' => $employee->id, 'date' => $date->toDateString()]);
            $row->fill($values);
            $changes = $row->exists ? ActivityLog::changesOf($row) : [];
            $row->save();
            if ($changes) {
                ActivityLog::record('updated', 'StaffAttendance', $row->id, $employee->name.', '.$date->format('d M Y'), $changes);
            }

            return $row;
        });
    }

    /** Takes a mark away again: the day is "not marked". */
    public function clear(Employee $employee, Carbon $date): void
    {
        DB::transaction(function () use ($employee, $date) {
            $employee = Employee::whereKey($employee->id)->lockForUpdate()->firstOrFail();
            $this->guardDay($employee, $date);
            $row = $this->row($employee, $date);
            if ($row?->status === StaffAttendance::LEAVE) {
                throw new RuntimeException("{$employee->name} is on approved leave on {$date->format('d M')}. Cancel the leave first.");
            }
            if ($row) {
                $row->delete();
                ActivityLog::record('deleted', 'StaffAttendance', $row->id, $employee->name.', '.$date->format('d M Y').' ('.$row->status.')');
            }
        });
    }

    /** @return Collection<int, StaffAttendance> by employee id */
    public function day(Carbon $date): Collection
    {
        return StaffAttendance::whereDate('date', $date->toDateString())->get()->keyBy('employee_id');
    }

    /** "Holiday: Diwali", "Weekly off", or null for a working day. */
    public function offReason(Employee $employee, Carbon $date, ?Collection $holidays = null): ?string
    {
        $holidays ??= $this->holidays($date, $date);
        if ($holiday = $holidays->get($date->toDateString())) {
            return 'Holiday: '.$holiday;
        }

        return $employee->weekly_off !== null && $employee->weekly_off === $date->dayOfWeek ? 'Weekly off' : null;
    }

    /** @return Collection<string, string> date => name */
    public function holidays(Carbon $from, Carbon $to): Collection
    {
        return Holiday::whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $to->toDateString())->get()
            ->mapWithKeys(fn ($h) => [$h->date->toDateString() => $h->name]);
    }

    /**
     * The month of one person, day by day, and its totals.
     *
     * @return array{days: array<string, array{state: string, row: ?StaffAttendance, off: ?string}>, totals: array<string, int|float>}
     */
    public function month(Employee $employee, string $month, ?Collection $rows = null, ?Collection $holidays = null): array
    {
        [$from, $to] = self::range($month);
        $rows ??= StaffAttendance::with('leaveRequest.type')->where('employee_id', $employee->id)
            ->whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $to->toDateString())->get();
        $rows = $rows->keyBy(fn ($r) => $r->date->toDateString());
        $holidays ??= $this->holidays($from, $to);
        $hours = $employee->hoursPerDay(HrSettings::current());

        $days = [];
        $totals = [
            'month_days' => $from->daysInMonth, 'employed' => 0, 'present' => 0, 'half' => 0, 'absent' => 0, 'paid_leave' => 0, 'unpaid_leave' => 0,
            'off' => 0, 'off_worked' => 0, 'late' => 0, 'not_marked' => 0, 'no_times' => 0, 'worked_minutes' => 0, 'overtime_minutes' => 0, 'regular_minutes' => 0,
        ];

        foreach (CarbonPeriod::create($from, $to) as $date) {
            $date = Carbon::instance($date);
            $key = $date->toDateString();
            if (! $employee->employedOn($date)) {
                $days[$key] = ['state' => '-', 'row' => null, 'off' => null];
                continue;
            }
            $totals['employed']++;
            $row = $rows->get($key);
            $off = $this->offReason($employee, $date, $holidays);
            $worked = $row && in_array($row->status, [StaffAttendance::PRESENT, StaffAttendance::HALF], true);

            // A day off stays a day off, whatever was marked before the holiday was added; work on it is counted apart
            if ($off && ! $worked) {
                $totals['off']++;
                $days[$key] = ['state' => 'Off', 'row' => $row, 'off' => $off];
                continue;
            }
            if (! $row) {
                $totals['not_marked']++;
                $days[$key] = ['state' => $date->isFuture() ? 'Coming' : 'Not marked', 'row' => null, 'off' => null];
                continue;
            }
            $days[$key] = ['state' => $row->status, 'row' => $row, 'off' => $off];

            match ($row->status) {
                StaffAttendance::ABSENT => $totals['absent']++,
                StaffAttendance::LEAVE => $totals[$row->leaveRequest?->type?->is_paid ? 'paid_leave' : 'unpaid_leave']++,
                StaffAttendance::PRESENT => $totals[$off ? 'off_worked' : 'present']++,
                StaffAttendance::HALF => $off ? $totals['off_worked'] += 0.5 : $totals['half']++,
            };
            if ($off && $worked) {
                $totals['off']++;
            }
            if ($worked) {
                $totals['late'] += (int) $row->is_late;
                $totals['no_times'] += (int) ($row->worked_minutes === null);
                $totals['worked_minutes'] += (int) $row->worked_minutes;
                $totals['overtime_minutes'] += $row->overtime_minutes;
                $totals['regular_minutes'] += min((int) $row->worked_minutes, (int) round($hours * 60));
            }
        }

        return ['days' => $days, 'totals' => $totals];
    }

    /** @return array{0: Carbon, 1: Carbon} first and last day */
    public static function range(string $month): array
    {
        $from = Carbon::createFromFormat('!Y-m', $month);

        return [$from, $from->copy()->endOfMonth()->startOfDay()];
    }

    /** Refuses a change that would alter a month whose salary is approved. */
    public function guardMonth(Employee $employee, string $month): void
    {
        if (SalarySlip::where('employee_id', $employee->id)->where('month', $month)->exists()) {
            $label = Carbon::createFromFormat('!Y-m', $month)->format('F Y');
            throw new RuntimeException("The salary of {$employee->name} for {$label} is approved. Reopen it to change this month.");
        }
    }

    private function guardDay(Employee $employee, Carbon $date): void
    {
        if ($date->isFuture()) {
            throw new RuntimeException('Attendance cannot be marked for a day that has not come yet.');
        }
        if (! $employee->employedOn($date)) {
            throw new RuntimeException("{$employee->name} was not working here on {$date->format('d M Y')}.");
        }
        $this->guardMonth($employee, $date->format('Y-m'));
    }

    private function row(Employee $employee, Carbon $date): ?StaffAttendance
    {
        return StaffAttendance::where('employee_id', $employee->id)->whereDate('date', $date->toDateString())->first();
    }

    private function values(Employee $employee, string $status, array $data): array
    {
        $in = $status === StaffAttendance::ABSENT ? null : ($data['check_in'] ?? null);
        $out = $status === StaffAttendance::ABSENT ? null : ($data['check_out'] ?? null);
        if ($out && ! $in) {
            throw new RuntimeException("Enter the check-in time of {$employee->name} as well.");
        }
        if ($in && $out && substr($in, 0, 5) === substr($out, 0, 5)) {
            throw new RuntimeException("Check-in and check-out of {$employee->name} are the same.");
        }

        $settings = HrSettings::current();
        $worked = $in && $out ? SalaryMath::minutesBetween($in, $out) : null;
        $manual = $status !== StaffAttendance::ABSENT && isset($data['overtime_minutes']);

        return [
            'status' => $status,
            'check_in' => $in,
            'check_out' => $out,
            'worked_minutes' => $worked,
            'is_late' => SalaryMath::isLate($in, $employee->shift_start, $settings->late_after_minutes),
            'overtime_manual' => $manual,
            'overtime_minutes' => $manual ? (int) $data['overtime_minutes']
                : SalaryMath::overtimeMinutes((int) $worked, $employee->hoursPerDay($settings), $settings->overtime_after_minutes),
        ];
    }
}
