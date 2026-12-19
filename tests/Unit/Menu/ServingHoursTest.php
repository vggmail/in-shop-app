<?php

namespace Tests\Unit\Menu;

use App\Models\Category;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ServingHoursTest extends TestCase
{
    /** [from, until, time, served?] - also used against the SQL version of the rule */
    public static function windows(): array
    {
        return [
            'no hours set' => [null, null, '03:00', true],
            'before opening' => ['08:00', '11:00', '07:59', false],
            'at opening' => ['08:00', '11:00', '08:00', true],
            'last minute' => ['08:00', '11:00', '10:59', true],
            'at closing' => ['08:00', '11:00', '11:00', false],
            'over midnight, late evening' => ['22:00', '02:00', '23:30', true],
            'over midnight, after midnight' => ['22:00', '02:00', '01:30', true],
            'over midnight, daytime' => ['22:00', '02:00', '12:00', false],
            'only a start, too early' => ['17:00', null, '16:00', false],
            'only a start, later' => ['17:00', null, '23:59', true],
            'only an end, before it' => [null, '11:00', '09:00', true],
            'only an end, after it' => [null, '11:00', '12:00', false],
            'same start and end is all day' => ['09:00', '09:00', '20:00', true],
            'form value without leading zero' => ['8:00', '11:00', '09:30', true],
        ];
    }

    #[DataProvider('windows')]
    public function test_serving_hours(?string $from, ?string $until, string $at, bool $served): void
    {
        $category = new Category(['available_from' => $from, 'available_until' => $until]);

        $this->assertSame($served, $category->isServedAt(Carbon::parse("2026-12-18 $at")));
    }
}
