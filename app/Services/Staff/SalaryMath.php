<?php

namespace App\Services\Staff;

/**
 * The salary rules, as plain sums without a database.
 *
 * A day of a monthly salary is always salary / 30, also in months of 28 or 31 days. Weekly
 * offs and holidays are paid for monthly staff; daily and hourly staff are paid for work.
 */
final class SalaryMath
{
    public const MONTH_DAYS = 30;

    /** What one normal hour of this person is worth. */
    public static function hourRate(string $type, float $basic, float $hoursPerDay): float
    {
        return match ($type) {
            'Hourly' => $basic,
            'Daily' => $hoursPerDay > 0 ? $basic / $hoursPerDay : 0.0,
            default => $hoursPerDay > 0 ? $basic / self::MONTH_DAYS / $hoursPerDay : 0.0,
        };
    }

    /** Per hour, in rupees and paise: the person's own rate, or the normal hour times the cafe's multiplier. */
    public static function overtimeRate(string $type, float $basic, float $hoursPerDay, float $multiplier, ?float $fixed): float
    {
        return round($fixed ?? self::hourRate($type, $basic, $hoursPerDay) * $multiplier, 2);
    }

    /**
     * Days of 30 that a monthly salary is paid for.
     *
     * @param  int  $employedDays  days of this month the person was employed
     * @param  float  $unpaidDays  absent + unpaid leave + half of each half day
     */
    public static function payableDays(int $monthDays, int $employedDays, float $unpaidDays): float
    {
        $paid = $employedDays - $unpaidDays;
        if ($paid <= 0) {
            return 0.0;
        }
        $base = $employedDays >= $monthDays ? self::MONTH_DAYS : min(self::MONTH_DAYS, $employedDays);
        $days = $base - $unpaidDays;

        return $days > 0 ? $days : min($paid, self::MONTH_DAYS); // 30 days absent in a month of 31: the one day is paid
    }

    /** Salary before overtime, extra duty and adjustments. */
    public static function base(string $type, float $basic, float $units): float
    {
        return round($type === 'Monthly' ? $basic / self::MONTH_DAYS * $units : $basic * $units, 2);
    }

    /**
     * Minutes between two clock times; an end before the start is after midnight.
     */
    public static function minutesBetween(string $from, string $to): int
    {
        $minutes = fn (string $time) => (int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2);

        return ($minutes($to) - $minutes($from) + 1440) % 1440;
    }

    /** Everything beyond the normal day, once it is at least $after minutes; a few minutes are not overtime. */
    public static function overtimeMinutes(int $workedMinutes, float $hoursPerDay, int $after): int
    {
        $extra = $workedMinutes - (int) round($hoursPerDay * 60);

        return $extra > 0 && $extra >= $after ? $extra : 0;
    }

    public static function isLate(?string $checkIn, ?string $shiftStart, int $after): bool
    {
        if (! $checkIn || ! $shiftStart) {
            return false;
        }
        $minutes = self::minutesBetween($shiftStart, $checkIn);

        return $minutes > $after && $minutes < 720; // more than 12 hours "late" is early for the shift
    }
}
