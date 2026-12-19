<?php

namespace App\Console\Commands;

use App\Tenancy\Provisioning\DatabaseProvisioner;
use App\Tenancy\Provisioning\ProvisioningException;
use Illuminate\Console\Command;

/**
 * Checks, without creating anything, that this server can create cafe
 * databases (MySQL privileges, or the cPanel API token).
 */
class CheckProvisioner extends Command
{
    protected $signature = 'tenants:check-provisioner';

    protected $description = 'Check that new cafe databases can be created on this server (creates nothing)';

    public function handle(): int
    {
        $driver = (string) config('tenancy.database_provisioner');
        $this->line("Driver: {$driver}");

        try {
            $this->info(app(DatabaseProvisioner::class)->check());
        } catch (ProvisioningException|\InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
