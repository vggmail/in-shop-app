<?php

namespace Tests\Feature\Staff;

use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\StaffAttendance;
use App\Services\Staff\LeaveDesk;
use App\Services\Staff\Payroll;

class LeaveTest extends StaffTestCase
{
    private function type(string $name = 'Casual leave'): int
    {
        return LeaveType::where('name', $name)->value('id');
    }

    private function leave(array $values = []): array
    {
        return $values + ['leave_type_id' => $this->type(), 'from_date' => '2026-12-21', 'to_date' => '2026-12-22', 'reason' => 'Wedding'];
    }

    public function test_staff_ask_and_the_manager_approves(): void
    {
        $ravi = $this->staff(['user_id' => $this->as('Waiter')->id]);
        $this->send('/cp/my-work/leaves', $this->leave())->assertRedirect()->assertSessionHasNoErrors();
        $request = LeaveRequest::sole();
        $this->assertSame(['Pending', 2, $ravi->id], [$request->status, $request->days, $request->employee_id]);
        $this->assertSame(0, StaffAttendance::count(), 'nothing happens before the approval');

        $this->as('Manager');
        $this->page('/cp/leaves')->assertOk()->assertSee('Wedding');
        $this->send("/cp/leaves/{$request->id}/decide", ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame(['Leave', 'Leave'], StaffAttendance::orderBy('date')->pluck('status')->all());
        $left = fn () => app(LeaveDesk::class)->balances($ravi, 2026)->first(fn ($b) => $b['type']->name === 'Casual leave')['left'];
        $this->assertSame(10, $left());

        // Cancelling gives the days back
        $this->send("/cp/leaves/{$request->id}/decide", ['decision' => 'cancel'])->assertSessionHasNoErrors();
        $this->assertSame([0, 'Cancelled', 12], [StaffAttendance::count(), $request->fresh()->status, $left()]);
        $this->assertRefused($this->send("/cp/leaves/{$request->id}/decide", ['decision' => 'approve']), 'already Cancelled');
    }

    public function test_days_off_are_not_counted(): void
    {
        $ravi = $this->staff();
        Holiday::create(['date' => '2026-12-25', 'name' => 'Christmas']);
        $this->send('/cp/leaves', $this->leave(['employee_id' => $ravi->id, 'from_date' => '2026-12-24', 'to_date' => '2026-12-28', 'approve' => 1]))->assertSessionHasNoErrors();
        $this->assertSame(3, LeaveRequest::sole()->days); // Thu, Sat, Mon
        $this->assertSame(3, StaffAttendance::count());
        $this->assertRefused($this->send('/cp/leaves', $this->leave(['employee_id' => $ravi->id, 'from_date' => '2026-12-20', 'to_date' => '2026-12-20'])), 'all days off');
    }

    public function test_balance_overlap_and_year(): void
    {
        $ravi = $this->staff();
        LeaveType::whereKey($this->type())->update(['days_per_year' => 2]);
        $this->assertRefused($this->send('/cp/leaves', $this->leave(['employee_id' => $ravi->id, 'to_date' => '2026-12-23'])), '2 day(s) left');
        $this->send('/cp/leaves', $this->leave(['employee_id' => $ravi->id]))->assertSessionHasNoErrors();
        $this->assertRefused($this->send('/cp/leaves', $this->leave(['employee_id' => $ravi->id, 'from_date' => '2026-12-22'])), 'already a leave request');
        $this->assertRefused($this->send('/cp/leaves', $this->leave(['employee_id' => $ravi->id, 'from_date' => '2026-12-30', 'to_date' => '2027-01-02'])), 'for each year');
        $this->send('/cp/leaves', $this->leave(['employee_id' => $ravi->id, 'leave_type_id' => $this->type('Unpaid leave'), 'from_date' => '2026-12-23', 'to_date' => '2026-12-31']))->assertSessionHasNoErrors();
    }

    public function test_marked_days_and_leave_do_not_mix(): void
    {
        $ravi = $this->staff();
        $this->mark($ravi, '2026-12-17');
        $this->mark($ravi, '2026-12-18', 'Absent');
        $this->assertRefused($this->send('/cp/leaves', $this->leave(['employee_id' => $ravi->id, 'from_date' => '2026-12-17', 'to_date' => '2026-12-18', 'approve' => 1])), 'saved but not approved');
        $this->assertSame(['Present', 'Absent'], StaffAttendance::orderBy('date')->pluck('status')->all(), 'a refused approval changes nothing');
        $this->assertSame('Pending', LeaveRequest::sole()->status);
        $this->send('/cp/leaves/'.LeaveRequest::sole()->id.'/decide', ['decision' => 'reject', 'note' => 'He came']);

        // Absent first, leave approved later: the day becomes leave, and is then closed for marking
        $this->send('/cp/leaves', $this->leave(['employee_id' => $ravi->id, 'from_date' => '2026-12-18', 'to_date' => '2026-12-18', 'approve' => 1]))->assertSessionHasNoErrors();
        $this->assertSame('Leave', StaffAttendance::whereDate('date', '2026-12-18')->value('status'));
        $this->assertRefused($this->send('/cp/attendance', ['date' => '2026-12-18', 'rows' => [$ravi->id => ['status' => 'Present']]]), 'on approved leave');
    }

    public function test_nobody_approves_their_own_leave_except_the_owner(): void
    {
        $manager = $this->staff(['name' => 'Meena', 'user_id' => $this->as('Manager')->id]);
        $this->send('/cp/my-work/leaves', $this->leave())->assertSessionHasNoErrors();
        $id = LeaveRequest::where('employee_id', $manager->id)->value('id');
        $this->assertRefused($this->send("/cp/leaves/{$id}/decide", ['decision' => 'approve']), 'your own leave');
        $this->as('Admin');
        $this->send("/cp/leaves/{$id}/decide", ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame('Approved', LeaveRequest::find($id)->status);
    }

    public function test_my_work_shows_only_the_own_things(): void
    {
        $other = $this->staff(['name' => 'Asha']);
        $this->markMonth($other, '2026-11');
        $slip = app(Payroll::class)->approve($other, '2026-11');
        $foreign = app(LeaveDesk::class)->apply($other, LeaveType::find($this->type()), now()->startOfDay()->addDays(2), now()->startOfDay()->addDays(2), 'Private reason');

        $waiter = $this->as('Waiter');
        $this->page('/cp/my-work')->assertForbidden(); // not linked yet
        $mine = $this->staff(['name' => 'Ravi', 'user_id' => $waiter->id]);
        $this->markMonth($mine, '2026-11');
        $own = app(Payroll::class)->approve($mine, '2026-11');

        $this->page('/cp/my-work')->assertOk()->assertSee('Ravi')->assertSee('15,000.00')->assertDontSee('Private reason');
        $this->page("/cp/my-work/slips/{$own->id}")->assertOk()->assertSee('November 2026');
        $this->page("/cp/my-work/slips/{$slip->id}")->assertNotFound();
        $this->send("/cp/my-work/leaves/{$foreign->id}/withdraw")->assertNotFound();
        $this->page("/cp/salary/slips/{$own->id}")->assertForbidden();

        $this->send('/cp/my-work/leaves', $this->leave(['from_date' => '2026-12-28', 'to_date' => '2026-12-28']));
        $this->send('/cp/my-work/leaves/'.LeaveRequest::where('employee_id', $mine->id)->value('id').'/withdraw')->assertSessionHasNoErrors();
        $this->assertSame('Cancelled', LeaveRequest::where('employee_id', $mine->id)->value('status'));
    }

    public function test_holidays_and_leave_types(): void
    {
        $this->as('HR');
        $this->send('/cp/holidays', ['date' => '2026-12-25', 'name' => 'Christmas'])->assertSessionHasNoErrors();
        $this->assertRefused($this->send('/cp/holidays', ['date' => '2026-12-25', 'name' => 'Again']), 'already on this date');
        $this->send('/cp/leave-types', ['name' => 'Marriage leave', 'days_per_year' => 5, 'is_paid' => 1, 'is_active' => 1])->assertSessionHasNoErrors();
        $type = LeaveType::where('name', 'Marriage leave')->sole();
        $this->assertSame([5, true], [$type->days_per_year, $type->is_paid]);
        $ravi = $this->staff();
        foreach (['requests', 'balances', 'holidays', 'types'] as $tab) {
            $this->page("/cp/leaves?tab={$tab}")->assertOk();
        }
        $this->send('/cp/holidays/'.Holiday::sole()->id, [], 'DELETE')->assertRedirect();
        $this->assertSame(0, Holiday::count());

        // Paid or unpaid of a used type stays: old months depend on it
        $this->send('/cp/leaves', $this->leave(['employee_id' => $ravi->id, 'approve' => 1]))->assertSessionHasNoErrors();
        $this->assertRefused($this->send('/cp/leave-types/'.$this->type(), ['name' => 'Casual leave', 'days_per_year' => 12, 'is_active' => 1], 'PUT'), 'already used');
    }
}
