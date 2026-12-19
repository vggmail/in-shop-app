<?php

namespace Tests\Feature\Security;

use App\Models\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Route;
use PDOException;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class RateLimitAndOutageTest extends TestCase
{
    use InteractsWithTenancy;

    private ?string $sessionCookie = null;

    /** Send back the session cookie of the previous response, as a browser does. */
    private function asOneCustomer(): static
    {
        return $this->sessionCookie
            ? $this->withUnencryptedCookie(config('session.cookie'), $this->sessionCookie)
            : $this;
    }

    private function placeOrder(string $url): int
    {
        $response = $this->asOneCustomer()->withCredentials()->postJson($url, []); // JSON test requests only send cookies withCredentials()
        $this->sessionCookie = $response->getCookie(config('session.cookie'), false)?->getValue() ?? $this->sessionCookie;

        return $response->status();
    }

    private function useDomains(): void
    {
        config([
            'tenancy.base_domain' => 'localhost',
            'tenancy.central_host' => 'posapp.localhost',
            'tenancy.admin_host' => 'admin.localhost',
        ]);
        $this->withSession(['signup_link_until' => now()->addDay()->timestamp]);
    }

    public function test_signup_otp_mail_is_limited_per_email(): void
    {
        $this->useDomains();

        $statuses = [];
        for ($i = 0; $i < 4; $i++) {
            $statuses[] = $this->postJson('http://posapp.localhost/auth/signup/send-otp', ['email' => 'spam@x.test'])->status();
        }

        $this->assertNotContains(429, array_slice($statuses, 0, 3));
        $this->assertSame(429, $statuses[3], 'the 4th OTP mail within a minute is refused');
    }

    public function test_signup_otp_guessing_is_limited(): void
    {
        $this->useDomains();

        for ($i = 0; $i < 5; $i++) {
            $status = $this->postJson('http://posapp.localhost/auth/signup/verify-otp', ['email' => 'a@x.test', 'otp' => '00000'.$i])->status();
            $this->assertNotSame(429, $status);
        }

        $this->postJson('http://posapp.localhost/auth/signup/verify-otp', ['email' => 'a@x.test', 'otp' => '999999'])
            ->assertStatus(429);
    }

    public function test_signup_register_is_limited_per_ip(): void
    {
        $this->useDomains();

        // Not verified: rejected before any database work, but still counted
        $this->postJson('http://posapp.localhost/auth/signup/register', [])->assertStatus(422);
        $this->postJson('http://posapp.localhost/auth/signup/register', [])->assertStatus(422);
        $this->postJson('http://posapp.localhost/auth/signup/register', [])->assertStatus(429);
    }

    public function test_storefront_order_placing_is_limited_per_session(): void
    {
        $cafe = $this->createTenant('cafea');

        $statuses = [];
        for ($i = 0; $i < 7; $i++) {
            $statuses[] = $this->placeOrder($this->tenantUrl($cafe, '/place-order'));
        }

        $this->assertNotContains(429, array_slice($statuses, 0, 6));
        $this->assertSame(429, $statuses[6]);
    }

    public function test_limits_are_per_cafe(): void
    {
        $cafeA = $this->createTenant('cafea');
        $cafeB = $this->createTenant('cafeb');

        for ($i = 0; $i < 6; $i++) {
            $this->placeOrder($this->tenantUrl($cafeA, '/place-order'));
        }
        $this->assertSame(429, $this->placeOrder($this->tenantUrl($cafeA, '/place-order')));

        // Same customer session and IP, other cafe: not blocked by cafe A's counter
        $this->assertNotSame(429, $this->placeOrder($this->tenantUrl($cafeB, '/place-order')));
    }

    private function routeThatLosesTheDatabase(string $message): void
    {
        Route::middleware('web')->get('/__db-outage', function () use ($message) {
            throw new QueryException('tenant', 'select 1', [], new PDOException($message));
        });
    }

    public function test_database_outage_shows_a_503_page_without_sql_details(): void
    {
        $this->routeThatLosesTheDatabase('SQLSTATE[HY000] [2002] Connection refused');

        $this->get('/__db-outage')
            ->assertStatus(503)
            ->assertHeader('Retry-After', '30')
            ->assertSee('temporarily unavailable')
            ->assertDontSee('select 1')
            ->assertDontSee('SQLSTATE');
    }

    public function test_database_outage_answers_json_for_api_calls(): void
    {
        $this->routeThatLosesTheDatabase('SQLSTATE[HY000] [1040] Too many connections');

        $this->getJson('/__db-outage')
            ->assertStatus(503)
            ->assertJson(['status' => false]);
    }

    public function test_other_query_errors_are_not_hidden_as_outages(): void
    {
        $this->routeThatLosesTheDatabase("SQLSTATE[42S02]: Base table or view not found: 1146 Table 'x' doesn't exist");

        $this->get('/__db-outage')->assertStatus(500);
    }
}
