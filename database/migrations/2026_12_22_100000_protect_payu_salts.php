<?php

use App\Models\PaymentGateway;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PayU salts: encrypted in payment_gateways (central database), and taken out of
 * payment_attempts (every cafe), where each payment had written them down.
 * Safe to run again. Needs the APP_KEY that the site runs with.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->encryptSavedSalts();

        if (Schema::hasTable('payment_attempts')) {
            $stamp = DB::raw('updated_at'); // only a clean-up: the rows keep their time
            DB::table('payment_attempts')->where(fn ($q) => $q->whereNotNull('hash_string')->orWhereNotNull('calculated_hash'))
                ->update(['hash_string' => null, 'calculated_hash' => null, 'updated_at' => $stamp]);
            DB::table('payment_attempts')->where('error_message', 'like', 'Calculated hash:%')
                ->update(['error_message' => 'The message was not signed by PayU.', 'updated_at' => $stamp]);
        }
    }

    /** The table is in the central database; running this once per cafe finds nothing left to do. */
    private function encryptSavedSalts(): void
    {
        if (! Schema::connection('mysql')->hasTable('payment_gateways')) {
            return;
        }
        $platform = [config('services.payu.key'), config('services.payu.salt')];

        foreach (DB::connection('mysql')->table('payment_gateways')->where('gateway_name', 'PayU')->get() as $row) {
            $settings = json_decode($row->settings ?? '[]', true) ?: [];
            $salt = $settings['salt'] ?? null;
            if (! $salt || PaymentGateway::isEncrypted($salt)) {
                continue;
            }
            // The settings page used to copy the platform's account into every cafe. Where it was never
            // switched on, nobody chose it: it goes. An active one stays until the cafe enters its own.
            $copied = ! $row->is_active && [$settings['key'] ?? null, $salt] === $platform;
            $gateway = (new PaymentGateway)->forceFill(['settings' => $copied ? ['mode' => 'test'] : $settings]);
            DB::connection('mysql')->table('payment_gateways')->where('id', $row->id)->update(['settings' => $gateway->getAttributes()['settings']]);
        }
    }

    public function down(): void
    {
        // Nothing to undo: PaymentGateway reads both plain and encrypted salts.
    }
};
