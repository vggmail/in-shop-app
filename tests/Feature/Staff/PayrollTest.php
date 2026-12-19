<?php

namespace Tests\Feature\Staff;

use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\ExtraDuty;
use App\Models\LeaveType;
use App\Models\SalaryAdjustment;
use App\Models\SalaryPayment;
use App\Models\SalarySlip;
use App\Services\Staff\LeaveDesk;
use App\Services\Staff\Payroll;
use Carbon\Carbon;

class PayrollTest extends StaffTestCase
{
    private function preview(Employee $employee, string $month = '2026-11'): array
    {
        return app(Payroll::class)->preview($employee, $month);
    }

    private function leave(Employee $employee, string $type, string $date): void
    {
        $desk = app(LeaveDesk::class);
        $desk->approve($desk->apply($employee, LeaveType::where('name', $type)->firstOrFail(), Carbon::parse($date), Carbon::parse($date), null));
    }

    public function test_a_monthly_salary_by_thirtieths(): void
    {
        $ravi = $this->staff();
        $this->leave($ravi, 'Casual leave', '2026-11-03');
        $this->leave($ravi, 'Unpaid leave', '2026-11-04');
        $this->markMonth($ravi, '2026-11', [3 => null, 4 => null, 5 => 'Absent', 6 => 'Half day']);

        $sheet = $this->preview($ravi);
        $this->assertEquals([27.5, 13750, 13750, []], [$sheet['units'], $sheet['base'], $sheet['net'], $sheet['blockers']]); // 2 and a half days unpaid
    }

    public function test_joining_and_leaving_in_the_month(): void
    {
        $asha = $this->staff(['joined_on' => '2026-11-21']);
        $this->markMonth($asha, '2026-11');
        $this->assertEquals(5000, $this->preview($asha)['net']); // 10 days of 30

        $sonu = $this->staff(['left_on' => '2026-11-15', 'status' => 'Inactive']);
        $this->markMonth($sonu, '2026-11');
        $this->assertEquals(7500, $this->preview($sonu)['net']);
    }

    public function test_daily_and_hourly_staff(): void
    {
        $daily = $this->staff(['salary_type' => 'Daily', 'basic_salary' => 500]);
        $this->leave($daily, 'Sick leave', '2026-11-03');
        $this->markMonth($daily, '2026-11', [3 => null, 5 => 'Absent', 6 => 'Half day']);
        $this->mark($daily, '2026-11-08'); // Sunday
        $sheet = $this->preview($daily);
        $this->assertEquals([24.5, 12250], [$sheet['units'], $sheet['net']]); // 22 present + half + 1 paid leave + 1 Sunday

        $hourly = $this->staff(['salary_type' => 'Hourly', 'basic_salary' => 100, 'joined_on' => '2026-11-27']);
        $this->mark($hourly, '2026-11-27', 'Present', ['check_in' => '10:00', 'check_out' => '17:30']);
        $this->mark($hourly, '2026-11-28');
        $this->mark($hourly, '2026-11-30', 'Present', ['check_in' => '10:00', 'check_out' => '19:00']);
        $this->assertStringContainsString('paid by the hour', implode(' ', $this->preview($hourly)['blockers']));
        $this->mark($hourly, '2026-11-28', 'Absent');
        $sheet = $this->preview($hourly);
        $this->assertEquals([1550, 100, 1650, []], [$sheet['base'], $sheet['overtime'], $sheet['net'], $sheet['blockers']]); // 15.5 h and 1 h overtime
    }

    public function test_overtime_duty_and_adjustments_come_together(): void
    {
        $ravi = $this->staff();
        $this->markMonth($ravi, '2026-11');
        $this->mark($ravi, '2026-11-10', 'Present', ['check_in' => '10:00', 'check_out' => '20:00']); // 2 h × 62.50
        $this->as('HR');

        $this->send('/cp/extra-duty', ['employee_id' => $ravi->id, 'date' => '2026-11-15', 'reason' => 'Party', 'hours' => 4])->assertSessionHasNoErrors();
        $duty = ExtraDuty::sole();
        $this->assertSame([62.5, 250.0, 'Assigned'], [$duty->rate, $duty->amount, $duty->status]);
        $this->assertStringContainsString('extra duty is still open', implode(' ', $this->preview($ravi)['blockers']));
        $this->send("/cp/extra-duty/{$duty->id}/status", ['status' => 'Done'])->assertSessionHasNoErrors();

        $path = "/cp/salary/{$ravi->id}/2026-11/adjustments";
        $this->send($path, ['type' => 'Bonus', 'amount' => 1000, 'note' => 'Diwali'])->assertSessionHasNoErrors();
        $this->send($path, ['type' => 'Advance', 'amount' => 2000])->assertSessionHasNoErrors();
        $this->send($path, ['type' => 'Deduction', 'amount' => 100])->assertSessionHasNoErrors();
        $this->send($path, ['type' => 'Deduction', 'amount' => -5])->assertUnprocessable();

        $sheet = $this->preview($ravi);
        $this->assertEquals([125, 250, 16375, 14275], [$sheet['overtime'], $sheet['duty_total'], $sheet['gross'], $sheet['net']]);
        $this->page("/cp/salary/{$ravi->id}/2026-11")->assertOk()->assertSee('14,275.00')->assertSee('Party');
        $this->page('/cp/extra-duty?month=2026-11')->assertOk()->assertSee('Party');
    }

    public function test_an_unfinished_month_cannot_be_approved(): void
    {
        $ravi = $this->staff();
        $this->markMonth($ravi, '2026-11', [17 => null]);
        $this->assertRefused($this->send("/cp/salary/{$ravi->id}/2026-11/approve"), '1 working day(s) have no attendance');
        $this->assertRefused($this->send("/cp/salary/{$ravi->id}/2026-12/approve"), 'have no attendance');

        $free = $this->staff(['name' => 'New', 'basic_salary' => 0, 'joined_on' => '2026-11-30']);
        $this->mark($free, '2026-11-30');
        $this->assertRefused($this->send("/cp/salary/{$free->id}/2026-11/approve"), 'not entered yet');
        $this->assertSame(0, SalarySlip::count());
    }

    public function test_approval_closes_the_month_and_keeps_the_amounts(): void
    {
        $ravi = $this->staff();
        $this->markMonth($ravi, '2026-11');
        $this->send("/cp/salary/{$ravi->id}/2026-11/approve")->assertSessionHasNoErrors();
        $slip = SalarySlip::sole();
        $this->assertSame([15000.0, 'Unpaid'], [$slip->net, $slip->status]);

        $closed = 'is approved. Reopen it';
        $this->assertRefused($this->send("/cp/salary/{$ravi->id}/2026-11/approve"), $closed);
        foreach (['Absent', 'clear'] as $status) {
            $this->assertRefused($this->send('/cp/attendance', ['date' => '2026-11-10', 'rows' => [$ravi->id => ['status' => $status]]]), $closed);
        }
        $this->assertRefused($this->send("/cp/salary/{$ravi->id}/2026-11/adjustments", ['type' => 'Bonus', 'amount' => 5]), $closed);
        $this->assertRefused($this->send('/cp/extra-duty', ['employee_id' => $ravi->id, 'date' => '2026-11-15', 'reason' => 'x', 'hours' => 1]), $closed);

        $ravi->update(['basic_salary' => 30000]);
        $this->page("/cp/salary/{$ravi->id}/2026-11")->assertOk()->assertSee('15,000.00')->assertDontSee('30,000.00');
        $this->page("/cp/salary/slips/{$slip->id}")->assertOk()->assertSee('15,000.00');

        $this->send("/cp/salary/slips/{$slip->id}/reopen")->assertSessionHasNoErrors();
        $this->assertSame(0, SalarySlip::count());
        $this->send('/cp/attendance', ['date' => '2026-11-10', 'rows' => [$ravi->id => ['status' => 'Absent']]])->assertSessionHasNoErrors();
    }

    public function test_payments_in_parts(): void
    {
        $ravi = $this->staff();
        $this->markMonth($ravi, '2026-11');
        $slip = app(Payroll::class)->approve($ravi, '2026-11');
        $pay = ['paid_on' => '2026-12-05', 'method' => 'Cash'];
        $path = "/cp/salary/slips/{$slip->id}/payments";

        $this->assertRefused($this->send($path, $pay + ['amount' => 15000.01]), 'Only ₹15,000.00 is due');
        $this->send($path, ['paid_on' => '2026-12-25', 'amount' => 1, 'method' => 'Cash'])->assertUnprocessable();
        $this->send($path, $pay + ['amount' => 5000])->assertSessionHasNoErrors();
        $this->assertSame(['Partly paid', 10000.0], [$slip->fresh()->status, $slip->fresh()->due]);
        $this->assertRefused($this->send("/cp/salary/slips/{$slip->id}/reopen"), 'has payments');
        $this->send($path, $pay + ['amount' => 10000])->assertSessionHasNoErrors();
        $this->assertSame('Paid', $slip->fresh()->status);
        $this->assertRefused($this->send($path, $pay + ['amount' => 1]), 'Only ₹0.00 is due');

        foreach (SalaryPayment::pluck('id') as $id) {
            $this->send("/cp/salary/payments/{$id}", [], 'DELETE')->assertSessionHasNoErrors();
        }
        $this->assertSame(['Unpaid', 0.0], [$slip->fresh()->status, $slip->fresh()->paid_amount]);
        $this->send("/cp/salary/slips/{$slip->id}/reopen")->assertSessionHasNoErrors();
        $this->assertSame(2, SalaryPayment::withTrashed()->whereNull('salary_slip_id')->count(), 'removed payments are kept');
        $this->assertStringNotContainsString('5000', ActivityLog::where('model_type', 'SalarySlip')->pluck('details')->implode(' '));
    }

    public function test_more_deducted_than_earned_goes_to_the_next_month(): void
    {
        $ravi = $this->staff();
        $this->markMonth($ravi, '2026-11');
        app(Payroll::class)->adjust($ravi, '2026-11', 'Advance', 16000, null);
        $slip = app(Payroll::class)->approve($ravi, '2026-11');
        $this->assertSame([0.0, 'Paid'], [$slip->net, $slip->status]);

        $carried = SalaryAdjustment::where('month', '2026-12')->sole();
        $this->assertSame([1000.0, 'Advance'], [$carried->amount, $carried->type]);
        $this->assertRefused($this->send("/cp/salary/adjustments/{$carried->id}", [], 'DELETE'), 'month before');
        $this->assertSame(1000.0, $this->preview($ravi, '2026-12')['advance']);

        app(Payroll::class)->reopen($slip);
        $this->assertSame(0, SalaryAdjustment::where('month', '2026-12')->count());
    }

    public function test_the_list_the_file_and_the_rules(): void
    {
        $ravi = $this->staff();
        $this->markMonth($ravi, '2026-11');
        $this->as('HR');
        $this->page('/cp/salary?month=2026-11')->assertOk()->assertSee('Ready to approve')->assertSee('15,000.00');
        app(Payroll::class)->approve($ravi, '2026-11');
        $this->assertStringContainsString('Ravi,Monthly,15000,"30 days",15000,0,0,0,0,0,15000,0,15000,Unpaid', $this->page('/cp/salary?month=2026-11&export=csv')->streamedContent());

        $this->send('/cp/salary/rules', ['standard_hours' => 9, 'overtime_multiplier' => 2, 'overtime_after_minutes' => 0, 'late_after_minutes' => 5])->assertSessionHasNoErrors();
        $row = $this->mark($ravi, '2026-12-18', 'Present', ['check_in' => '10:06', 'check_out' => '19:30']);
        $this->assertSame([24, true], [$row->overtime_minutes, $row->is_late]);
        $this->assertSame(111.11, $this->preview($ravi, '2026-12')['overtime_rate']); // 15000 / 30 / 9 × 2
        $this->assertTrue(ActivityLog::where('model_type', 'HrSettings')->exists());
    }
}
