<?php

namespace Tests\Unit\Staff;

use App\Services\Staff\SalaryMath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SalaryMathTest extends TestCase
{
    /** month days, employed days, unpaid days => days of 30 that are paid */
    public static function months(): array
    {
        return [
            'full month of 31' => [31, 31, 0, 30.0],
            'full month of 28' => [28, 28, 0, 30.0],
            'two absent' => [31, 31, 2, 28.0],
            'one absent in February' => [28, 28, 1, 29.0],
            'half a day' => [30, 30, 0.5, 29.5],
            'joined with 12 days to go' => [31, 12, 0, 12.0],
            'joined on the 2nd of a month of 31' => [31, 30, 0, 30.0],
            'joined late and absent once' => [31, 12, 1, 11.0],
            'absent all of February' => [28, 28, 28, 0.0],
            'absent all of a month of 31' => [31, 31, 31, 0.0],
            'came on one day of 31' => [31, 31, 30, 1.0],
            'not employed' => [31, 0, 0, 0.0],
        ];
    }

    #[DataProvider('months')]
    public function test_payable_days(int $month, int $employed, float $unpaid, float $expected): void
    {
        $this->assertSame($expected, (float) SalaryMath::payableDays($month, $employed, $unpaid));
    }

    public function test_a_day_of_a_monthly_salary_is_one_thirtieth(): void
    {
        $this->assertSame(15000.0, SalaryMath::base('Monthly', 15000, 30));
        $this->assertSame(14000.0, SalaryMath::base('Monthly', 15000, 28));
        $this->assertSame(333.33, SalaryMath::base('Monthly', 10000, 1));
        $this->assertSame(10000.0, SalaryMath::base('Monthly', 10000, 30), 'no paise lost by rounding the day first');
        $this->assertSame(12500.0, SalaryMath::base('Daily', 500, 25));
    }

    public function test_overtime_rate(): void
    {
        $this->assertSame(62.5, SalaryMath::overtimeRate('Monthly', 15000, 8, 1, null));
        $this->assertSame(125.0, SalaryMath::overtimeRate('Monthly', 15000, 8, 2, null));
        $this->assertSame(60.0, SalaryMath::overtimeRate('Daily', 480, 8, 1, null));
        $this->assertSame(100.0, SalaryMath::overtimeRate('Hourly', 100, 8, 1, null));
        $this->assertSame(80.0, SalaryMath::overtimeRate('Monthly', 15000, 8, 2, 80.0), 'the own rate wins');
        $this->assertSame(0.0, SalaryMath::overtimeRate('Monthly', 15000, 8, 2, 0.0), 'an own rate of zero is a rate');
    }

    public function test_hours_also_after_midnight(): void
    {
        $this->assertSame(480, SalaryMath::minutesBetween('10:00', '18:00'));
        $this->assertSame(540, SalaryMath::minutesBetween('17:00:00', '02:00:00'));
        $this->assertSame(60, SalaryMath::overtimeMinutes(540, 8, 30));
        $this->assertSame(0, SalaryMath::overtimeMinutes(500, 8, 30), '20 minutes are not overtime');
        $this->assertSame(30, SalaryMath::overtimeMinutes(510, 8, 30));
        $this->assertSame(0, SalaryMath::overtimeMinutes(480, 8, 0));
    }

    public function test_late(): void
    {
        $this->assertFalse(SalaryMath::isLate('10:10', '10:00', 10));
        $this->assertTrue(SalaryMath::isLate('10:11', '10:00', 10));
        $this->assertFalse(SalaryMath::isLate('09:40', '10:00', 10), 'early is not late');
        $this->assertTrue(SalaryMath::isLate('00:20', '23:30', 10), 'late after midnight');
        $this->assertFalse(SalaryMath::isLate(null, '10:00', 10));
    }
}
