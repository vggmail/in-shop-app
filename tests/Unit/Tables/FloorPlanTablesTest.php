<?php

namespace Tests\Unit\Tables;

use App\Models\RestaurantTable;
use App\Services\Tables\FloorPlanTables;
use PHPUnit\Framework\TestCase;

class FloorPlanTablesTest extends TestCase
{
    public function test_ranges_become_numbered_tables_with_their_section(): void
    {
        $tables = FloorPlanTables::tablesIn([
            ['is_deleted' => '0', 'name' => ' Hall ', 'start' => '1', 'end' => '3'],
            ['is_deleted' => '1', 'name' => 'Old Bar', 'start' => '50', 'end' => '60'],
            ['name' => 'Roof', 'start' => 3, 'end' => 4], // 3 is already in the hall
        ]);

        $this->assertSame([1 => 'Hall', 2 => 'Hall', 3 => 'Hall', 4 => 'Roof'], $tables);
    }

    public function test_without_floor_plans_the_defaults_apply(): void
    {
        $this->assertCount(30, FloorPlanTables::tablesIn(null));
        $this->assertSame('Bar', FloorPlanTables::tablesIn([])[30]);
    }

    public function test_wrong_ranges_are_harmless(): void
    {
        $this->assertSame([], FloorPlanTables::tablesIn([['name' => 'A', 'start' => 9, 'end' => 2], ['name' => 'B', 'start' => '', 'end' => 'x'], ['name' => 'C']]));
        $this->assertCount(FloorPlanTables::MAX_TABLES, FloorPlanTables::tablesIn([['name' => 'A', 'start' => -5, 'end' => 999999999]]));
    }

    public function test_labels(): void
    {
        $this->assertSame('Table 5', RestaurantTable::label('5'));
        $this->assertSame('Window 2', RestaurantTable::label('Window 2'));
    }

    public function test_tokens_are_long_lower_case_and_different(): void
    {
        $tokens = array_map(fn () => RestaurantTable::newToken(), range(1, 200));
        $this->assertCount(200, array_unique($tokens));
        $this->assertMatchesRegularExpression('/^[a-z0-9]{20}$/', $tokens[0]);
    }
}
