<?php

namespace App\Tenancy\Provisioning;

use Illuminate\Support\Facades\DB;

/**
 * Local / VPS: the app's MySQL user creates the database itself.
 */
class MysqlDatabaseProvisioner implements DatabaseProvisioner
{
    public function create(string $database): void
    {
        ProvisioningException::assertValidDatabaseName($database);

        try {
            DB::connection('mysql')->statement(
                "CREATE DATABASE IF NOT EXISTS `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
            );
        } catch (\Throwable $e) {
            throw new ProvisioningException(
                "Could not create database '{$database}': ".$e->getMessage()
                .' (On cPanel set TENANCY_DB_PROVISIONER=cpanel.)',
                previous: $e
            );
        }
    }

    public function check(): string
    {
        try {
            $grants = collect(DB::connection('mysql')->select('SHOW GRANTS'))
                ->map(fn ($row) => (string) array_values((array) $row)[0]);
        } catch (\Throwable $e) {
            throw new ProvisioningException('Cannot connect to MySQL: '.$e->getMessage(), previous: $e);
        }

        $canCreate = $grants->contains(fn ($grant) => preg_match('/GRANT (ALL PRIVILEGES|.*\bCREATE\b).* ON \*\.\*/i', $grant));

        if (! $canCreate) {
            throw new ProvisioningException(
                'The MySQL user has no global CREATE privilege, so it cannot create cafe databases. '
                .'On cPanel set TENANCY_DB_PROVISIONER=cpanel.'
            );
        }

        return 'mysql: the app\'s MySQL user can create databases.';
    }
}
