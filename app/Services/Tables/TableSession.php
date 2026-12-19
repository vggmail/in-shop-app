<?php

namespace App\Services\Tables;

use App\Models\RestaurantTable;

/** Remembers which table's QR code this phone scanned. */
class TableSession
{
    /** Long enough for a meal; after that the menu link no longer says "Table 5". */
    public const HOURS = 4;

    public function start(RestaurantTable $table): void
    {
        session(['table_qr' => ['token' => $table->qr_token, 'at' => now()->timestamp]]);
    }

    public function table(): ?RestaurantTable
    {
        $scan = session('table_qr');
        if (! is_array($scan) || ($scan['at'] ?? 0) < now()->subHours(self::HOURS)->timestamp) {
            return null;
        }
        // Looked up by the secret token in this cafe's own database, never by id
        return RestaurantTable::findByToken($scan['token'] ?? null);
    }

    public function forget(): void
    {
        session()->forget('table_qr');
    }
}
