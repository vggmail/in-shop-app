<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\SalarySlip;
use App\Services\Staff\AttendanceBook;
use App\Services\Staff\LeaveDesk;
use Carbon\Carbon;
use Illuminate\Http\Request;
use RuntimeException;

/** A staff member's own attendance, leaves and salary slips. Only ever the profile linked to the login. */
class MyWorkController extends Controller
{
    public function index(Request $request, AttendanceBook $attendance, LeaveDesk $leaves)
    {
        $employee = $this->own($request);
        $asked = (string) $request->query('month');
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $asked) ? $asked : now()->format('Y-m');

        return view('admin.my-work.index', [
            'employee' => $employee, 'month' => $month, 'sheet' => $attendance->month($employee, $month),
            'balances' => $leaves->balances($employee, now()->year), 'types' => LeaveType::where('is_active', true)->orderByDesc('is_paid')->orderBy('name')->get(),
            'requests' => $employee->leaveRequests()->with('type')->limit(20)->get(), 'slips' => $employee->slips()->limit(12)->get(),
        ]);
    }

    public function applyLeave(Request $request, LeaveDesk $leaves)
    {
        $employee = $this->own($request);
        $data = $request->validate(LeaveController::rules());
        try {
            $leaves->apply($employee, LeaveType::findOrFail($data['leave_type_id']), Carbon::parse($data['from_date']), Carbon::parse($data['to_date']), $data['reason'] ?? null);
        } catch (RuntimeException $e) {
            return back()->withErrors($e->getMessage())->withInput();
        }

        return back()->with('success', 'Leave request sent. You will see the answer here.');
    }

    /** Taking back a request that nobody has decided yet. */
    public function withdraw(Request $request, LeaveRequest $leave, LeaveDesk $leaves)
    {
        abort_unless($leave->employee_id === $this->own($request)->id, 404);
        if ($leave->status !== LeaveRequest::PENDING) {
            return back()->withErrors('This request is already decided. Ask your manager to change it.');
        }
        $leaves->cancel($leave);

        return back()->with('success', 'Leave request taken back.');
    }

    public function slip(Request $request, SalarySlip $slip)
    {
        abort_unless($slip->employee_id === $this->own($request)->id, 404);

        return view('admin.payroll.slip', ['slip' => $slip->load('employee', 'payments'), 'sheet' => $slip->breakdown]);
    }

    private function own(Request $request): Employee
    {
        return Employee::where('user_id', $request->user()->id)->first() ?? abort(403, 'Your login is not linked to a staff profile yet. Ask your manager.');
    }
}
