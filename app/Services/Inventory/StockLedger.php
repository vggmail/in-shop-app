<?php

namespace App\Services\Inventory;

use App\Models\ActivityLog;
use App\Models\Ingredient;
use App\Models\StockMovement;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Every change of ingredient stock goes through here (orders use OrderStock, which
 * writes the same kind of rows). The stock on hand is ingredients.stock_quantity and
 * every change is a stock_movements row in the same transaction, so the history always
 * adds up to the stock on hand: opening + purchased + used + wastage + adjusted.
 */
class StockLedger
{
    public const OPENING = 'Opening';

    public const PURCHASE = 'Purchase';

    public const WASTAGE = 'Wastage';

    public const ADJUSTMENT = 'Adjustment';

    /** Stock that was there when the ingredient was added. Zero writes nothing. */
    public function open(Ingredient $ingredient, float $quantity, string $note = 'Opening stock'): ?StockMovement
    {
        return $quantity == 0 ? null : $this->post($ingredient, round($quantity, 3), self::OPENING, $note);
    }

    /** Stock bought or received. */
    public function stockIn(Ingredient $ingredient, float $quantity, ?string $note = null): StockMovement
    {
        $quantity = $this->positive($quantity);

        return $this->post($ingredient, $quantity, self::PURCHASE, $note ?: 'Stock received');
    }

    /** A bill was a mistake: what it put in goes out again. Can end below zero when some was used already. */
    public function takeBack(Ingredient $ingredient, float $quantity, string $note): StockMovement
    {
        return $this->post($ingredient, -$this->positive($quantity), self::PURCHASE, $note);
    }

    /** Stock thrown away or spilled. Refuses more than is on hand. */
    public function wastage(Ingredient $ingredient, float $quantity, string $note): StockMovement
    {
        $quantity = $this->positive($quantity);

        return DB::transaction(function () use ($ingredient, $quantity, $note) {
            $locked = $this->lock($ingredient);
            if ($quantity > (float) $locked->stock_quantity) {
                throw new RuntimeException('Only '.rtrim(rtrim(number_format((float) $locked->stock_quantity, 3, '.', ''), '0'), '.').' '.$locked->unit.' of '.$locked->name.' is in stock.');
            }

            return $this->post($locked, -$quantity, self::WASTAGE, $note);
        });
    }

    /**
     * A physical count: the stock on hand becomes $counted. The difference is recorded
     * as an adjustment. Returns null when the count matches.
     */
    public function count(Ingredient $ingredient, float $counted, ?string $note = null): ?StockMovement
    {
        if ($counted < 0) {
            throw new RuntimeException('The counted quantity cannot be negative.');
        }

        return DB::transaction(function () use ($ingredient, $counted, $note) {
            $locked = $this->lock($ingredient);
            $difference = round($counted - (float) $locked->stock_quantity, 3);

            return $difference == 0 ? null : $this->post($locked, $difference, self::ADJUSTMENT, $note ?: 'Physical count');
        });
    }

    /**
     * Totals by kind, all time. "used" is everything the orders took, net of what they gave back.
     *
     * @return array{opening: float, purchased: float, used: float, wastage: float, adjusted: float, available: float}
     */
    public function summary(Ingredient $ingredient): array
    {
        $totals = StockMovement::where('ingredient_id', $ingredient->id)
            ->selectRaw('reason, SUM(quantity) as total')
            ->groupBy('reason')
            ->pluck('total', 'reason')
            ->map(fn ($total) => (float) $total);

        $opening = $totals[self::OPENING] ?? 0.0;
        $purchased = $totals[self::PURCHASE] ?? 0.0;
        $wastage = $totals[self::WASTAGE] ?? 0.0;
        $adjusted = $totals[self::ADJUSTMENT] ?? 0.0;
        $available = round($totals->sum(), 3);

        return [
            'opening' => round($opening, 3),
            'purchased' => round($purchased, 3),
            'used' => round($available - $opening - $purchased - $wastage - $adjusted, 3),
            'wastage' => round($wastage, 3),
            'adjusted' => round($adjusted, 3),
            'available' => $available,
        ];
    }

    /**
     * Every ingredient over a period: what was there, came in, went out and is left.
     * available = opening + received; remaining = available - consumed - wasted + adjusted.
     *
     * @return Collection<int, Ingredient> with these figures as attributes
     */
    public function report(Carbon $from, Carbon $to): Collection
    {
        $start = $from->copy()->startOfDay();
        $end = $to->copy()->endOfDay();
        $kinds = [self::OPENING, self::PURCHASE, self::WASTAGE, self::ADJUSTMENT];
        $rows = StockMovement::whereNotNull('ingredient_id')->where('created_at', '<=', $end)->groupBy('ingredient_id')
            ->selectRaw('ingredient_id,
                SUM(CASE WHEN created_at < ? THEN quantity ELSE 0 END) as before_period,
                SUM(CASE WHEN created_at >= ? AND reason IN (?, ?) THEN quantity ELSE 0 END) as received,
                SUM(CASE WHEN created_at >= ? AND reason = ? THEN quantity ELSE 0 END) as wasted,
                SUM(CASE WHEN created_at >= ? AND reason = ? THEN quantity ELSE 0 END) as adjusted,
                SUM(CASE WHEN created_at >= ? AND reason NOT IN (?, ?, ?, ?) THEN quantity ELSE 0 END) as consumed',
                [$start, $start, self::OPENING, self::PURCHASE, $start, self::WASTAGE, $start, self::ADJUSTMENT, $start, ...$kinds])
            ->get()->keyBy('ingredient_id');

        return Ingredient::orderBy('name')->get()->each(function (Ingredient $ingredient) use ($rows) {
            $row = $rows->get($ingredient->id);
            $figure = fn (string $name) => round((float) ($row->$name ?? 0), 3) + 0.0;
            $ingredient->opening = $figure('before_period');
            $ingredient->received = $figure('received');
            $ingredient->available = round($ingredient->opening + $ingredient->received, 3);
            $ingredient->consumed = round(0 - $figure('consumed'), 3) + 0.0;
            $ingredient->wasted = round(0 - $figure('wasted'), 3) + 0.0;
            $ingredient->adjusted = $figure('adjusted');
            $ingredient->remaining = round($ingredient->available - $ingredient->consumed - $ingredient->wasted + $ingredient->adjusted, 3);
        });
    }

    /** Every movement, oldest first, with the stock after each one. */
    public function history(Ingredient $ingredient): Collection
    {
        $rows = StockMovement::where('ingredient_id', $ingredient->id)
            ->with(['order:id,order_number', 'user:id,name'])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $balance = 0.0;
        foreach ($rows as $row) {
            $balance = round($balance + (float) $row->quantity, 3);
            $row->balance = $balance;
        }

        return $rows;
    }

    private function lock(Ingredient $ingredient): Ingredient
    {
        return Ingredient::withTrashed()->whereKey($ingredient->id)->lockForUpdate()->firstOrFail();
    }

    private function post(Ingredient $ingredient, float $quantity, string $reason, ?string $note): StockMovement
    {
        return DB::transaction(function () use ($ingredient, $quantity, $reason, $note) {
            $locked = $this->lock($ingredient);
            $before = (float) $locked->stock_quantity;
            Ingredient::withTrashed()->whereKey($locked->id)->increment('stock_quantity', $quantity); // on the query: no second log entry
            if (in_array($reason, [self::WASTAGE, self::ADJUSTMENT], true)) {
                ActivityLog::record($reason === self::WASTAGE ? 'wastage' : 'stock corrected', 'Ingredient', $locked->id, $locked->name, [
                    'stock' => ['old' => $before, 'new' => round($before + $quantity, 3)], 'reason' => ['old' => null, 'new' => $note],
                ]);
            }

            return StockMovement::create([
                'ingredient_id' => $locked->id,
                'quantity' => $quantity,
                'reason' => $reason,
                'note' => $note !== null ? mb_substr($note, 0, 255) : null,
                'user_id' => auth()->id(),
            ]);
        });
    }

    private function positive(float $quantity): float
    {
        $quantity = round($quantity, 3);
        if ($quantity <= 0) {
            throw new RuntimeException('The quantity must be more than zero.');
        }

        return $quantity;
    }
}
