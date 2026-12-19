<?php

namespace App\Services\Tables;

use App\Models\Order;
use App\Models\RestaurantTable;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;

/**
 * Keeps the real tables in step with the floor plans (section + number range)
 * that the store settings and the Super Admin form edit.
 *
 * Only the numbers a save really added, removed or moved to another section are
 * touched, so tables added, renamed or deleted on the Tables screen stay so.
 * Works on the current (default) database.
 */
class FloorPlanTables
{
    public const DEFAULTS = [
        ['name' => 'Main Hall (A/C)', 'start' => 1, 'end' => 15],
        ['name' => 'Outdoor (Non A/C)', 'start' => 16, 'end' => 25],
        ['name' => 'Bar', 'start' => 26, 'end' => 30],
    ];

    /** A typing mistake such as 1 to 10000 must not create thousands of tables. */
    public const MAX_TABLES = 500;

    /**
     * Table name => section for a set of floor plans.
     *
     * @return array<int|string, string>
     */
    public static function tablesIn(?array $plans): array
    {
        $tables = [];
        foreach ($plans ?: self::DEFAULTS as $plan) {
            if (! empty($plan['is_deleted']) || ! is_numeric($plan['start'] ?? null) || ! is_numeric($plan['end'] ?? null)) {
                continue;
            }
            for ($n = max(1, (int) $plan['start']); $n <= (int) $plan['end'] && count($tables) < self::MAX_TABLES; $n++) {
                $tables[$n] ??= mb_substr(trim((string) ($plan['name'] ?? '')) ?: 'Main Hall', 0, RestaurantTable::SECTION_MAX);
            }
        }

        return $tables;
    }

    /** First time only: create the tables and link the dine-in orders already made. */
    public function createFirst(Tenant $tenant): int
    {
        if (RestaurantTable::withTrashed()->exists()) {
            return 0;
        }
        $tables = self::tablesIn($tenant->floor_plans);

        DB::transaction(function () use ($tables) {
            foreach ($tables as $name => $section) {
                $id = $this->insert((string) $name, $section);
                Order::withTrashed()->where('order_type', 'Dine-in')->whereNull('table_id')->where('table_number', (string) $name)
                    ->toBase()->update(['table_id' => $id]);
            }
        });

        return count($tables);
    }

    /** Apply what changed between two versions of the floor plans. */
    public function apply(?array $before, ?array $after): void
    {
        $old = self::tablesIn($before);
        $new = self::tablesIn($after);

        DB::transaction(function () use ($old, $new) {
            foreach ($new as $name => $section) {
                if (($old[$name] ?? null) === $section) {
                    continue;
                }
                $table = RestaurantTable::where('name', (string) $name)->first();
                $table ? $table->update(['section' => $section, 'is_active' => true]) : $this->insert((string) $name, $section);
            }
            // Out of every range: switched off, not deleted. It keeps its QR code and history.
            foreach (array_keys(array_diff_key($old, $new)) as $name) {
                RestaurantTable::active()->where('name', (string) $name)->where('section', $old[$name])->first()?->update(['is_active' => false]);
            }
        });
    }

    /** Without an activity log line per table: this is setup, not staff work. */
    private function insert(string $name, string $section): int
    {
        return RestaurantTable::withoutEvents(function () use ($name, $section) {
            $table = new RestaurantTable(['name' => $name, 'section' => $section, 'sort_order' => RestaurantTable::nextPosition()]);
            $table->qr_token = RestaurantTable::newToken();
            $table->save();

            return $table->id;
        });
    }
}
