<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use RuntimeException;

trait CreatesApplication
{
    /**
     * Creates the application.
     */
    public function createApplication(): Application
    {
        $app = require __DIR__.'/../bootstrap/app.php';

        $app->make(Kernel::class)->bootstrap();

        $this->guardAgainstNonTestDatabases($app);

        return $app;
    }

    /**
     * Tests truncate and re-migrate databases. Never let that touch a real
     * database: abort if config is cached or points anywhere unexpected.
     */
    protected function guardAgainstNonTestDatabases(Application $app): void
    {
        // Prefix every database used by the test suite must start with.
        $testPrefix = 'inshop_test_';
        $config = $app['config'];

        $central = (string) $config->get('database.connections.mysql.database');
        $tenantPrefix = (string) $config->get('database.tenant_prefix');

        if ($app->configurationIsCached()
            || ! str_starts_with($central, $testPrefix)
            || $tenantPrefix !== $testPrefix) {
            throw new RuntimeException(
                "Refusing to run tests: database config is not the test config (central='{$central}', "
                ."tenant_prefix='{$tenantPrefix}'). Run `php artisan config:clear` and check phpunit.xml."
            );
        }
    }
}
