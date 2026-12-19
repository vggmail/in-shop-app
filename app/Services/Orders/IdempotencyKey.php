<?php

namespace App\Services\Orders;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The key a client sends with an order submit (Idempotency-Key header, or an
 * idempotency_key field) so that retries and double clicks of the same submit
 * return the order already created.
 */
final class IdempotencyKey
{
    public const HEADER = 'Idempotency-Key';

    /** The request's key, or null when the client sent none (older pages). */
    public static function from(Request $request): ?string
    {
        $key = $request->header(self::HEADER) ?? $request->input('idempotency_key');
        if ($key === null || $key === '') {
            return null;
        }

        $key = (string) $key;
        if (! preg_match('/^[A-Za-z0-9_\-:.]{8,100}$/', $key)) {
            throw ValidationException::withMessages(['idempotency_key' => 'Invalid idempotency key.']);
        }

        return $key;
    }

    /**
     * Fingerprint of what is being ordered. The same key with a different cart
     * is refused instead of silently returning the earlier order.
     */
    public static function fingerprint(array $data): string
    {
        $items = collect($data['items'] ?? [])->map(fn ($i) => [
            (int) ($i['item_id'] ?? 0),
            (int) ($i['variant_id'] ?? 0),
            (float) ($i['quantity'] ?? 0),
            // "5" is an extra of the item, "o5" an option of an add-on group
            collect($i['extras'] ?? [])->map(fn ($e) => ! empty($e['option_id']) ? 'o'.(int) $e['option_id'] : (int) ($e['id'] ?? 0))->sort()->values()->all(),
        ])->sortBy(fn ($i) => json_encode($i))->values()->all();

        return hash('sha256', json_encode([
            $items,
            round((float) ($data['grand_total'] ?? 0), 2),
            (string) ($data['order_type'] ?? ''),
            (string) ($data['table_number'] ?? '').(is_string($data['table_token'] ?? null) ? '#'.$data['table_token'] : ''),
            (string) ($data['payment_method'] ?? ''),
        ]));
    }
}
