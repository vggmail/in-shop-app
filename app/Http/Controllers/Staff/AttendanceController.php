<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\StaffAttendance;
use App\Services\Staff\AttendanceBook;
use App\Support\Csv;
use Carbon\Carbon;
use Illuminate\Http\Request;
use RuntimeException;

class AttendanceController extends Controller
{
    public function __construct(private AttendanceBook $book)
    {
    }

    /** The sheet of one day. */
    public function index(Request $request)
    {
        $today = now()->startOfDay();
        $asked = (string) $request->query('date');
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $asked) && strtotime($asked) ? Carbon::parse($asked)->min($today) : $today;
        $employees = Employee::workingBetween($date->toDateString(), $date->toDateString())->orderBy('name')->get();
        $holidays = $this->book->holidays($date, $date);

        return view('admin.attendance.index', [
            'date' => $date, 'employees' => $employees, 'rows' => $this->book->day($date),
            'off' => $employees->mapWithKeys(fn ($e) => [$e->id => $this->book->offReason($e, $date, $holidays)]),
        ]);
    }

    /** Saves the day: each person on their own, so one wrong time does not lose the others. */
    public function store(Request $request)
    {
        $data = $request->validate([
            'date' => 'required|date_format:Y-m-d',
            'rows' => 'required|array',
            'rows.*.status' => 'nullable|in:Present,Half day,Absent,clear',
            'rows.*.check_in' => 'nullable|date_format:H:i',
            'rows.*.check_out' => 'nullable|date_format:H:i',
            'rows.*.overtime' => 'nullable|numeric|min:0|max:24',
            'rows.*.note' => 'nullable|string|max:255',
        ], ['rows.*.check_in.date_format' => 'Enter the check-in as hours and minutes.', 'rows.*.check_out.date_format' => 'Enter the check-out as hours and minutes.']);

        $date = Carbon::parse($data['date']);
        $employees = Employee::whereIn('id', array_keys($data['rows']))->get()->keyBy('id');
        $saved = 0;
        $errors = [];
        foreach ($data['rows'] as $id => $row) {
            if (! ($employee = $employees->get($id)) || empty($row['status'])) {
                continue;
            }
            try {
                if ($row['status'] === 'clear') {
                    $this->book->clear($employee, $date);
                } else {
                    $this->book->mark($employee, $date, [
                        'status' => $row['status'], 'check_in' => $row['check_in'] ?? null, 'check_out' => $row['check_out'] ?? null, 'note' => $row['note'] ?? null,
                        'overtime_minutes' => isset($row['overtime']) ? (int) round($row['overtime'] * 60) : null,
                    ]);
                }
                $saved++;
            } catch (RuntimeException $e) {
                $errors[] = $e->getMessage();
            }
        }

        $back = redirect()->route('attendance.index', ['date' => $date->toDateString()])->with($saved ? ['success' => "Attendance of {$saved} staff saved."] : []);

        return $errors ? $back->withErrors($errors) : $back;
    }

    /** The month of everyone, also as a file. */
    public function month(Request $request)
    {
        $request->validate(['month' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/']]);
        $month = $request->query('month') ?: now()->format('Y-m');
        [$from, $to] = AttendanceBook::range($month);
        $employees = Employee::workingBetween($from->toDateString(), $to->toDateString())->orderBy('name')->get();
        $rows = StaffAttendance::with('leaveRequest.type')->whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $to->toDateString())->get()->groupBy('employee_id');
        $holidays = $this->book->holidays($from, $to);
        $sheets = $employees->mapWithKeys(fn ($e) => [$e->id => $this->book->month($e, $month, $rows->get($e->id, collect()), $holidays)]);

        if ($request->query('export') === 'csv') {
            $head = ['Name', 'Designation', 'Present', 'Half day', 'Absent', 'Paid leave', 'Unpaid leave', 'Days off', 'Worked on day off', 'Late', 'Not marked', 'Hours worked', 'Overtime hours'];

            return Csv::download("attendance-{$month}.csv", $head, $employees->map(function ($e) use ($sheets) {
                $t = $sheets[$e->id]['totals'];

                return [$e->name, $e->designation, $t['present'], $t['half'], $t['absent'], $t['paid_leave'], $t['unpaid_leave'], $t['off'], $t['off_worked'], $t['late'], $t['not_marked'],
                    round($t['worked_minutes'] / 60, 2), round($t['overtime_minutes'] / 60, 2)];
            }));
        }

        return view('admin.attendance.month', compact('month', 'from', 'employees', 'sheets', 'holidays'));
    }
}
