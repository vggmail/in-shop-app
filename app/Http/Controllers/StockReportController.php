<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\StockMovement;
use App\Services\Inventory\StockLedger;
use App\Support\Csv;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** Available, consumed and remaining stock of a period, on one page. */
class StockReportController extends Controller
{
    private const HEAD = ['Ingredient', 'Unit', 'Opening', 'Stock in', 'Available', 'Consumed', 'Wasted', 'Adjusted', 'Remaining', 'Value of remaining'];

    public function __invoke(Request $request, StockLedger $ledger)
    {
        $data = $request->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from']);
        $to = isset($data['to']) ? Carbon::parse($data['to']) : now()->startOfDay();
        $from = isset($data['from']) ? Carbon::parse($data['from']) : $to->copy()->startOfMonth();

        $rows = $ledger->report($from, $to)->each(fn ($i) => $i->value = round(max(0, $i->remaining) * (float) $i->cost_per_unit, 2));
        if ($request->query('export') === 'csv') {
            return Csv::download("stock-{$from->toDateString()}-to-{$to->toDateString()}.csv", self::HEAD, $rows->map(fn ($i) => [
                $i->name, $i->unit, $i->opening, $i->received, $i->available, $i->consumed, $i->wasted, $i->adjusted, $i->remaining, $i->value,
            ]));
        }

        // Pieces of ready items: what the orders took, less what cancelled orders gave back
        $sold = StockMovement::whereNotNull('item_id')->whereBetween('created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->groupBy('item_id')->selectRaw('item_id, -SUM(quantity) as sold')->pluck('sold', 'item_id');
        $items = Item::ordered()->get(['id', 'name', 'stock_quantity', 'low_stock_limit'])->each(fn ($i) => $i->sold = (float) ($sold[$i->id] ?? 0));

        return view('admin.inventory.report', compact('from', 'to', 'rows', 'items'));
    }
}
