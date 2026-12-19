<?php

namespace Tests\Feature\Staff;

use App\Authorization\RolePermissionSync;
use App\Models\Employee;
use App\Models\HrSettings;
use App\Models\LeaveType;
use App\Models\Role;
use App\Models\StaffAttendance;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Staff\AttendanceBook;
use Carbon\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/** Today is Saturday 19 December 2026 in these tests; November 2026 has 30 days and five Sundays. */
abstract class StaffTestCase extends TestCase
{
    use InteractsWithTenancy;

    protected Tenant $cafe;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo(Carbon::parse('2026-12-19 12:00:00'));
        $this->cafe = $this->createTenant('cafea', ['cash_enabled' => true, 'takeaway_enabled' => true]);
        $this->actingAsTenant($this->cafe);
        RolePermissionSync::run();
        // The test database is emptied between tests, also of what the migration put in
        foreach ([['Casual leave', true, 12], ['Sick leave', true, 6], ['Unpaid leave', false, null]] as [$name, $paid, $days]) {
            LeaveType::firstOrCreate(['name' => $name], ['is_paid' => $paid, 'days_per_year' => $days, 'is_active' => true]);
        }
        HrSettings::current()->update(['standard_hours' => 8, 'overtime_multiplier' => 1, 'overtime_after_minutes' => 30, 'late_after_minutes' => 10]);
        $this->as('Admin');
    }

    protected function as(string $role): User
    {
        $user = User::firstOrCreate(['email' => strtolower($role).'@cafea.test'], ['name' => $role.' Person', 'password' => 'secret-pass', 'role_id' => Role::where('name', $role)->value('id')]);
        $this->actingAs($user);

        return $user;
    }

    protected function send(string $path, array $data = [], string $method = 'POST'): TestResponse
    {
        $response = $this->json($method, $this->tenantUrl($this->cafe, $path), $data);
        $this->actingAsTenant($this->cafe);

        return $response;
    }

    protected function page(string $path): TestResponse
    {
        $response = $this->get($this->tenantUrl($this->cafe, $path));
        $this->actingAsTenant($this->cafe);

        return $response;
    }

    /** Paid ₹15,000 a month (₹500 a day), off on Sundays, 10 to 18. */
    protected function staff(array $values = []): Employee
    {
        return Employee::create($values + [
            'name' => 'Ravi', 'joined_on' => '2026-01-01', 'salary_type' => 'Monthly', 'basic_salary' => 15000, 'weekly_off' => 0,
            'shift_start' => '10:00', 'shift_end' => '18:00', 'status' => 'Active',
        ]);
    }

    protected function mark(Employee $employee, string $date, string $status = 'Present', array $data = []): StaffAttendance
    {
        return app(AttendanceBook::class)->mark($employee, Carbon::parse($date), ['status' => $status] + $data);
    }

    /** Marks every working day of the month; $except: day of the month => status, or null to leave it out. */
    protected function markMonth(Employee $employee, string $month, array $except = [], array $times = []): void
    {
        [$from, $to] = AttendanceBook::range($month);
        for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
            if ($day->dayOfWeek === $employee->weekly_off || ! $employee->employedOn($day)) {
                continue;
            }
            $status = array_key_exists($day->day, $except) ? $except[$day->day] : 'Present';
            if ($status) {
                $this->mark($employee, $day->toDateString(), $status, $status === 'Present' ? $times : []);
            }
        }
    }

    /** The message of the refusal in the session. */
    protected function assertRefused(TestResponse $response, string $message): void
    {
        $response->assertRedirect()->assertSessionHasErrors();
        $this->assertStringContainsString($message, implode(' ', session('errors')->all()));
    }
}
