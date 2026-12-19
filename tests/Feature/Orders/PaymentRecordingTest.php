<?php

namespace Tests\Feature\Orders;

use App\Mail\OrderInvoiceMail;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\PaymentGateway;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Payments\OrderPaymentRecorder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/**
 * Step 1.6: a payment is recorded once. Gateway redirect + webhook, a refreshed
 * success page or a double "Mark Paid" never send a second invoice or reset
 * the order.
 */
class PaymentRecordingTest extends TestCase
{
    use InteractsWithTenancy;

    private Tenant $cafe;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Mail::fake();
        $this->cafe = $this->createTenant('cafea');
        $this->actingAsTenant($this->cafe);
        \App\Authorization\RolePermissionSync::run();
        PaymentGateway::create(['tenant_id' => $this->cafe->id, 'gateway_name' => 'PayU', 'is_active' => 1, 'settings' => ['key' => 'testkey', 'salt' => 'testsalt']]);
    }

    private function order(array $attrs = []): Order
    {
        $customer = Customer::create(['name' => 'Asha', 'phone' => '9876543210', 'email' => 'asha@example.com']);

        return Order::create(array_merge([
            'order_number' => 'ORD-20261217-0001', 'token_number' => 100, 'customer_id' => $customer->id,
            'order_type' => 'Takeaway', 'source' => 'Online', 'total_amount' => 250, 'discount_amount' => 0,
            'grand_total' => 250, 'payment_method' => 'PayU', 'payment_status' => 'Pending', 'status' => 'Pending Payment',
        ], $attrs));
    }

    /** What PayU posts back to the success URL, signed with the salt. */
    private function payuReturn(Order $order, string $amount): array
    {
        $data = [
            'status' => 'success', 'firstname' => 'Asha', 'amount' => $amount, 'txnid' => $order->order_number.'T1234',
            'productinfo' => 'Order', 'email' => 'asha@example.com', 'key' => 'testkey', 'mihpayid' => 'MIH123',
        ];
        PaymentAttempt::firstOrCreate(['txnid' => $data['txnid']], ['order_id' => $order->id, 'status' => 'Initiated', 'amount' => $order->grand_total]);
        $udfs = str_repeat('|', 10); // udf10..udf1, all empty
        $data['hash'] = strtolower(hash('sha512',
            'testsalt|success'.$udfs.'|asha@example.com|Asha|Order|'.$amount.'|'.$data['txnid'].'|testkey'));

        return $data;
    }

    public function test_marking_paid_twice_records_one_payment_and_one_invoice(): void
    {
        $order = $this->order();
        $recorder = app(OrderPaymentRecorder::class);

        $this->assertTrue($recorder->markPaid($order, ['method' => 'PayU', 'amount' => 250]));
        $this->assertFalse($recorder->markPaid($order, ['method' => 'PayU', 'amount' => 250]));

        $this->assertSame('Paid', $order->fresh()->payment_status);
        $this->assertSame('Pending', $order->fresh()->status, 'goes to the staff as a new order once paid');
        $this->assertSame(1, Payment::where('order_id', $order->id)->count());
        Mail::assertSent(OrderInvoiceMail::class, 1);
    }

    public function test_a_late_payment_does_not_pull_an_order_back_to_preparing(): void
    {
        $order = $this->order(['status' => 'Ready', 'payment_status' => 'Pending']);

        app(OrderPaymentRecorder::class)->markPaid($order, ['method' => 'Cash', 'amount' => 250]);

        $this->assertSame('Ready', $order->fresh()->status);
    }

    public function test_payu_success_page_refreshed_does_not_repeat_anything(): void
    {
        $order = $this->order();
        $data = $this->payuReturn($order, '250.00');

        $this->post($this->tenantUrl($this->cafe, '/payu/success'), $data)->assertRedirect();
        $order->fresh()->update(['status' => 'Ready']); // kitchen moved on
        $this->post($this->tenantUrl($this->cafe, '/payu/success'), $data)->assertRedirect();

        $fresh = $order->fresh();
        $this->assertSame('Paid', $fresh->payment_status);
        $this->assertSame('Ready', $fresh->status, 'second return did not reset the order');
        $this->assertSame(1, Payment::where('order_id', $order->id)->count());
        Mail::assertSent(OrderInvoiceMail::class, 1);
    }

    public function test_payu_amount_must_match_the_order(): void
    {
        $order = $this->order(); // costs 250
        $this->post($this->tenantUrl($this->cafe, '/payu/success'), $this->payuReturn($order, '1.00'))->assertRedirect();

        $this->assertSame('Pending', $order->fresh()->payment_status);
        Mail::assertNothingSent();
    }

    public function test_admin_mark_paid_twice_sends_one_invoice(): void
    {
        $admin = User::factory()->create(['role_id' => Role::where('name', 'Admin')->value('id')]);
        $order = $this->order(['source' => 'POS', 'payment_method' => 'Cash', 'status' => 'Preparing']);
        $url = $this->tenantUrl($this->cafe, '/cp/orders/'.$order->id.'/status');

        $this->actingAs($admin)->post($url, ['payment_status' => 'Paid'])->assertRedirect();
        $this->actingAs($admin)->post($url, ['payment_status' => 'Paid'])->assertRedirect();

        $this->assertSame('Paid', $order->fresh()->payment_status);
        Mail::assertSent(OrderInvoiceMail::class, 1);
    }

    public function test_amount_check(): void
    {
        $order = $this->order();
        $this->assertTrue(OrderPaymentRecorder::amountMatches($order, '250.00'));
        $this->assertTrue(OrderPaymentRecorder::amountMatches($order, 250.004));
        $this->assertFalse(OrderPaymentRecorder::amountMatches($order, '249.00'));
        $this->assertFalse(OrderPaymentRecorder::amountMatches($order, 'abc'));
    }
}
