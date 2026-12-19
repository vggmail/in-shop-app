<?php

namespace App\Services\Staff;

use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\ExtraDuty;
use App\Models\HrSettings;
use App\Models\SalaryAdjustment;
use App\Models\SalaryPayment;
use App\Models\SalarySlip;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Works out a month from the attendance, and keeps it once it is approved. Every change
 * takes a lock on the employee first, so attendance, approval and payments of one person
 * follow each other. The activity log says what happened, never the amounts.
 */
class Payroll
{
    public function __construct(private AttendanceBook $attendance)
    {
    }

    /**
     * The salary of a month as it stands now. `blockers` must be empty before it can be approved.
     *
     * @return array<string, mixed>
     */
    public function preview(Employee $employee, string $month): array
    {
        $settings = HrSettings::current();
        [$from, $to] = AttendanceBook::range($month);
        $totals = $this->attendance->month($employee, $month)['totals'];
        $hours = $employee->hoursPerDay($settings);
        $type = $employee->salary_type;
        $basic = (float) $employee->basic_salary;

        $unpaid = $totals['absent'] + $totals['unpaid_leave'] + $totals['half'] / 2;
        $units = match ($type) {
            'Monthly' => SalaryMath::payableDays($totals['month_days'], $totals['employed'], $unpaid),
            'Daily' => $totals['present'] + $totals['half'] / 2 + $totals['off_worked'] + $totals['paid_leave'],
            default => round($totals['regular_minutes'] / 60, 2) + $totals['paid_leave'] * $hours,
        };
        $base = $type === 'Hourly'
            ? round($basic * ($totals['regular_minutes'] / 60 + $totals['paid_leave'] * $hours), 2)
            : SalaryMath::base($type, $basic, $units);

        $overtimeRate = SalaryMath::overtimeRate($type, $basic, $hours, $settings->overtime_multiplier, $employee->overtime_rate);
        $overtime = round($totals['overtime_minutes'] / 60 * $overtimeRate, 2);

        $duties = ExtraDuty::where('employee_id', $employee->id)->whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $to->toDateString())->orderBy('date')->get();
        $done = $duties->where('status', ExtraDuty::DONE);
        $adjustments = SalaryAdjustment::where('employee_id', $employee->id)->where('month', $month)->orderBy('id')->get();
        $sum = fn (string $kind) => round((float) $adjustments->where('type', $kind)->sum('amount'), 2);

        $gross = round($base + $overtime + (float) $done->sum('amount') + $sum(SalaryAdjustment::BONUS), 2);
        $minus = round($sum(SalaryAdjustment::DEDUCTION) + $sum(SalaryAdjustment::ADVANCE), 2);

        $blockers = [];
        if ($basic <= 0) {
            $blockers[] = 'The salary is not entered yet.';
        }
        if ($totals['not_marked']) {
            $blockers[] = $totals['not_marked'].' working day(s) have no attendance yet.';
        }
        if ($type === 'Hourly' && $totals['no_times']) {
            $blockers[] = $totals['no_times'].' day(s) have no check-in and check-out time, and this person is paid by the hour.';
        }
        if ($open = $duties->where('status', ExtraDuty::ASSIGNED)->count()) {
            $blockers[] = $open.' extra duty is still open: mark it done or cancel it.';
        }

        return [
            'salary_type' => $type,
            'basic_salary' => $basic,
            'hours_per_day' => $hours,
            'unit' => $type === 'Hourly' ? 'hours' : 'days',
            'units' => $units,
            'unit_rate' => round($type === 'Monthly' ? $basic / SalaryMath::MONTH_DAYS : $basic, 2),
            'attendance' => $totals,
            'unpaid_days' => $unpaid,
            'base' => $base,
            'overtime_rate' => $overtimeRate,
            'overtime' => $overtime,
            'duties' => $done->map(fn ($d) => ['date' => $d->date->toDateString(), 'reason' => $d->reason, 'hours' => $d->hours, 'rate' => $d->rate, 'amount' => $d->amount])->values()->all(),
            'duty_total' => round((float) $done->sum('amount'), 2),
            'adjustments' => $adjustments->map(fn ($a) => ['id' => $a->id, 'type' => $a->type, 'amount' => $a->amount, 'note' => $a->note, 'carried' => (bool) $a->carried_from_slip_id])->all(),
            'bonus' => $sum(SalaryAdjustment::BONUS),
            'deduction' => $sum(SalaryAdjustment::DEDUCTION),
            'advance' => $sum(SalaryAdjustment::ADVANCE),
            'gross' => $gross,
            'net' => max(0.0, round($gross - $minus, 2)),
            'carry' => max(0.0, round($minus - $gross, 2)), // taken from next month
            'blockers' => $blockers,
        ];
    }

    public function approve(Employee $employee, string $month): SalarySlip
    {
        return DB::transaction(function () use ($employee, $month) {
            $employee = $this->lock($employee);
            $this->attendance->guardMonth($employee, $month);
            $sheet = $this->preview($employee, $month);
            if (! $sheet['attendance']['employed']) {
                throw new RuntimeException("{$employee->name} was not working here in this month.");
            }
            if ($sheet['blockers']) {
                throw new RuntimeException($employee->name.': '.implode(' ', $sheet['blockers']));
            }

            unset($sheet['blockers']);
            $slip = SalarySlip::create([
                'employee_id' => $employee->id, 'month' => $month, 'gross' => $sheet['gross'], 'net' => $sheet['net'], 'paid_amount' => 0,
                'status' => $this->statusFor($sheet['net'], 0), 'breakdown' => $sheet, 'approved_by' => auth()->id(), 'approved_at' => now(),
            ]);

            if ($sheet['carry'] > 0) {
                $next = self::nextMonth($month);
                $this->attendance->guardMonth($employee, $next);
                SalaryAdjustment::create([
                    'employee_id' => $employee->id, 'month' => $next, 'type' => SalaryAdjustment::ADVANCE, 'amount' => $sheet['carry'],
                    'note' => 'Still to recover from '.$slip->month_label, 'carried_from_slip_id' => $slip->id, 'created_by' => auth()->id(),
                ]);
            }
            $this->log('approved', $slip, $employee);

            return $slip;
        });
    }

    /** Opens an approved month again. Not once something was paid, or the next month was built on it. */
    public function reopen(SalarySlip $slip): void
    {
        DB::transaction(function () use ($slip) {
            $employee = $this->lock($slip->employee);
            $slip = SalarySlip::whereKey($slip->id)->firstOrFail();
            if ($slip->payments()->exists()) {
                throw new RuntimeException('This salary has payments. Remove them first.');
            }
            $carried = SalaryAdjustment::where('carried_from_slip_id', $slip->id)->first();
            if ($carried) {
                $this->attendance->guardMonth($employee, $carried->month);
                $carried->delete();
            }
            $slip->delete();
            $this->log('reopened', $slip, $employee);
        });
    }

    /** @param  array{amount: float|string, paid_on: string, method: string, reference?: ?string, note?: ?string}  $data */
    public function pay(SalarySlip $slip, array $data): SalaryPayment
    {
        return DB::transaction(function () use ($slip, $data) {
            $employee = $this->lock($slip->employee);
            $slip = SalarySlip::whereKey($slip->id)->firstOrFail();
            $amount = round((float) $data['amount'], 2);
            if ($amount <= 0) {
                throw new RuntimeException('Enter an amount more than zero.');
            }
            if ($amount > $slip->due) {
                throw new RuntimeException('Only ₹'.number_format($slip->due, 2).' is due.');
            }
            $payment = SalaryPayment::create([
                'salary_slip_id' => $slip->id, 'employee_id' => $employee->id, 'amount' => $amount, 'paid_on' => $data['paid_on'], 'method' => $data['method'],
                'reference' => $data['reference'] ?? null, 'note' => $data['note'] ?? null, 'created_by' => auth()->id(),
            ]);
            $this->refresh($slip);
            $this->log('paid', $slip, $employee);

            return $payment;
        });
    }

    public function removePayment(SalaryPayment $payment): void
    {
        DB::transaction(function () use ($payment) {
            $employee = $this->lock($payment->employee);
            if (! SalaryPayment::whereKey($payment->id)->delete()) {
                throw new RuntimeException('This payment is already removed.');
            }
            $slip = SalarySlip::whereKey($payment->salary_slip_id)->firstOrFail();
            $this->refresh($slip);
            $this->log('payment removed', $slip, $employee);
        });
    }

    public function adjust(Employee $employee, string $month, string $type, float $amount, ?string $note): SalaryAdjustment
    {
        return DB::transaction(function () use ($employee, $month, $type, $amount, $note) {
            $employee = $this->lock($employee);
            $this->attendance->guardMonth($employee, $month);

            return SalaryAdjustment::create(['employee_id' => $employee->id, 'month' => $month, 'type' => $type, 'amount' => round($amount, 2), 'note' => $note, 'created_by' => auth()->id()]);
        });
    }

    public function removeAdjustment(SalaryAdjustment $adjustment): void
    {
        DB::transaction(function () use ($adjustment) {
            $employee = $this->lock($adjustment->employee);
            if ($adjustment->carried_from_slip_id) {
                throw new RuntimeException('This amount comes from the month before. Reopen that month to change it.');
            }
            $this->attendance->guardMonth($employee, $adjustment->month);
            $adjustment->delete();
        });
    }

    /** @param  array{date: string, reason: string, hours: float|string, rate?: float|string|null}  $data */
    public function assignDuty(Employee $employee, array $data): ExtraDuty
    {
        return DB::transaction(function () use ($employee, $data) {
            $employee = $this->lock($employee);
            $date = Carbon::parse($data['date']);
            if (! $employee->employedOn($date)) {
                throw new RuntimeException("{$employee->name} is not working here on {$date->format('d M Y')}.");
            }
            $this->attendance->guardMonth($employee, $date->format('Y-m'));
            $rate = round((float) ($data['rate'] ?? $this->dutyRate($employee)), 2);
            $hours = round((float) $data['hours'], 2);

            return ExtraDuty::create([
                'employee_id' => $employee->id, 'date' => $date->toDateString(), 'reason' => $data['reason'], 'hours' => $hours, 'rate' => $rate,
                'amount' => round($hours * $rate, 2), 'status' => ExtraDuty::ASSIGNED, 'created_by' => auth()->id(),
            ]);
        });
    }

    public function setDutyStatus(ExtraDuty $duty, string $status): void
    {
        DB::transaction(function () use ($duty, $status) {
            $employee = $this->lock($duty->employee);
            $this->attendance->guardMonth($employee, $duty->date->format('Y-m'));
            if ($status === ExtraDuty::DONE && $duty->date->isFuture()) {
                throw new RuntimeException('This duty is on a later day. Mark it done after the work.');
            }
            $duty->update(['status' => $status]);
        });
    }

    /** Suggested pay per hour of extra duty: the same as overtime. */
    public function dutyRate(Employee $employee): float
    {
        $settings = HrSettings::current();

        return SalaryMath::overtimeRate($employee->salary_type, (float) $employee->basic_salary, $employee->hoursPerDay($settings), $settings->overtime_multiplier, $employee->overtime_rate);
    }

    public static function nextMonth(string $month): string
    {
        return Carbon::createFromFormat('!Y-m', $month)->addMonth()->format('Y-m');
    }

    private function lock(Employee $employee): Employee
    {
        return Employee::whereKey($employee->id)->lockForUpdate()->firstOrFail();
    }

    private function refresh(SalarySlip $slip): void
    {
        $paid = round((float) SalaryPayment::where('salary_slip_id', $slip->id)->sum('amount'), 2);
        $slip->update(['paid_amount' => $paid, 'status' => $this->statusFor($slip->net, $paid)]);
    }

    private function statusFor(float $net, float $paid): string
    {
        return $paid >= $net ? SalarySlip::PAID : ($paid > 0 ? SalarySlip::PARTLY_PAID : SalarySlip::UNPAID);
    }

    private function log(string $action, SalarySlip $slip, Employee $employee): void
    {
        ActivityLog::record($action, 'SalarySlip', $slip->id, $employee->name.', '.$slip->month_label);
    }
}
