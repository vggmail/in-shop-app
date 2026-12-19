<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    /**
     * RefreshDatabase transactions always on the central connection. With the
     * default ([null]) Laravel resolves the *current* default connection at
     * teardown; a request that switched it to "tenant" then left the central
     * transaction open, holding locks that hung later tests.
     */
    protected array $connectionsToTransact = ['mysql'];

    protected function setUp(): void
    {
        parent::setUp();

        // Views use @vite; tests must not depend on a built asset manifest.
        $this->withoutVite();
    }

    /** Path of the hidden staff login of a cafe (App\Tenancy\StaffLogin); '' = no cafe. */
    protected function staffPath(string $name = '', string $path = ''): string
    {
        return app(\App\Tenancy\StaffLogin::class)->path($name).$path;
    }
}
