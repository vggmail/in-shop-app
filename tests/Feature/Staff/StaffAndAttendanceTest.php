<?php

namespace Tests\Feature\Staff;

use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\StaffAttendance;
use App\Models\Tenant;
use App\Services\Staff\AttendanceBook;

class StaffAndAttendanceTest extends StaffTestCase
{
    private function profile(array $values = []): array
    {
        return $values + ['name' => 'Asha', 'joined_on' => '2026-11-10', 'status' => 'Active', 'weekly_off' => 2, 'salary_type' => 'Monthly', 'basic_salary' => 12000];
    }

    public function test_hr_adds_and_edits_staff_and_links_a_login(): void
    {
        $waiter = $this->as('Waiter');
        $this->as('HR');
        $this->send('/cp/staff', $this->profile(['user_id' => $waiter->id, 'designation' => 'Waiter']))->assertRedirect();

        $asha = Employee::firstOrFail();
        $this->assertSame([12000.0, $waiter->id, 2], [$asha->basic_salary, $asha->user_id, $asha->weekly_off]);
        $this->page("/cp/staff/{$asha->id}")->assertOk()->assertSee('12,000.00');
        $this->page('/cp/staff')->assertOk()->assertSee('Asha');

        $this->send('/cp/staff', $this->profile(['name' => 'Other', 'user_id' => $waiter->id]))->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $this->send("/cp/staff/{$asha->id}", $this->profile(['basic_salary' => 13000]), 'PUT')->assertRedirect();
        $this->assertSame(13000.0, $asha->fresh()->basic_salary);

        $log = ActivityLog::where('model_type', 'Employee')->get();
        $this->assertTrue($log->contains('action', 'salary changed'));
        $this->assertStringNotContainsString('13000', $log->pluck('details')->implode(' '), 'amounts stay out of the log');
    }

    public function test_leaving_needs_a_last_day_and_hides_the_person_afterwards(): void
    {
        $ravi = $this->staff();
        $this->send("/cp/staff/{$ravi->id}", $this->profile(['name' => 'Ravi', 'status' => 'Inactive']), 'PUT')->assertUnprocessable()->assertJsonValidationErrors('left_on');
        $this->send("/cp/staff/{$ravi->id}", $this->profile(['name' => 'Ravi', 'status' => 'Inactive', 'left_on' => '2026-12-10']), 'PUT')->assertRedirect();

        $this->page('/cp/attendance?date=2026-12-10')->assertSee('Ravi');
        $this->page('/cp/attendance?date=2026-12-11')->assertDontSee('data-staff="'.$ravi->id.'"', false);
        $this->assertStringContainsString('was not working here', $this->refusal(fn () => $this->mark($ravi->fresh(), '2026-12-11')));
        $this->assertDatabaseHas('employees', ['id' => $ravi->id]); // nobody is deleted
    }

    public function test_someone_without_the_salary_permission_neither_sees_nor_sets_salaries(): void
    {
        $ravi = $this->staff();
        $manager = $this->as('Manager');
        \Spatie\Permission\Models\Role::findByName('Manager')->givePermissionTo('staff.manage');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (["/cp/staff/{$ravi->id}", "/cp/staff/{$ravi->id}/edit", '/cp/staff', '/cp/staff/create'] as $path) {
            $this->page($path)->assertOk()->assertDontSee('15,000')->assertDontSee('basic_salary');
            $this->actingAs($manager->fresh());
        }
        $this->send("/cp/staff/{$ravi->id}", $this->profile(['name' => 'Ravi', 'basic_salary' => 99999]), 'PUT')->assertRedirect();
        $this->assertSame(15000.0, $ravi->fresh()->basic_salary);
        $this->actingAs($manager->fresh());
        $this->send('/cp/salary', [], 'GET')->assertForbidden();
    }

    public function test_pages_need_their_permission(): void
    {
        $this->staff();
        foreach (['Waiter' => [], 'Accountant' => [], 'Manager' => ['attendance', 'leaves'], 'HR' => ['staff', 'attendance', 'leaves', 'salary', 'extra-duty']] as $role => $allowed) {
            foreach (['staff', 'attendance', 'leaves', 'salary', 'extra-duty'] as $page) {
                $this->as($role);
                $this->assertSame(in_array($page, $allowed) ? 200 : 403, $this->page("/cp/{$page}")->status(), "{$role} on {$page}");
            }
        }
    }

    public function test_a_day_is_marked_for_everyone_in_one_go(): void
    {
        $ravi = $this->staff();
        $asha = $this->staff(['name' => 'Asha']);
        $sonu = $this->staff(['name' => 'Sonu']);
        $this->send('/cp/attendance', ['date' => '2026-12-18', 'rows' => [
            $ravi->id => ['status' => 'Present', 'check_in' => '10:25', 'check_out' => '20:00'],
            $asha->id => ['status' => 'Present', 'check_out' => '18:00'], // no check-in
            $sonu->id => ['status' => ''],
        ]])->assertRedirect()->assertSessionHasErrors();

        $row = StaffAttendance::sole();
        $this->assertSame([$ravi->id, true, 575, 95, false], [$row->employee_id, $row->is_late, $row->worked_minutes, $row->overtime_minutes, $row->overtime_manual]);

        $this->send('/cp/attendance', ['date' => '2026-12-18', 'rows' => [$ravi->id => ['status' => 'Present', 'check_in' => '10:00', 'check_out' => '20:00', 'overtime' => 1]]])->assertSessionHasNoErrors();
        $this->assertSame([60, true, false], [$row->fresh()->overtime_minutes, $row->fresh()->overtime_manual, $row->fresh()->is_late]);
        $this->assertSame(1, StaffAttendance::count());
        $this->assertTrue(ActivityLog::where('model_type', 'StaffAttendance')->where('action', 'updated')->exists(), 'a correction is in the log');

        $this->send('/cp/attendance', ['date' => '2026-12-18', 'rows' => [$ravi->id => ['status' => 'Absent', 'check_in' => '10:00', 'overtime' => 2]]]);
        $this->assertSame(['Absent', null, 0], [$row->fresh()->status, $row->fresh()->check_in, $row->fresh()->overtime_minutes]);
        $this->send('/cp/attendance', ['date' => '2026-12-18', 'rows' => [$ravi->id => ['status' => 'clear']]]);
        $this->assertSame(0, StaffAttendance::count());
    }

    public function test_a_night_shift_ends_after_midnight(): void
    {
        $row = $this->mark($this->staff(['shift_start' => '17:00']), '2026-12-18', 'Present', ['check_in' => '17:05', 'check_out' => '02:05']);
        $this->assertSame([540, 60, false], [$row->worked_minutes, $row->overtime_minutes, $row->is_late]);
    }

    public function test_what_cannot_be_marked(): void
    {
        $ravi = $this->staff();
        $this->assertStringContainsString('not come yet', $this->refusal(fn () => $this->mark($ravi, '2026-12-20')));
        $this->assertStringContainsString('not working here', $this->refusal(fn () => $this->mark($ravi, '2025-12-31')));
        $this->assertStringContainsString('day off', $this->refusal(fn () => $this->mark($ravi, '2026-12-13', 'Absent')));
        $this->assertStringContainsString('are the same', $this->refusal(fn () => $this->mark($ravi, '2026-12-18', 'Present', ['check_in' => '10:00', 'check_out' => '10:00'])));
        $this->assertSame(0, StaffAttendance::count());
    }

    public function test_the_month_counts_offs_holidays_and_unmarked_days(): void
    {
        $ravi = $this->staff();
        Holiday::create(['date' => '2026-11-09', 'name' => 'Diwali']);
        $this->markMonth($ravi, '2026-11', [3 => 'Absent', 4 => 'Half day', 5 => null, 9 => null]);
        $this->mark($ravi, '2026-11-08'); // a Sunday

        $t = app(AttendanceBook::class)->month($ravi, '2026-11')['totals'];
        $this->assertSame([30, 21, 1, 1, 6, 1, 1], [$t['employed'], $t['present'], $t['half'], $t['absent'], $t['off'], $t['off_worked'], $t['not_marked']]);

        $this->page('/cp/attendance/month?month=2026-11')->assertOk()->assertSee('Ravi');
        $csv = $this->page('/cp/attendance/month?month=2026-11&export=csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('Ravi,,21,1,1,0,0,6,1', $csv);
    }

    public function test_names_do_not_run_as_formulas_in_the_file(): void
    {
        $this->staff(['name' => '=HYPERLINK("x")']);
        $this->assertStringContainsString("'=HYPERLINK", $this->page('/cp/attendance/month?export=csv')->streamedContent());
    }

    public function test_the_super_admin_switches_the_new_menus(): void
    {
        $ravi = $this->staff();
        $this->assertNull(Tenant::menusFromForm(array_keys(Tenant::MENUS)), 'everything on, also what comes later');

        // A list saved before these menus existed: they are on
        $this->cafe->update(['enabled_menus' => ['dashboard', 'orders']]);
        $this->actingAsTenant($this->cafe->fresh());
        $this->assertTrue($this->cafe->fresh()->isMenuEnabled('payroll'));
        $this->assertFalse($this->cafe->fresh()->isMenuEnabled('bar'));
        $this->page('/cp/staff')->assertOk()->assertSee('Staff &amp; Salary', false)->assertSee('/cp/salary', false);

        // Switched off by the Super Admin: gone from the menu, and the address does not open either
        $this->cafe->update(['enabled_menus' => Tenant::menusFromForm(['dashboard', 'orders', 'staff'])]);
        $this->actingAsTenant($this->cafe->fresh());
        $this->page('/cp/staff')->assertOk()->assertDontSee('/cp/salary"', false)->assertDontSee('/cp/attendance"', false);
        foreach (['/cp/salary', '/cp/extra-duty', '/cp/attendance', '/cp/leaves', '/cp/my-work'] as $path) {
            $this->page($path)->assertForbidden();
        }
        $this->assertFalse(Tenant::make(['enabled_menus' => Tenant::menusFromForm([])])->isMenuEnabled('pos'), '"None" switches everything off');
        $this->assertNotNull($ravi->fresh());
    }

    private function refusal(\Closure $step): string
    {
        try {
            $step();
        } catch (\RuntimeException $e) {
            return $e->getMessage();
        }
        $this->fail('This should have been refused.');
    }
}
