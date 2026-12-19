<?php

namespace Tests\Feature\Orders;

use App\Authorization\RolePermissionSync;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\PaymentGateway;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Tenant;
use App\Models\User;
use App\Repositories\ItemRepository;
use App\Services\Payments\OrderPaymentRecorder;
use App\Services\Payments\PayURefund;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/** Nobody but PayU can mark an order as paid, each cafe is paid into its own account, and the salt is never shown or written down. */
class PayUSecurityTest extends TestCase
{
    use InteractsWithTenancy;

    private const SALT = 'CAFE-SALT-1234567890';
    private const PLATFORM_SALT = 'PLATFORM-SALT-0987654321';

    private Tenant $cafe;
    private string $log = '';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Http::fake(['*' => Http::response(['status' => 1, 'msg' => 'Queued', 'request_id' => 'R1'])]);
        config(['services.payu.key' => 'PLATKEY', 'services.payu.salt' => self::PLATFORM_SALT]);
        Event::listen(MessageLogged::class, function ($e) {
            $this->log .= $e->message.' '.json_encode($e->context)."\n";
        });

        $this->cafe = $this->createTenant('cafea', ['cash_enabled' => true, 'online_enabled' => true, 'takeaway_enabled' => true]);
        $this->actingAsTenant($this->cafe);
        RolePermissionSync::run();
    }

    private function account(array $settings = [], bool $active = true): PaymentGateway
    {
        return PaymentGateway::create(['tenant_id' => $this->cafe->id, 'gateway_name' => 'PayU', 'is_active' => $active, 'settings' => $settings + ['key' => 'CAFEKEY', 'salt' => self::SALT, 'mode' => 'live']]);
    }

    private function order(string $number = 'ORD-20261219-0001'): Order
    {
        $customer = Customer::firstOrCreate(['phone' => '9876543210'], ['name' => 'Asha', 'email' => 'asha@example.com']);
        $order = Order::create(['order_number' => $number, 'token_number' => 100, 'customer_id' => $customer->id, 'order_type' => 'Takeaway', 'source' => 'Online', 'total_amount' => 250,
            'discount_amount' => 0, 'grand_total' => 250, 'payment_method' => 'PayU', 'payment_status' => 'Pending', 'status' => 'Pending Payment']);
        PaymentAttempt::create(['order_id' => $order->id, 'txnid' => $number.'T1234', 'status' => 'Initiated', 'amount' => 250, 'request_data' => ['key' => 'CAFEKEY', 'baseUrl' => 'https://secure.payu.in/_payment']]);

        return $order;
    }

    /** A message for this order, signed with the given salt. */
    private function message(Order $order, string $salt = self::SALT, array $values = []): array
    {
        $data = $values + ['status' => 'success', 'firstname' => 'Asha', 'amount' => '250.00', 'txnid' => $order->order_number.'T1234', 'productinfo' => 'ORD', 'email' => 'a@b.c', 'key' => 'CAFEKEY', 'mihpayid' => 'MIH1'];
        $data['hash'] = hash('sha512', implode('|', [$salt, $data['status'], ...array_fill(0, 10, ''), $data['email'], $data['firstname'], $data['productinfo'], $data['amount'], $data['txnid'], $data['key']]));

        return $data;
    }

    private function send(string $path, array $data = [], string $method = 'POST'): TestResponse
    {
        $response = $this->call($method, $this->tenantUrl($this->cafe, $path), $data);
        $this->actingAsTenant($this->cafe);

        return $response;
    }

    /** Sends it to all three addresses and expects that nothing happens. */
    private function assertForgeryFails(Order $order, array $data, string $why): void
    {
        foreach (['/payu/success', '/payu/failure', '/api/payu/webhook'] as $path) {
            $this->send($path, $data);
            $this->assertSame(['Pending', 'Pending Payment'], [$order->fresh()->payment_status, $order->fresh()->status], "{$why}, {$path}");
        }
        $this->assertSame(0, Payment::where('status', 'Paid')->count(), $why);
    }

    private function as(string $role): void
    {
        $this->actingAs(User::firstOrCreate(['email' => strtolower($role).'@cafea.test'], ['name' => $role, 'password' => 'secret-pass', 'role_id' => Role::where('name', $role)->value('id')]));
    }

    public function test_a_real_payment_is_recorded_on_every_way_in(): void
    {
        $this->account();
        foreach (['/payu/success' => 'ORD-1', '/api/payu/webhook' => 'ORD-2', '/payu/failure' => 'ORD-3'] as $path => $number) {
            $order = $this->order($number);
            $this->send($path, $this->message($order));
            $this->assertSame('Paid', $order->fresh()->payment_status, $path);
        }
        // A failure that comes late does not touch the paid order
        $order = Order::where('order_number', 'ORD-1')->sole();
        $this->send('/payu/failure', $this->message($order, values: ['status' => 'failure']));
        $this->assertSame(['Paid', 'Success'], [$order->fresh()->payment_status, PaymentAttempt::where('order_id', $order->id)->value('status')]);
    }

    public function test_forged_messages_are_refused(): void
    {
        $this->account();
        $order = $this->order();
        $good = $this->message($order);

        $this->assertForgeryFails($order, array_diff_key($good, ['hash' => 1]), 'no signature');
        $this->assertForgeryFails($order, ['hash' => ['x']] + $good, 'a list as signature');
        $this->assertForgeryFails($order, $this->message($order, 'guess'), 'wrong salt');
        $this->assertForgeryFails($order, $this->message($order, self::PLATFORM_SALT), "the platform's salt");
        $this->assertForgeryFails($order, $this->message($order, self::PLATFORM_SALT, ['key' => 'PLATKEY']), "the platform's account");
        $this->assertForgeryFails($order, $this->message($order, values: ['key' => 'OTHERKEY']), 'another account');
        $this->assertForgeryFails($order, ['amount' => '1.00'] + $good, 'amount changed after signing');

        // Really signed, but for a payment nobody started in this cafe (the same account in two cafes)
        PaymentAttempt::query()->update(['txnid' => 'SOMETHING-ELSE']);
        $this->assertForgeryFails($order, $good, 'payment of another cafe');
    }

    public function test_a_signed_but_smaller_amount_does_not_pay_the_order(): void
    {
        $this->account();
        $order = $this->order();
        $this->send('/payu/success', $this->message($order, values: ['amount' => '1.00']))->assertRedirect();
        $this->assertSame('Pending', $order->fresh()->payment_status);
        $this->assertSame('Amount Mismatch', PaymentAttempt::sole()->status);
    }

    /** Without a salt the signature could be worked out by anyone. */
    public function test_a_cafe_without_its_own_account_accepts_no_message_and_no_payment(): void
    {
        $order = $this->order();
        $forgeries = [$this->message($order, ''), $this->message($order, '', ['key' => '']), $this->message($order, self::PLATFORM_SALT, ['key' => 'PLATKEY'])];
        foreach ([null, ['key' => null, 'salt' => null], ['key' => 'CAFEKEY', 'salt' => ''], ['key' => '', 'salt' => '']] as $settings) {
            PaymentGateway::query()->delete();
            $settings === null || $this->account($settings);
            foreach ($forgeries as $data) {
                $this->assertForgeryFails($order, $data, 'account '.json_encode($settings));
            }
        }

        $this->as('Admin'); // may open every order
        $this->send("/payu/pay/{$order->order_number}", [], 'GET')->assertOk()->assertSee('not available right now')->assertDontSee('PLATKEY')->assertDontSee('payuForm');
        $this->send('/', [], 'GET')->assertOk()->assertDontSee('value="PayU"', false);

        $food = Category::create(['name' => 'Food', 'is_active' => 1])->id;
        $tea = app(ItemRepository::class)->create(['name' => 'Tea', 'price' => 20, 'category_id' => $food, 'stock_quantity' => 20, 'is_available' => 1]);
        $this->postJson($this->tenantUrl($this->cafe, '/place-order'), ['order_type' => 'Takeaway', 'payment_method' => 'PayU', 'customer_phone' => '9876543210', 'grand_total' => 20, 'items' => [['item_id' => $tea->id, 'quantity' => 1]]])
            ->assertStatus(422)->assertJsonValidationErrors('payment_method');
    }

    public function test_someone_paying_while_payu_is_switched_off_is_still_recorded(): void
    {
        $this->account(active: false);
        $order = $this->order();
        $this->send('/payu/success', $this->message($order));
        $this->assertSame('Paid', $order->fresh()->payment_status);
    }

    public function test_the_salt_is_never_shown_logged_or_stored_readable(): void
    {
        $this->account();
        $this->assertStringNotContainsString(self::SALT, DB::connection('mysql')->table('payment_gateways')->value('settings'));
        $this->assertSame(self::SALT, PaymentGateway::sole()->settings['salt']);
        $this->assertStringNotContainsString('CAFEKEY', PaymentGateway::sole()->toJson());

        $order = $this->order();
        PaymentAttempt::query()->delete();
        $this->as('Admin');
        $form = $this->send("/payu/pay/{$order->order_number}", ['payment_method' => 'UPI'], 'GET')->assertOk()->assertSee('CAFEKEY')->assertSee('https://secure.payu.in/_payment')->getContent();
        $attempt = PaymentAttempt::sole();
        $expected = hash('sha512', implode('|', ['CAFEKEY', $attempt->txnid, '250.00', $attempt->request_data['productinfo'], 'Asha', 'asha@example.com', ...array_fill(0, 10, ''), self::SALT]));
        $this->assertStringContainsString($expected, $form, 'signed the way PayU expects');

        $forged = ['hash' => str_repeat('a', 128)] + $this->message($order, values: ['txnid' => $attempt->txnid]);
        $wanted = $this->message($order, values: ['txnid' => $attempt->txnid])['hash'];
        $refused = $this->send('/payu/success', $forged)->assertOk()->getContent();
        $this->assertSame('Refused', $attempt->fresh()->status);
        $this->send('/payu/success', $this->message($order, values: ['txnid' => $attempt->txnid]));

        $this->as('Cashier');
        $page = $this->send('/cp/payments/'.Payment::where('order_id', $order->id)->value('id'), [], 'GET')->assertOk()->getContent();
        $stored = json_encode(DB::table('payment_attempts')->get());
        foreach (['payment form' => $form, 'failure page' => $refused, 'payment page' => $page, 'database' => $stored, 'log' => $this->log] as $where => $text) {
            $this->assertStringNotContainsString(self::SALT, $text, $where);
            $this->assertStringNotContainsString(substr(self::SALT, 0, 6), $text, $where);
            $this->assertStringNotContainsString($wanted, $text, "the hash that would forge a payment: {$where}");
        }
    }

    public function test_the_settings_page_keeps_the_salt_to_itself(): void
    {
        $this->as('Admin');
        $path = '/cp/settings/payments';
        $this->send($path, [], 'GET')->assertOk()->assertDontSee('PLATKEY')->assertDontSee(self::PLATFORM_SALT);
        $this->assertSame(0, PaymentGateway::count(), 'opening the page saves nothing');

        $this->send($path, ['payu_active' => 1])->assertSessionHasErrors('payu_key');
        $this->send($path, ['payu_key' => 'CAFEKEY', 'payu_active' => 1])->assertSessionHasErrors('payu_salt');
        $this->assertSame(0, PaymentGateway::count());

        $this->send($path, ['payu_key' => 'CAFEKEY', 'payu_salt' => self::SALT, 'payu_mode' => 'test', 'payu_active' => 1])->assertSessionHasNoErrors();
        $this->send($path, [], 'GET')->assertOk()->assertSee('CAFEKEY')->assertSee('Saved. Leave empty to keep it')->assertDontSee(self::SALT)->assertSee('Test Mode.</strong>', false);

        // Empty keeps it, another key needs its own salt, an empty key removes both
        $this->send($path, ['payu_key' => 'CAFEKEY', 'payu_mode' => 'live', 'payu_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame([self::SALT, 'live'], [PaymentGateway::sole()->settings['salt'], PaymentGateway::sole()->settings['mode']]);
        $this->send($path, ['payu_key' => 'NEWKEY', 'payu_mode' => 'live', 'payu_active' => 1])->assertSessionHasErrors('payu_salt');
        $this->assertSame('CAFEKEY', PaymentGateway::sole()->settings['key']);
        $this->send($path, ['payu_key' => '', 'payu_mode' => 'live'])->assertSessionHasNoErrors();
        $this->assertSame([null, null, false], [PaymentGateway::sole()->settings['key'], PaymentGateway::sole()->settings['salt'], PaymentGateway::sole()->is_active]);

        $this->as('Cashier');
        $this->send($path, [], 'GET')->assertForbidden();
    }

    public function test_a_refund_comes_from_the_account_that_was_paid(): void
    {
        $this->account();
        $refund = function (string $number, ?array $request): array {
            $order = $this->order($number);
            app(OrderPaymentRecorder::class)->markPaid($order, ['method' => 'PayU', 'amount' => 250, 'transaction_id' => 'MIH-'.$number], notify: false);
            PaymentAttempt::where('order_id', $order->id)->update(['request_data' => json_encode($request)]);

            return app(PayURefund::class)->refund($order, $order->payments()->sole());
        };
        $sent = fn (string $host, string $key, string $salt, string $id) => Http::assertSent(fn ($r) => str_contains($r->url(), $host) && $r['key'] === $key && $r['hash'] === hash('sha512', "{$key}|cancel_refund_transaction|{$id}|{$salt}"));

        $this->assertTrue($refund('A', ['key' => 'CAFEKEY', 'baseUrl' => 'https://secure.payu.in/_payment'])['status']);
        $sent('info.payu.in', 'CAFEKEY', self::SALT, 'MIH-A');
        $this->assertTrue($refund('B', ['key' => 'PLATKEY', 'baseUrl' => 'https://test.payu.in/_payment'])['status'], 'paid into the platform account before');
        $sent('test.payu.in', 'PLATKEY', self::PLATFORM_SALT, 'MIH-B');
        $this->assertFalse($refund('C', ['key' => 'GONE', 'baseUrl' => 'https://secure.payu.in/_payment'])['status']);
        Http::assertSentCount(2);
        $this->assertStringNotContainsString(self::SALT, $this->log);
    }

    public function test_the_migration_cleans_up_what_was_saved_before(): void
    {
        $second = $this->createTenant('cafeb');
        $this->actingAsTenant($this->cafe);
        $raw = fn (int $tenant, bool $active, array $settings) => DB::connection('mysql')->table('payment_gateways')->insert(['tenant_id' => $tenant, 'gateway_name' => 'PayU', 'is_active' => $active, 'settings' => json_encode($settings)]);
        $raw($this->cafe->id, true, ['key' => 'CAFEKEY', 'salt' => self::SALT, 'mode' => 'live']);
        $raw($second->id, false, ['key' => 'PLATKEY', 'salt' => self::PLATFORM_SALT, 'mode' => 'test']); // copied by the old page
        $order = $this->order();
        DB::table('payment_attempts')->update(['hash_string' => 'a|b|'.self::SALT, 'calculated_hash' => 'x', 'error_message' => 'Calculated hash: abc | Received: None']);
        $this->assertSame(self::SALT, PaymentGateway::where('tenant_id', $this->cafe->id)->sole()->settings['salt'], 'still readable before the migration');

        $migration = require database_path('migrations/2026_12_22_100000_protect_payu_salts.php');
        $migration->up();
        $migration->up();

        $saved = DB::connection('mysql')->table('payment_gateways')->pluck('settings')->implode(' ');
        $this->assertStringNotContainsString(self::SALT, $saved);
        $this->assertStringNotContainsString(self::PLATFORM_SALT, $saved);
        $this->assertSame(['key' => 'CAFEKEY', 'salt' => self::SALT, 'mode' => 'live'], PaymentGateway::where('tenant_id', $this->cafe->id)->sole()->settings);
        $this->assertSame(['mode' => 'test'], PaymentGateway::where('tenant_id', $second->id)->sole()->settings);
        $row = DB::table('payment_attempts')->sole();
        $this->assertSame([null, null, 'The message was not signed by PayU.', $order->id], [$row->hash_string, $row->calculated_hash, $row->error_message, (int) $row->order_id]);
    }
}
