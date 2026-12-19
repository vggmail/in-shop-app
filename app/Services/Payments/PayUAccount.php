<?php

namespace App\Services\Payments;

use App\Models\PaymentAttempt;
use App\Models\PaymentGateway;
use App\Models\Tenant;

/**
 * Key and salt of one PayU account, and the two hashes made with them. An account always has
 * both: without a salt anyone could sign a message "this order is paid".
 *
 * A cafe is paid into its own account only. The account in .env (PAYU_KEY) belongs to the
 * platform; it is used for nothing but refunds of orders that were paid into it earlier.
 */
final class PayUAccount
{
    private const REPLY_FIELDS = ['email', 'firstname', 'productinfo', 'amount', 'txnid', 'key'];

    private function __construct(public readonly string $key, private readonly string $salt, public readonly bool $live)
    {
    }

    public static function make(?string $key, ?string $salt, ?string $mode): ?self
    {
        return filled($key) && filled($salt) ? new self($key, $salt, $mode === 'live') : null;
    }

    /** The saved account of the cafe, also while PayU is switched off: someone may be paying just then. */
    public static function of(?Tenant $cafe): ?self
    {
        return $cafe ? self::fromGateway(self::gateway($cafe)) : null;
    }

    /** The account new payments go to, or null when the cafe cannot take online payments. */
    public static function accepting(?Tenant $cafe): ?self
    {
        $gateway = $cafe ? self::gateway($cafe) : null;

        return $gateway?->is_active ? self::fromGateway($gateway) : null;
    }

    /** The account an order was paid into, or null when its salt is not known any more. */
    public static function thatTook(?PaymentAttempt $attempt, ?Tenant $cafe): ?self
    {
        $own = self::of($cafe);
        $key = $attempt?->request_data['key'] ?? null;
        if (! $key || $key === $own?->key) {
            return $own;
        }
        $live = ! str_contains((string) ($attempt->request_data['baseUrl'] ?? ''), 'test.payu.in');

        return $key === config('services.payu.key') ? self::make($key, config('services.payu.salt'), $live ? 'live' : 'test') : null;
    }

    public function paymentUrl(): string
    {
        return $this->live ? 'https://secure.payu.in/_payment' : 'https://test.payu.in/_payment';
    }

    public function serviceUrl(): string
    {
        return 'https://'.($this->live ? 'info.payu.in' : 'test.payu.in').'/merchant/postservice.php?form=2';
    }

    /** key|txnid|amount|productinfo|firstname|email|udf1..udf10 (empty)|salt */
    public function signPayment(array $data): string
    {
        $parts = [$this->key, $data['txnid'], $data['amount'], $data['productinfo'], $data['firstname'], $data['email'], ...array_fill(0, 10, ''), $this->salt];

        return hash('sha512', implode('|', $parts));
    }

    /** key|command|var1|salt */
    public function signCommand(string $command, string $var1): string
    {
        return hash('sha512', "{$this->key}|{$command}|{$var1}|{$this->salt}");
    }

    /** Does this message come from PayU, for this account? salt|status|udf10..udf1|email|firstname|productinfo|amount|txnid|key */
    public function signed(array $data): bool
    {
        $text = fn (string $field) => is_scalar($data[$field] ?? null) ? (string) $data[$field] : '';
        $parts = [$this->salt, $text('status')];
        for ($i = 10; $i >= 1; $i--) {
            $parts[] = $text('udf'.$i);
        }
        foreach (self::REPLY_FIELDS as $field) {
            $parts[] = $text($field);
        }

        return hash_equals($this->key, $text('key')) && hash_equals(hash('sha512', implode('|', $parts)), strtolower($text('hash')));
    }

    private static function gateway(Tenant $cafe): ?PaymentGateway
    {
        return PaymentGateway::where('tenant_id', $cafe->id)->where('gateway_name', 'PayU')->first();
    }

    private static function fromGateway(?PaymentGateway $gateway): ?self
    {
        $settings = $gateway?->settings ?? [];

        return self::make($settings['key'] ?? null, $settings['salt'] ?? null, $settings['mode'] ?? 'test');
    }
}
