<?php

namespace App\Tenancy\Provisioning;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Shared cPanel hosting: databases are created through the cPanel UAPI
 * (Mysql::create_database), then the app's MySQL user gets ALL PRIVILEGES on it
 * (Mysql::set_privileges_on_database).
 *
 * Needs an API token: cPanel > Security > Manage API Tokens. The token is only
 * read from the server's .env and is never logged or shown.
 */
class CpanelDatabaseProvisioner implements DatabaseProvisioner
{
    /**
     * @param  array{host?: string|null, port?: int|string|null, username?: string|null, token?: string|null, db_user?: string|null, verify_ssl?: bool, timeout?: int}  $config
     */
    public function __construct(private readonly array $config)
    {
    }

    public function create(string $database): void
    {
        ProvisioningException::assertValidDatabaseName($database);
        $this->assertConfigured();

        $result = $this->call('Mysql/create_database', ['name' => $database]);

        if (! $result['ok'] && ! $this->alreadyExists($result['errors'])) {
            throw new ProvisioningException("cPanel could not create database '{$database}': ".implode(' ', $result['errors']));
        }

        $grant = $this->call('Mysql/set_privileges_on_database', [
            'user' => $this->config['db_user'],
            'database' => $database,
            'privileges' => 'ALL PRIVILEGES',
        ]);

        if (! $grant['ok']) {
            throw new ProvisioningException(
                "cPanel created '{$database}' but could not give MySQL user '{$this->config['db_user']}' access: "
                .implode(' ', $grant['errors'])
            );
        }
    }

    public function check(): string
    {
        $this->assertConfigured();

        $result = $this->call('Mysql/list_databases');

        if (! $result['ok']) {
            throw new ProvisioningException('cPanel API refused the request: '.implode(' ', $result['errors']));
        }

        return sprintf(
            'cpanel: API token works for %s@%s, %d database(s) visible; new databases will be granted to MySQL user %s.',
            $this->config['username'],
            $this->config['host'],
            count((array) $result['data']),
            $this->config['db_user']
        );
    }

    /**
     * @return array{ok: bool, errors: list<string>, data: mixed}
     */
    private function call(string $function, array $params = []): array
    {
        $url = sprintf('https://%s:%d/execute/%s', $this->config['host'], (int) ($this->config['port'] ?: 2083), $function);

        try {
            $response = $this->client()->get($url, $params);
        } catch (\Throwable $e) {
            throw new ProvisioningException("Cannot reach the cPanel API at {$this->config['host']}: ".$e->getMessage(), previous: $e);
        }

        if ($response->status() === 401 || $response->status() === 403) {
            throw new ProvisioningException('cPanel API rejected the credentials (HTTP '.$response->status().'). Check CPANEL_USERNAME and CPANEL_API_TOKEN.');
        }

        if (! $response->successful() || ! is_array($response->json())) {
            throw new ProvisioningException("Unexpected answer from the cPanel API ({$function}, HTTP {$response->status()}).");
        }

        $json = $response->json();

        return [
            'ok' => (int) ($json['status'] ?? 0) === 1,
            'errors' => array_values(array_map('strval', (array) ($json['errors'] ?? []))),
            'data' => $json['data'] ?? null,
        ];
    }

    private function client(): PendingRequest
    {
        return Http::withHeaders([
            'Authorization' => 'cpanel '.$this->config['username'].':'.$this->config['token'],
        ])
            ->acceptJson()
            ->timeout((int) ($this->config['timeout'] ?? 30))
            ->withOptions(['verify' => (bool) ($this->config['verify_ssl'] ?? true)]);
    }

    /** @param list<string> $errors */
    private function alreadyExists(array $errors): bool
    {
        return collect($errors)->contains(fn ($error) => str_contains(strtolower($error), 'already exists'));
    }

    private function assertConfigured(): void
    {
        $missing = [];
        foreach (['host' => 'CPANEL_HOST', 'username' => 'CPANEL_USERNAME', 'token' => 'CPANEL_API_TOKEN', 'db_user' => 'CPANEL_DB_USER (or DB_USERNAME)'] as $key => $env) {
            if (empty($this->config[$key])) {
                $missing[] = $env;
            }
        }

        if ($missing) {
            throw new ProvisioningException('cPanel provisioning is not configured. Missing in .env: '.implode(', ', $missing).'.');
        }
    }
}
