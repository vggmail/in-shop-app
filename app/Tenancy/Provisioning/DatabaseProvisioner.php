<?php

namespace App\Tenancy\Provisioning;

/**
 * Creates the physical database of a new cafe.
 *
 * Driver chosen by TENANCY_DB_PROVISIONER:
 *   mysql  - CREATE DATABASE with the app's own MySQL user (local, VPS)
 *   cpanel - cPanel UAPI (shared hosting, where the app's MySQL user cannot create databases)
 */
interface DatabaseProvisioner
{
    /**
     * Create the database if it does not exist yet and make sure the app's
     * MySQL user can use it. Safe to call again for the same name.
     *
     * @throws ProvisioningException
     */
    public function create(string $database): void;

    /**
     * Check the driver can work (credentials, permissions) without creating
     * anything. Returns a short human readable status.
     *
     * @throws ProvisioningException
     */
    public function check(): string;
}
