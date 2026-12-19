<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Services\Staff\LeaveDesk;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

class LeaveController extends Controller
{
    public function __construct(private LeaveDesk $desk)
    {
    }

    public function index(Request $request)
    {
        $tab = in_array($request->query('tab'), ['balances', 'holidays', 'types'], true) ? $request->query('tab') : 'requests';
        $year = (int) $request->query('year') ?: now()->year;
        $employees = Employee::where('status', Employee::ACTIVE)->orderBy('name')->get();

        return view('admin.leaves.index', [
            'tab' => $tab, 'year' => $year, 'employees' => $employees,
            'types' => LeaveType::orderByDesc('is_paid')->orderBy('name')->get(),
            'pending' => LeaveRequest::with('employee', 'type')->where('status', LeaveRequest::PENDING)->orderBy('from_date')->get(),
            'decided' => $tab === 'requests' ? LeaveRequest::with('employee', 'type', 'decider')->where('status', '!=', LeaveRequest::PENDING)->orderByDesc('from_date')->orderByDesc('id')->paginate(25)->withQueryString() : null,
            'balances' => $tab === 'balances' ? $employees->mapWithKeys(fn ($e) => [$e->id => $this->desk->balances($e, $year)->keyBy(fn ($b) => $b['type']->id)]) : collect(),
            'holidays' => $tab === 'holidays' ? Holiday::whereYear('date', $year)->orderBy('date')->get() : collect(),
        ]);
    }

    /** HR enters a leave for someone, already approved if asked. */
    public function store(Request $request)
    {
        $data = $request->validate(self::rules() + ['employee_id' => 'required|exists:employees,id', 'approve' => 'nullable|boolean']);

        return $this->attempt(function () use ($data) {
            $employee = Employee::findOrFail($data['employee_id']);
            if (! empty($data['approve'])) {
                $this->guardOwn($employee);
            }
            $leave = $this->desk->apply($employee, LeaveType::findOrFail($data['leave_type_id']), Carbon::parse($data['from_date']), Carbon::parse($data['to_date']), $data['reason'] ?? null);
            if (! empty($data['approve'])) {
                try {
                    $this->desk->approve($leave);
                } catch (RuntimeException $e) {
                    throw new RuntimeException('The request is saved but not approved. '.$e->getMessage());
                }
            }

            return "Leave of {$employee->name} for {$leave->period} saved.";
        });
    }

    public function decide(Request $request, LeaveRequest $leave)
    {
        $data = $request->validate(['decision' => 'required|in:approve,reject,cancel', 'note' => 'nullable|string|max:255']);

        return $this->attempt(function () use ($data, $leave) {
            if ($data['decision'] === 'approve') {
                $this->guardOwn($leave->employee);
            }
            $leave = $this->desk->{$data['decision']}($leave, $data['note'] ?? null);

            return "Leave of {$leave->employee->name} for {$leave->period}: ".strtolower($leave->status).'.';
        });
    }

    public function storeHoliday(Request $request)
    {
        $data = $request->validate(['date' => 'required|date_format:Y-m-d', 'name' => 'required|string|max:100']);

        return $this->attempt(function () use ($data) {
            if ($existing = Holiday::whereDate('date', $data['date'])->first()) {
                throw new RuntimeException("{$existing->name} is already on this date.");
            }
            Holiday::create($data);

            return "{$data['name']} added.";
        });
    }

    public function destroyHoliday(Holiday $holiday)
    {
        $holiday->delete();

        return back()->with('success', "{$holiday->name} removed.");
    }

    public function storeType(Request $request)
    {
        $type = LeaveType::create($this->validatedType($request));

        return back()->with('success', "{$type->name} added.");
    }

    public function updateType(Request $request, LeaveType $type)
    {
        $data = $this->validatedType($request, $type);
        if ($data['is_paid'] !== $type->is_paid && LeaveRequest::where('leave_type_id', $type->id)->where('status', LeaveRequest::APPROVED)->exists()) {
            return back()->withErrors("{$type->name} is already used. Add a new leave type to change paid or unpaid.");
        }
        $type->update($data);

        return back()->with('success', "{$type->name} updated.");
    }

    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'leave_type_id' => 'required|exists:leave_types,id',
            'from_date' => 'required|date_format:Y-m-d',
            'to_date' => 'required|date_format:Y-m-d|after_or_equal:from_date',
            'reason' => 'nullable|string|max:500',
        ];
    }

    private function validatedType(Request $request, ?LeaveType $type = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('leave_types', 'name')->ignore($type?->id)],
            'days_per_year' => 'nullable|integer|min:0|max:366',
        ]);

        return $data + ['days_per_year' => null, 'is_paid' => $request->boolean('is_paid'), 'is_active' => $request->boolean('is_active')];
    }

    /** Nobody approves their own leave, except the owner. */
    private function guardOwn(Employee $employee): void
    {
        $user = auth()->user();
        if ($employee->user_id === $user->id && ! $user->isAdmin() && ! $user->isSuperAdmin()) {
            throw new RuntimeException('You cannot approve your own leave.');
        }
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
