<?php

namespace App\Services\Orders;

/**
 * The total on the customer's or cashier's screen is not what the order costs:
 * the menu changed meanwhile, or the request was tampered with. Nothing is
 * ordered; the screen gets the right prices and asks again.
 */
class PriceChanged extends \RuntimeException
{
    public function __construct(public readonly OrderQuote $quote)
    {
        parent::__construct('Some prices have changed. The new total is ₹'.number_format($quote->total(), 2).'. Please check your order and place it again.');
    }

    public function response(): \Illuminate\Http\JsonResponse
    {
        return response()->json([
            'status' => false, 'code' => 'price_changed', 'message' => $this->getMessage(), 'data' => $this->quote->toArray(),
        ], 422);
    }
}
