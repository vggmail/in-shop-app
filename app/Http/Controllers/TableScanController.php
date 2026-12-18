<?php

namespace App\Http\Controllers;

use App\Models\RestaurantTable;
use App\Services\Tables\TableSession;

/** A guest scans the QR code on a table: open the menu with that table filled in. */
class TableScanController extends Controller
{
    public function open(string $token, TableSession $session)
    {
        if (app('tenant')->disable_home_page) {
            return response()->view('table-unavailable', ['message' => 'Ordering by phone is switched off at the moment. Our staff will be happy to take your order.']);
        }

        $table = RestaurantTable::findByToken($token);
        if (! $table) {
            $session->forget();

            return response()->view('table-unavailable', ['message' => 'This QR code is no longer in use. Please ask our staff for help.'], 404);
        }

        $session->start($table);

        return redirect()->route('home');
    }

    /** "Not at this table?" */
    public function leave(TableSession $session)
    {
        $session->forget();

        return redirect()->route('home');
    }
}
