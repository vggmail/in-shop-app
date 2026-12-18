<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentGateway;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PayURefund
{
    /** @return array{status: bool, refund_id?: string, message?: string} */
    public function refund(Order $order, Payment $payment): array
    {
        $gateway = PaymentGateway::where('tenant_id', app('tenant')->id)->where('gateway_name', 'PayU')->first();
        $key = $gateway->settings['key'] ?? config('services.payu.key');
        $salt = $gateway->settings['salt'] ?? config('services.payu.salt');
        $host = ($gateway->settings['mode'] ?? 'test') === 'live' ? 'info.payu.in' : 'test.payu.in';

        $command = 'cancel_refund_transaction';
        $token = uniqid('refund_', true);

        try {
            $response = Http::asForm()->timeout(30)->post("https://{$host}/merchant/postservice.php?form=2", [
                'key' => $key,
                'command' => $command,
                'var1' => $payment->transaction_id,
                'var2' => $token, // unique per refund
                'var3' => number_format($payment->amount, 2, '.', ''),
                'hash' => hash('sha512', "{$key}|{$command}|{$payment->transaction_id}|{$salt}"),
            ]);
            $result = $response->json() ?? [];
            Log::info("PayU refund for order {$order->order_number}", ['amount' => $payment->amount, 'response' => $result]);
        } catch (\Throwable $e) {
            Log::error("PayU refund for order {$order->order_number} failed: ".$e->getMessage());
            $result = ['msg' => $e->getMessage()];
        }

        // 1 = accepted; the bank still needs a few days
        if (($result['status'] ?? null) == 1) {
            $id = (string) ($result['request_id'] ?? $token);
            $payment->update(['status' => 'Refunded', 'refund_id' => $id, 'refund_status' => 'Initiated', 'refund_amount' => $payment->amount]);

            return ['status' => true, 'refund_id' => $id];
        }
        $payment->update(['refund_status' => 'Failed', 'refund_id' => $token]);

        return ['status' => false, 'message' => $result['msg'] ?? 'Refund failed.'];
    }
}
