<?php

namespace Tests\Feature\Settings;

use App\Authorization\RolePermissionSync;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/** Store Settings: the cafe chooses the loader and the no-photo picture of its home page. */
class ItemLookTest extends TestCase
{
    use InteractsWithTenancy;

    private Tenant $cafe;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cafe = $this->createTenant('cafea');
        $this->actingAsTenant($this->cafe);
        RolePermissionSync::run();
        $this->signIn('Admin');
    }

    private function signIn(string $role): void
    {
        $this->actingAs(User::create(['name' => $role, 'email' => strtolower($role).'@cafea.test', 'password' => 'secret-pass', 'role_id' => Role::where('name', $role)->value('id')]));
    }

    private function save(array $data): TestResponse
    {
        $response = $this->postJson($this->tenantUrl($this->cafe, '/cp/settings'), ['name' => 'Cafe A'] + $data);
        $this->actingAsTenant($this->cafe);

        return $response;
    }

    private function home(): TestResponse
    {
        return $this->get($this->tenantUrl($this->cafe, '/'))->assertOk();
    }

    public function test_a_cafe_that_chose_nothing_gets_random(): void
    {
        $this->home()
            ->assertSee("artPicker('item-loaders', \"random\")", false)
            ->assertSee("artPicker('item-placeholders', \"random\")", false);
    }

    public function test_the_choice_is_saved_and_used_on_that_cafes_home_page_only(): void
    {
        $other = $this->createTenant('cafeb');
        $this->actingAsTenant($this->cafe);

        $this->save(['item_loader' => 'burger', 'item_placeholder' => 'hat'])->assertRedirect();

        $this->assertSame(['burger', 'hat'], [$this->cafe->fresh()->item_loader, $this->cafe->fresh()->item_placeholder]);
        $this->assertSame('random', $other->fresh()->item_loader);
        $this->home()
            ->assertSee("artPicker('item-loaders', \"burger\")", false)
            ->assertSee("artPicker('item-placeholders', \"hat\")", false);
    }

    public function test_an_unknown_choice_is_refused_and_a_missing_one_keeps_the_old(): void
    {
        $this->save(['item_loader' => 'burger']);
        $this->save(['item_loader' => 'spinner'])->assertStatus(422);
        $this->save([])->assertRedirect();

        $this->assertSame('burger', $this->cafe->fresh()->item_loader);
    }

    public function test_every_choice_has_a_picture_and_a_card(): void
    {
        $art = view('partials.item-art')->render();
        $page = $this->get($this->tenantUrl($this->cafe, '/cp/settings'))->assertOk()->assertSee('Home Page Look');
        foreach (['item_loader' => Tenant::ITEM_LOADERS, 'item_placeholder' => Tenant::ITEM_PLACEHOLDERS] as $field => $choices) {
            $page->assertSee("id=\"{$field}_random\"", false);
            foreach ($choices as $key => $label) {
                $this->assertStringContainsString("data-art=\"{$key}\"", $art);
                $page->assertSee("id=\"{$field}_{$key}\"", false)->assertSee($label);
            }
        }
    }
}
