<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/** The payment account of a cafe. The salt is a password: it is encrypted in the database with APP_KEY. */
class PaymentGateway extends Model
{
    use HasFactory;

    private const ENCRYPTED = 'enc:';

    protected $connection = 'mysql';

    protected $fillable = [
        'tenant_id',
        'gateway_name',
        'settings',
        'is_active',
    ];

    protected $hidden = ['settings'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }

    /** ['key' => ..., 'salt' => ..., 'mode' => 'test'|'live'], with the salt readable */
    protected function settings(): Attribute
    {
        return Attribute::make(
            get: function ($value) {
                $settings = json_decode($value ?? '[]', true) ?: [];
                if (self::isEncrypted($settings['salt'] ?? null)) {
                    try {
                        $settings['salt'] = Crypt::decryptString(substr($settings['salt'], strlen(self::ENCRYPTED)));
                    } catch (DecryptException $e) {
                        report($e); // APP_KEY was changed: the salt has to be entered again
                        $settings['salt'] = null;
                    }
                }

                return $settings;
            },
            set: function ($value) {
                $settings = (array) $value;
                if (filled($settings['salt'] ?? null)) {
                    $settings['salt'] = self::ENCRYPTED.Crypt::encryptString($settings['salt']);
                }

                return json_encode($settings);
            },
        )->withoutObjectCaching();
    }

    public static function isEncrypted(?string $salt): bool
    {
        return $salt !== null && str_starts_with($salt, self::ENCRYPTED);
    }
}
