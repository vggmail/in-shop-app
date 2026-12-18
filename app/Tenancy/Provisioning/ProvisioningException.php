<?php

namespace App\Tenancy\Provisioning;

use RuntimeException;

/** Creating a cafe (its database, schema or owner account) failed. */
class ProvisioningException extends RuntimeException
{
    public static function invalidDatabaseName(string $database): self
    {
        return new self("Invalid database name '{$database}': only letters, numbers and underscores are allowed (max 64).");
    }

    public static function assertValidDatabaseName(string $database): void
    {
        if (! preg_match('/^[A-Za-z0-9_]{1,64}$/', $database)) {
            throw self::invalidDatabaseName($database);
        }
    }
}
