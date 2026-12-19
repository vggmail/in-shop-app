<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\HrSettings;
use App\Models\User;
use App\Services\Staff\AttendanceBook;
use App\Services\Staff\LeaveDesk;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EmployeeController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->query('status') === Employee::INACTIVE ? Employee::INACTIVE : Employee::ACTIVE;
        $employees = Employee::with('user.role')->where('status', $status)->orderBy('name')->get();
        $counts = Employee::selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('admin.staff.index', [
            'employees' => $employees, 'status' => $status, 'counts' => $counts,
            'unlinked' => $this->freeAccounts(null), // login accounts without a profile
            'today' => app(AttendanceBook::class)->day(now()->startOfDay()),
        ]);
    }

    public function create(Request $request)
    {
        $account = $this->freeAccounts(null)->firstWhere('id', (int) $request->query('user'));
        $employee = new Employee([
            'status' => Employee::ACTIVE, 'salary_type' => 'Monthly', 'joined_on' => now()->toDateString(),
            'user_id' => $account?->id, 'name' => $account?->name, 'email' => $account?->email, 'phone' => $account?->phone,
        ]);

        return $this->form($employee);
    }

    public function store(Request $request)
    {
        $employee = Employee::create($this->validated($request));

        return redirect()->route('staff.show', $employee)->with('success', "{$employee->name} added.");
    }

    public function show(Request $request, Employee $employee, AttendanceBook $attendance, LeaveDesk $leaves)
    {
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $request->query('month')) ? $request->query('month') : now()->format('Y-m');
        $employee->load('user.role');

        return view('admin.staff.show', [
            'employee' => $employee, 'month' => $month, 'sheet' => $attendance->month($employee, $month),
            'balances' => $leaves->balances($employee, (int) substr($month, 0, 4)),
            'requests' => $employee->leaveRequests()->with('type')->limit(10)->get(),
            'slips' => $request->user()->can('payroll.manage') ? $employee->slips()->limit(12)->get() : collect(),
            'settings' => HrSettings::current(),
        ]);
    }

    public function edit(Employee $employee)
    {
        return $this->form($employee);
    }

    public function update(Request $request, Employee $employee)
    {
        $employee->fill($this->validated($request, $employee));
        $salaryChanged = $employee->isDirty(Employee::SALARY_FIELDS);
        $employee->save();
        if ($salaryChanged) {
            ActivityLog::record('salary changed', 'Employee', $employee->id, $employee->name); // the amounts stay out of the log
        }

        return redirect()->route('staff.show', $employee)->with('success', "{$employee->name} updated.");
    }

    private function form(Employee $employee)
    {
        return view('admin.staff.form', ['employee' => $employee, 'accounts' => $this->freeAccounts($employee), 'settings' => HrSettings::current()]);
    }

    /** Login accounts that can be linked to this profile. */
    private function freeAccounts(?Employee $employee)
    {
        $taken = Employee::whereNotNull('user_id')->when($employee?->exists, fn ($q) => $q->where('id', '!=', $employee->id))->pluck('user_id');

        return User::with('role')->whereNotIn('id', $taken)->whereHas('role', fn ($q) => $q->where('name', '!=', 'Super Admin'))->orderBy('name')->get();
    }

    private function validated(Request $request, ?Employee $employee = null): array
    {
        $seesSalary = $request->user()->can('payroll.manage');
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:255',
            'address' => 'nullable|string|max:1000',
            'emergency_contact' => 'nullable|string|max:100',
            'designation' => 'nullable|string|max:100',
            'department' => 'nullable|string|max:100',
            'joined_on' => 'required|date_format:Y-m-d',
            'status' => ['required', Rule::in([Employee::ACTIVE, Employee::INACTIVE])],
            'left_on' => 'nullable|required_if:status,Inactive|date_format:Y-m-d|after_or_equal:joined_on',
            'daily_hours' => 'nullable|numeric|min:1|max:24',
            'shift_start' => 'nullable|date_format:H:i',
            'shift_end' => 'nullable|date_format:H:i',
            'weekly_off' => 'nullable|integer|between:0,6',
            'user_id' => ['nullable', 'integer', Rule::in($this->freeAccounts($employee)->pluck('id'))],
        ] + ($seesSalary ? [
            'salary_type' => ['required', Rule::in(Employee::SALARY_TYPES)],
            'basic_salary' => 'required|numeric|min:0|max:99999999',
            'overtime_rate' => 'nullable|numeric|min:0|max:999999',
        ] : []), [
            'left_on.required_if' => 'Enter the last working day.',
            'user_id.in' => 'This login account already belongs to another staff profile.',
        ]);

        if ($data['status'] === Employee::ACTIVE) {
            $data['left_on'] = null;
        }

        return $data;
    }
}
