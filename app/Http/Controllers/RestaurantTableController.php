<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveTableRequest;
use App\Models\ActivityLog;
use App\Models\RestaurantTable;
use App\Services\Menu\MenuSorter;
use App\Services\Tables\TableBoard;
use App\Services\Tables\TableQr;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Tables screen: tables, sections and QR codes. */
class RestaurantTableController extends Controller
{
    public function index()
    {
        $tables = RestaurantTable::ordered()->withCount('orders')->get();
        $occupied = TableBoard::openOrders()->whereNotNull('table_id')->pluck('table_id')->unique();

        return view('admin.tables.index', ['sections' => $tables->groupBy('section'), 'tables' => $tables, 'occupied' => $occupied]);
    }

    public function store(SaveTableRequest $request)
    {
        RestaurantTable::create($request->validated());

        return $this->saved($request, 'Table added.');
    }

    /** Several tables at once: prefix "T-", 1 to 10. */
    public function bulk(Request $request)
    {
        $data = $request->validate([
            'prefix' => 'nullable|string|max:20',
            'from' => 'required|integer|min:1|max:9999',
            'to' => 'required|integer|gte:from|max:9999',
        ] + SaveTableRequest::commonRules(), ['to.gte' => 'The last number cannot be lower than the first.']);

        $names = collect(range($data['from'], $data['to']))->map(fn ($n) => ltrim($data['prefix'] ?? '').$n);
        if ($names->count() > 100) {
            throw ValidationException::withMessages(['to' => 'Please add at most 100 tables at a time.']);
        }
        $taken = RestaurantTable::whereIn('name', $names)->pluck('name');
        if ($taken->isNotEmpty()) {
            throw ValidationException::withMessages(['from' => 'These tables already exist: '.$taken->take(10)->implode(', ').($taken->count() > 10 ? ' …' : '')]);
        }

        DB::transaction(fn () => $names->each(fn ($name) => RestaurantTable::create(['name' => $name] + $request->only('section', 'seats'))));

        return $this->saved($request, $names->count().' tables added.');
    }

    public function update(SaveTableRequest $request, $table)
    {
        RestaurantTable::findOrFail($table)->update($request->validated());

        return $this->saved($request, 'Table updated.');
    }

    public function reorder(Request $request, MenuSorter $sorter)
    {
        $data = $request->validate(['ids' => 'required|array|max:5000', 'ids.*' => 'integer']);
        $sorter->save(RestaurantTable::class, $data['ids']);

        return response()->json(['status' => true]);
    }

    /** Soft delete: its orders keep the table, its QR code stops working. */
    public function destroy($table)
    {
        $table = RestaurantTable::findOrFail($table);
        if (TableBoard::openOrders()->where('table_id', $table->id)->exists()) {
            return back()->with('error', "{$table->label} has an open order. Complete or cancel the order first.");
        }
        $table->delete();

        return back()->with('success', 'Table deleted.');
    }

    public function qr(Request $request, TableQr $qr, $table, string $format)
    {
        $table = RestaurantTable::findOrFail($table);

        return response($format === 'png' ? $qr->png($table) : $qr->svg($table), 200, [
            'Content-Type' => $format === 'png' ? 'image/png' : 'image/svg+xml',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="qr-'.(Str::slug($table->label) ?: 'table-'.$table->id).'.'.$format.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** The old code stops working at once, e.g. after a photo of it was passed around. */
    public function newQr($table)
    {
        $table = RestaurantTable::findOrFail($table);
        $table->qr_token = RestaurantTable::newToken();
        $table->saveQuietly(); // the token itself must not end up in the activity log
        ActivityLog::create([
            'user_id' => auth()->id(), 'action' => 'updated', 'model_type' => 'RestaurantTable', 'model_id' => $table->id,
            'details' => json_encode(['qr_code' => 'renewed']), 'ip_address' => request()->ip(),
        ]);

        return back()->with('success', "New QR code for {$table->label}. Please print it and replace the old one.");
    }

    /** Printable cards; ?ids=1,2 for some tables, otherwise all active ones. */
    public function print(Request $request, TableQr $qr)
    {
        $ids = array_filter(explode(',', (string) $request->query('ids')), 'ctype_digit');
        $tables = RestaurantTable::active()->when($ids, fn ($q) => $q->whereIn('id', $ids))->ordered()->get();

        return view('admin.tables.print', ['cards' => $tables->map(fn ($t) => ['table' => $t, 'svg' => $qr->svg($t)]), 'tenant' => app('tenant')]);
    }

    private function saved(Request $request, string $message)
    {
        if ($request->expectsJson()) {
            session()->flash('success', $message);

            return response()->json(['status' => true, 'message' => $message]);
        }

        return back()->with('success', $message);
    }
}
