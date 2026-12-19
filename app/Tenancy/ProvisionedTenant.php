<?php

namespace App\Tenancy;

use App\Models\Tenant;
use App\Models\User;

/** Result of TenantProvisioner::provision(). */
final class ProvisionedTenant
{
    public function __construct(
        public readonly Tenant $tenant,
        public readonly User $owner,   // lives in the cafe's database
        public readonly string $database,
    ) {
    }
}
