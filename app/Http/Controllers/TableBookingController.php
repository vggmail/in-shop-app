<?php

namespace App\Http\Controllers;

use App\Models\RestaurantTable;
use App\Realtime\Etag;
use App\Services\Tables\TableBoard;
use Illuminate\Http\Request;

/** The Table View: what is happening on every table right now. */
class TableBookingController extends Controller
{
    public function index(TableBoard $board)
    {
        return view('tables.index', ['sections' => $board->sections()]);
    }

    public function poll(Request $request, TableBoard $board)
    {
        return Etag::json($request, $board->version(), fn () => [
            'html' => view('tables.board', ['sections' => $board->sections()])->render(),
        ]);
    }

    /** Reserve a table, or release it (reserved = 0). */
    public function reserve(Request $request, $table)
    {
        $data = $request->validate([
            'reserved' => 'required|boolean',
            'reserved_for' => 'nullable|string|max:100',
        ]);
        $table = RestaurantTable::active()->findOrFail($table);

        $table->update($data['reserved']
            ? ['reserved_at' => now(), 'reserved_for' => $data['reserved_for'] ?? null]
            : ['reserved_at' => null, 'reserved_for' => null]);

        return response()->json(['status' => true]);
    }
}
