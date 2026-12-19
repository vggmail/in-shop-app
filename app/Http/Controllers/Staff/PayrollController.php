<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\ExtraDuty;
use App\Models\HrSettings;
use App\Models\SalaryAdjustment;
use App\Models\SalaryPayment;
use App\Models\SalarySlip;
use App\Services\Staff\AttendanceBook;
use App\Services\Staff\Payroll;
use App\Support\Csv;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

class PayrollController extends Controller
{
    public function __construct(private Payroll $payroll)
    {
    }

    public function index(Request $request)
    {
        $month = $this->monthFrom($request);
        [$from, $to] = AttendanceBook::range($month);
        $slips = SalarySlip::where('month', $month)->get()->keyBy('employee_id');
        $lines = Employee::where(fn ($q) => $q->workingBetween($from->toDateString(), $to->toDateString()))->orWhereIn('id', $slips->keys())->orderBy('name')->get()
            ->map(function ($employee) use ($month, $slips) {
                $slip = $slips->get($employee->id);

                return (object) ['employee' => $employee, 'slip' => $slip, 'sheet' => $slip ? $slip->breakdown + ['blockers' => []] : $this->payroll->preview($employee, $month)];
            });

        if ($request->query('export') === 'csv') {
            $head = ['Name', 'Salary type', 'Basic salary', 'Paid days / hours', 'Salary', 'Overtime', 'Extra duty', 'Bonus', 'Deduction', 'Advance', 'Net', 'Paid', 'Due', 'Status'];

            return Csv::download("salary-{$month}.csv", $head, $lines->map(fn ($l) => [
                $l->employee->name, $l->sheet['salary_type'], $l->sheet['basic_salary'], $l->sheet['units'].' '.$l->sheet['unit'], $l->sheet['base'], $l->sheet['overtime'], $l->sheet['duty_total'],
                $l->sheet['bonus'], $l->sheet['deduction'], $l->sheet['advance'], $l->sheet['net'], $l->slip?->paid_amount ?? 0, $l->slip ? $l->slip->due : $l->sheet['net'], $l->slip?->status ?? 'Not approved',
            ]));
        }

        $totals = [
            'net' => $lines->sum(fn ($l) => $l->sheet['net']),
            'paid' => $lines->sum(fn ($l) => $l->slip?->paid_amount ?? 0),
            'due' => round($lines->sum(fn ($l) => $l->slip?->due ?? 0), 2),
            'waiting' => $lines->whereNull('slip')->count(),
        ];

        return view('admin.payroll.index', ['month' => $month, 'lines' => $lines, 'totals' => $totals, 'settings' => HrSettings::current()]);
    }

    public function show(Employee $employee, string $month)
    {
        $month = $this->validMonth($month);
        $slip = SalarySlip::with('payments')->where('employee_id', $employee->id)->where('month', $month)->first();

        return view('admin.payroll.show', [
            'employee' => $employee, 'month' => $month, 'slip' => $slip,
            'sheet' => $slip ? $slip->breakdown + ['blockers' => []] : $this->payroll->preview($employee, $month),
        ]);
    }

    public function approve(Employee $employee, string $month)
    {
        $month = $this->validMonth($month);

        return $this->attempt(fn () => "Salary of {$employee->name} for {$this->payroll->approve($employee, $month)->month_label} approved.");
    }

    public function reopen(SalarySlip $slip)
    {
        return $this->attempt(function () use ($slip) {
            $this->payroll->reopen($slip);

            return "Salary of {$slip->employee->name} for {$slip->month_label} is open again.";
        });
    }

    public function pay(Request $request, SalarySlip $slip)
    {
        $data = $request->validate([
            'amount' => 'required|numeric|min:0.01', 'paid_on' => 'required|date_format:Y-m-d|before_or_equal:today',
            'method' => ['required', Rule::in(SalaryPayment::METHODS)], 'reference' => 'nullable|string|max:100', 'note' => 'nullable|string|max:255',
        ]);

        return $this->attempt(function () use ($slip, $data) {
            $this->payroll->pay($slip, $data);

            return 'Payment saved.';
        });
    }

    public function removePayment(SalaryPayment $payment)
    {
        return $this->attempt(function () use ($payment) {
            $this->payroll->removePayment($payment);

            return 'Payment removed.';
        });
    }

    public function slip(SalarySlip $slip)
    {
        return view('admin.payroll.slip', ['slip' => $slip->load('employee', 'payments'), 'sheet' => $slip->breakdown]);
    }

    public function adjust(Request $request, Employee $employee, string $month)
    {
        $month = $this->validMonth($month);
        $data = $request->validate(['type' => ['required', Rule::in(SalaryAdjustment::TYPES)], 'amount' => 'required|numeric|min:0.01|max:99999999', 'note' => 'nullable|string|max:255']);

        return $this->attempt(function () use ($employee, $month, $data) {
            $this->payroll->adjust($employee, $month, $data['type'], (float) $data['amount'], $data['note'] ?? null);

            return "{$data['type']} added.";
        });
    }

    public function removeAdjustment(SalaryAdjustment $adjustment)
    {
        return $this->attempt(function () use ($adjustment) {
            $this->payroll->removeAdjustment($adjustment);

            return "{$adjustment->type} removed.";
        });
    }

    public function settings(Request $request)
    {
        $data = $request->validate([
            'standard_hours' => 'required|numeric|min:1|max:24', 'overtime_multiplier' => 'required|numeric|min:0|max:10',
            'overtime_after_minutes' => 'required|integer|min:0|max:600', 'late_after_minutes' => 'required|integer|min:0|max:600',
        ]);
        $settings = HrSettings::current()->fill($data);
        $changes = ActivityLog::changesOf($settings);
        $settings->save();
        if ($changes) {
            ActivityLog::record('updated', 'HrSettings', $settings->id, 'Working hours and overtime', $changes);
        }

        return back()->with('success', 'Rules saved. Attendance marked from now on uses the new hours.');
    }

    public function duties(Request $request)
    {
        $month = $this->monthFrom($request);
        [$from, $to] = AttendanceBook::range($month);
        $employees = Employee::where('status', Employee::ACTIVE)->orderBy('name')->get();

        return view('admin.payroll.duties', [
            'month' => $month, 'employees' => $employees, 'rates' => $employees->mapWithKeys(fn ($e) => [$e->id => $this->payroll->dutyRate($e)]),
            'duties' => ExtraDuty::with('employee')->whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $to->toDateString())->orderByDesc('date')->orderByDesc('id')->get(),
        ]);
    }

    public function storeDuty(Request $request)
    {
        $data = $request->validate([
            'employee_id' => 'required|exists:employees,id', 'date' => 'required|date_format:Y-m-d', 'reason' => 'required|string|max:255',
            'hours' => 'required|numeric|min:0.25|max:24', 'rate' => 'nullable|numeric|min:0|max:999999',
        ]);

        return $this->attempt(function () use ($data) {
            $employee = Employee::findOrFail($data['employee_id']);
            $this->payroll->assignDuty($employee, $data);

            return "Extra duty of {$employee->name} saved.";
        });
    }

    public function dutyStatus(Request $request, ExtraDuty $duty)
    {
        $data = $request->validate(['status' => ['required', Rule::in([ExtraDuty::ASSIGNED, ExtraDuty::DONE, ExtraDuty::CANCELLED])]]);

        return $this->attempt(function () use ($duty, $data) {
            $this->payroll->setDutyStatus($duty, $data['status']);

            return "Extra duty of {$duty->employee->name}: ".strtolower($data['status']).'.';
        });
    }

    private function monthFrom(Request $request): string
    {
        $month = (string) $request->query('month');

        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) ? $month : now()->format('Y-m');
    }

    private function validMonth(string $month): string
    {
        abort_unless((bool) preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month), 404);

        return $month;
    }

    private function attempt(\Closure $step)
    {
        try {
            return back()->with('success', $step());
        } catch (RuntimeException $e) {
            return back()->withErrors($e->getMessage())->withInput();
        }
    }
}
