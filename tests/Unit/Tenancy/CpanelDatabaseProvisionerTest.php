<?php

namespace Tests\Unit\Tenancy;

use App\Tenancy\Provisioning\CpanelDatabaseProvisioner;
use App\Tenancy\Provisioning\MysqlDatabaseProvisioner;
use App\Tenancy\Provisioning\ProvisioningException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CpanelDatabaseProvisionerTest extends TestCase
{
    private function provisioner(array $overrides = []): CpanelDatabaseProvisioner
    {
        return new CpanelDatabaseProvisioner(array_merge([
            'host' => 'server.example.com',
            'port' => 2083,
            'username' => 'ovinfc6a',
            'token' => 'SECRET-TOKEN',
            'db_user' => 'ovinfc6a_app',
            'verify_ssl' => true,
            'timeout' => 5,
        ], $overrides));
    }

    private function ok(mixed $data = null): array
    {
        return ['status' => 1, 'errors' => null, 'data' => $data, 'messages' => null];
    }

    public function test_creates_the_database_and_grants_the_app_user(): void
    {
        Http::fake(['*' => Http::response($this->ok())]);

        $this->provisioner()->create('ovinfc6a_cafe1');

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://server.example.com:2083/execute/Mysql/create_database')
            && $r['name'] === 'ovinfc6a_cafe1'
            && $r->header('Authorization')[0] === 'cpanel ovinfc6a:SECRET-TOKEN');
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/execute/Mysql/set_privileges_on_database')
            && $r['user'] === 'ovinfc6a_app'
            && $r['database'] === 'ovinfc6a_cafe1'
            && $r['privileges'] === 'ALL PRIVILEGES');
    }

    public function test_an_existing_database_is_fine_and_still_granted(): void
    {
        Http::fakeSequence()
            ->push(['status' => 0, 'errors' => ['The database “ovinfc6a_cafe1” already exists.'], 'data' => null])
            ->push($this->ok());

        $this->provisioner()->create('ovinfc6a_cafe1');

        Http::assertSentCount(2);
    }

    public function test_a_cpanel_error_stops_provisioning(): void
    {
        Http::fake(['*' => Http::response(['status' => 0, 'errors' => ['You have reached your database limit.'], 'data' => null])]);

        try {
            $this->provisioner()->create('ovinfc6a_cafe1');
            $this->fail('Expected ProvisioningException');
        } catch (ProvisioningException $e) {
            $this->assertStringContainsString('database limit', $e->getMessage());
        }

        Http::assertSentCount(1); // no grant after a failed create
    }

    public function test_rejected_credentials_never_echo_the_token(): void
    {
        Http::fake(['*' => Http::response('Access denied', 401)]);

        try {
            $this->provisioner()->create('ovinfc6a_cafe1');
            $this->fail('Expected ProvisioningException');
        } catch (ProvisioningException $e) {
            $this->assertStringContainsString('rejected the credentials', $e->getMessage());
            $this->assertStringNotContainsString('SECRET-TOKEN', $e->getMessage());
        }
    }

    public function test_missing_configuration_is_reported_before_any_request(): void
    {
        Http::fake();

        $this->expectException(ProvisioningException::class);
        $this->expectExceptionMessage('CPANEL_API_TOKEN');

        try {
            $this->provisioner(['token' => null])->create('ovinfc6a_cafe1');
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_unsafe_database_names_are_refused(): void
    {
        Http::fake();

        foreach (['cafe`; DROP DATABASE x', 'my-cafe', '', str_repeat('a', 65)] as $name) {
            try {
                $this->provisioner()->create($name);
                $this->fail("Accepted '{$name}'");
            } catch (ProvisioningException $e) {
                $this->assertStringContainsString('Invalid database name', $e->getMessage());
            }

            try {
                (new MysqlDatabaseProvisioner())->create($name);
                $this->fail("MySQL driver accepted '{$name}'");
            } catch (ProvisioningException $e) {
                $this->assertStringContainsString('Invalid database name', $e->getMessage());
            }
        }

        Http::assertNothingSent();
    }

    public function test_check_lists_databases_without_creating_anything(): void
    {
        Http::fake(['*' => Http::response($this->ok([['database' => 'a'], ['database' => 'b']]))]);

        $status = $this->provisioner()->check();

        $this->assertStringContainsString('2 database(s)', $status);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/execute/Mysql/list_databases'));
    }
}
