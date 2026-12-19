<?php

namespace Tests\Concerns;

/**
 * Process-wide state for InteractsWithTenancy (trait statics would be
 * per-test-class, which would re-migrate for every class).
 */
final class TenancyTestState
{
    public static bool $migrated = false;

    /** @var array<string, string[]> database => table names */
    public static array $tables = [];
}
