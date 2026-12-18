<?php

namespace Tests\Feature;

use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use InteractsWithTenancy;

    /**
     * The storefront is always served for a tenant (cafe subdomain).
     */
    public function test_the_application_returns_a_successful_response(): void
    {
        $this->createTenant('cafea');

        $response = $this->get($this->tenantUrl('cafea'));

        $response->assertStatus(200);
    }
}
