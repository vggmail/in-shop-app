<?php

namespace Tests\Feature\Tenancy;

use App\Models\Category;
use App\Models\Item;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use InteractsWithTenancy;

    public function test_each_tenant_uses_its_own_database(): void
    {
        $cafeA = $this->createTenant('cafea');
        $cafeB = $this->createTenant('cafeb');

        $this->actingAsTenant($cafeA);
        $this->assertSame('inshop_test_cafea', DB::connection()->getDatabaseName());

        $this->actingAsTenant($cafeB);
        $this->assertSame('inshop_test_cafeb', DB::connection()->getDatabaseName());
    }

    public function test_data_created_for_one_tenant_is_not_visible_to_another(): void
    {
        $cafeA = $this->createTenant('cafea');
        $cafeB = $this->createTenant('cafeb');

        $this->actingAsTenant($cafeA);
        Category::create(['name' => 'Coffee', 'is_active' => true]);
        $this->assertSame(1, Category::count());

        $this->actingAsTenant($cafeB);
        $this->assertSame(0, Category::count());
        $this->assertNull(Category::where('name', 'Coffee')->first());
    }

    public function test_storefront_only_shows_the_requested_tenants_menu(): void
    {
        $cafeA = $this->createTenant('cafea');
        $this->createTenant('cafeb');

        $this->actingAsTenant($cafeA);
        $category = Category::create(['name' => 'Coffee', 'is_active' => true]);
        Item::create([
            'category_id' => $category->id,
            'name' => 'Cafe A Signature Latte',
            'price' => 180,
            'is_available' => true,
            'stock_quantity' => 10,
        ]);

        $this->get($this->tenantUrl('cafea'))
            ->assertOk()
            ->assertSee('Cafe A Signature Latte');

        $this->get($this->tenantUrl('cafeb'))
            ->assertOk()
            ->assertDontSee('Cafe A Signature Latte');
    }

    public function test_unknown_subdomain_returns_404(): void
    {
        $this->createTenant('cafea');

        $this->get($this->tenantUrl('nosuchcafe'))->assertNotFound();
    }

    public function test_inactive_tenant_returns_404(): void
    {
        $this->createTenant('cafea', ['is_active' => false]);

        $this->get($this->tenantUrl('cafea'))->assertNotFound();
    }

    public function test_expired_tenant_is_blocked(): void
    {
        $this->createTenant('cafea', ['expires_at' => now()->subDay()]);

        $this->get($this->tenantUrl('cafea'))->assertForbidden();
    }
}
