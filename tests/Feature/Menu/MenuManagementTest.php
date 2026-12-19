<?php

namespace Tests\Feature\Menu;

use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Ingredient;
use App\Models\Item;
use App\Models\ItemIngredient;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Tenant;
use App\Models\User;
use App\Repositories\ItemRepository;
use App\Repositories\OrderRepository;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/** Step 2.2: managing the menu from the admin panel. */
class MenuManagementTest extends TestCase
{
    use InteractsWithTenancy;

    private Tenant $cafe;
    private Category $category;
    private Item $item;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Mail::fake();
        Storage::fake('public');
        $this->cafe = $this->createTenant('cafea');
        $this->actingAsTenant($this->cafe);
        \App\Authorization\RolePermissionSync::run();

        $this->category = Category::create(['name' => 'Pizza', 'is_active' => 1]);
        $this->item = app(ItemRepository::class)->create([
            'category_id' => $this->category->id, 'name' => 'Farmhouse', 'price' => 100, 'stock_quantity' => 50, 'is_available' => 1,
            'variants' => [['name' => 'Medium', 'price' => 150], ['name' => 'Large', 'price' => 200]],
            'extras' => [['name' => 'Cheese', 'price' => 20]],
        ]);
        $this->actingAs($this->user('Admin'));
    }

    private function user(string $role): User
    {
        return User::create([
            'name' => $role, 'email' => strtolower(str_replace(' ', '', $role)).'@cafea.test', 'password' => 'secret-pass',
            'role_id' => Role::where('name', $role)->value('id'),
        ]);
    }

    private function cp(string $method, string $path, array $data = []): TestResponse
    {
        $response = $this->json($method, $this->tenantUrl($this->cafe, "/cp/$path"), $data);
        $this->actingAsTenant($this->cafe);

        return $response;
    }

    private function newItem(string $name, array $attributes = []): Item
    {
        return Item::create($attributes + ['category_id' => $this->category->id, 'name' => $name, 'price' => 50, 'stock_quantity' => 10, 'is_available' => 1]);
    }

    private function form(array $changes = []): array
    {
        return array_merge([
            'name' => 'Farmhouse', 'category_id' => $this->category->id, 'price' => 100,
            'stock_quantity' => 50, 'low_stock_limit' => 10, 'options_submitted' => 1,
        ], $changes);
    }

    private function upload(string $csv): TestResponse
    {
        $response = $this->post($this->tenantUrl($this->cafe, '/cp/items/bulk-upload'), [
            'file' => UploadedFile::fake()->createWithContent('menu.csv', $csv),
        ]);
        $this->actingAsTenant($this->cafe);

        return $response;
    }

    // --- Form ---------------------------------------------------------------

    public function test_all_new_fields_are_saved_and_options_keep_the_screen_order(): void
    {
        $this->cp('PUT', "items/{$this->item->id}", $this->form([
            'food_type' => 'veg', 'tags' => ['bestseller', 'spicy'], 'prep_minutes' => 12, 'station' => 'bar',
            'available_from' => '08:00', 'available_until' => '11:00', 'is_available' => '0',
            'variants' => [7 => ['name' => 'Large', 'price' => 210, 'is_available' => '0'], 2 => ['name' => 'Medium', 'price' => 150, 'is_available' => '1']],
        ]))->assertOk()->assertJson(['status' => true]);

        $item = $this->item->fresh();
        $this->assertSame(['veg', ['bestseller', 'spicy'], 12, 'bar'], [$item->food_type, $item->tags, (int) $item->prep_minutes, $item->station]);
        $this->assertSame(['08:00', '11:00'], [substr($item->available_from, 0, 5), substr($item->available_until, 0, 5)]);
        $this->assertFalse((bool) $item->is_available);
        $this->assertSame(['Large' => false, 'Medium' => true], $item->variants->pluck('is_available', 'name')->all());
        $this->assertCount(0, $item->extras);
    }

    public function test_a_new_item_is_veg_unless_marked_otherwise(): void
    {
        $this->cp('GET', 'items')->assertOk()->assertSeeInOrder(['id="f_food_veg" value="veg" checked', 'id="f_food_none" value="">'], false);

        $csv = "category_name,name,price,food_type\nSnacks,Samosa,10,\nSnacks,Chicken Roll,50,\nSnacks,Egg Roll,40,\nSnacks,Chicken Surprise,40,veg\n";
        $this->upload($csv);
        $this->assertSame(['veg', 'non_veg', 'egg', 'veg'], Item::latest('id')->take(4)->get()->reverse()->pluck('food_type')->all());
    }

    public function test_unmarked_items_are_marked_once_and_chosen_marks_are_kept(): void
    {
        $make = fn ($name, $type) => Item::withoutEvents(fn () => Item::create(['category_id' => $this->item->category_id, 'name' => $name, 'slug' => \Str::slug($name), 'price' => 1, 'food_type' => $type]));
        $make('Cola', null); $make('Mutton Roll', null); $make('Chicken-style Soya', 'veg');
        (require database_path('migrations/2026_12_18_130000_mark_unmarked_items_veg.php'))->up();

        $this->assertSame(['Cola' => 'veg', 'Mutton Roll' => 'non_veg', 'Chicken-style Soya' => 'veg'],
            Item::whereIn('name', ['Cola', 'Mutton Roll', 'Chicken-style Soya'])->orderBy('id')->pluck('food_type', 'name')->all());
    }

    public function test_tags_and_food_type_can_be_cleared_again(): void
    {
        $this->item->update(['tags' => ['new'], 'food_type' => 'egg']);

        $this->cp('PUT', "items/{$this->item->id}", $this->form(['food_type' => '']))->assertOk();

        $this->assertSame([], $this->item->fresh()->tags);
        $this->assertNull($this->item->fresh()->food_type);
    }

    public function test_wrong_input_is_explained_and_nothing_is_saved(): void
    {
        $this->cp('PUT', "items/{$this->item->id}", $this->form([
            'name' => 'Changed', 'price' => -5, 'food_type' => 'fish', 'tags' => ['nope'], 'available_from' => '25:00',
            'variants' => [['name' => '', 'price' => 10]],
        ]))->assertStatus(422)->assertJsonValidationErrors(['price', 'food_type', 'tags.0', 'available_from', 'variants.0.name']);

        $this->assertSame('Farmhouse', $this->item->fresh()->name);
        $this->assertSame(2, $this->item->variants()->count());
    }

    public function test_an_order_by_a_plain_form_post_still_redirects(): void
    {
        $this->post($this->tenantUrl($this->cafe, '/cp/items'), $this->form(['name' => 'Plain']))
            ->assertRedirect()->assertSessionHas('success');
    }

    // --- List actions -------------------------------------------------------

    public function test_sold_out_switch(): void
    {
        $this->cp('POST', "items/{$this->item->id}/availability", ['is_available' => false])
            ->assertOk()->assertJson(['is_available' => false]);
        $this->assertFalse((bool) $this->item->fresh()->is_available);
        $this->assertTrue(ActivityLog::where('model_type', 'Item')->where('action', 'updated')->exists());

        $this->cp('POST', "items/{$this->item->id}/availability")->assertStatus(422);
    }

    public function test_bulk_switch_changes_only_the_chosen_items(): void
    {
        $chosen = $this->newItem('A');
        $other = $this->newItem('B');

        $this->cp('POST', 'items/bulk', ['action' => 'disable', 'ids' => [$this->item->id, $chosen->id]])->assertOk();

        $this->assertSame([0, 0, 1], [(int) $this->item->fresh()->is_available, (int) $chosen->fresh()->is_available, (int) $other->fresh()->is_available]);
        $this->cp('POST', 'items/bulk', ['action' => 'delete', 'ids' => [$other->id]])->assertStatus(422);
    }

    public function test_sorted_order_is_kept_everywhere_and_new_items_go_last(): void
    {
        $a = $this->newItem('Alpha');
        $b = $this->newItem('Beta');

        $this->cp('POST', 'items/reorder', ['ids' => [$b->id, $this->item->id, 999999]])->assertOk();
        $this->newItem('Newest');

        $expected = ['Beta', 'Farmhouse', 'Alpha', 'Newest']; // Alpha was missing from the request: it stays, after the others
        $this->assertSame($expected, Item::ordered()->pluck('name')->all());
        $this->get($this->tenantUrl($this->cafe, '/'))->assertOk()->assertSeeInOrder($expected);
    }

    public function test_categories_can_be_sorted_and_get_serving_hours(): void
    {
        $drinks = Category::create(['name' => 'Drinks', 'is_active' => 1]);
        $this->cp('POST', 'categories/reorder', ['ids' => [$drinks->id, $this->category->id]])->assertOk();
        $this->assertSame(['Drinks', 'Pizza'], Category::ordered()->pluck('name')->all());

        $this->cp('PUT', "categories/{$drinks->id}", ['name' => 'Drinks', 'is_active' => 1, 'available_from' => '17:00', 'available_until' => '23:00']);
        $this->assertSame('17:00', substr($drinks->fresh()->available_from, 0, 5));
    }

    public function test_a_category_cannot_be_put_inside_its_own_subcategory(): void
    {
        $child = Category::create(['name' => 'Thin', 'is_active' => 1, 'parent_id' => $this->category->id]);

        $this->cp('PUT', "categories/{$this->category->id}", ['name' => 'Pizza', 'is_active' => 1, 'parent_id' => $child->id])
            ->assertStatus(422)->assertJsonValidationErrors('parent_id');
    }

    public function test_duplicate_copies_everything_but_starts_sold_out_with_its_own_photo(): void
    {
        Storage::disk('public')->put('items/farm.webp', 'photo');
        $this->item->update(['image' => 'items/farm.webp', 'thumbnail' => null, 'food_type' => 'veg']);
        $this->item->images()->create(['image_path' => 'items/farm.webp', 'is_feature' => true]);
        $large = $this->item->variants()->where('name', 'Large')->first();
        $flour = Ingredient::create(['name' => 'Flour', 'unit' => 'gm', 'stock_quantity' => 1000]);
        ItemIngredient::create(['item_id' => $this->item->id, 'variant_id' => $large->id, 'ingredient_id' => $flour->id, 'quantity' => 200]);

        $this->cp('POST', "items/{$this->item->id}/duplicate")->assertOk();

        $copy = Item::where('name', 'Farmhouse (Copy)')->firstOrFail();
        $this->assertSame('veg', $copy->food_type);
        $this->assertFalse((bool) $copy->is_available);
        $this->assertNotSame($this->item->slug, $copy->slug);
        $this->assertSame(['Medium', 'Large'], $copy->variants->pluck('name')->all());
        $this->assertSame(['Cheese'], $copy->extras->pluck('name')->all());
        $this->assertSame($copy->variants[1]->id, (int) $copy->ingredients()->first()->variant_id);
        $this->assertNotSame('items/farm.webp', $copy->image);
        $this->assertSame($copy->image, $copy->images->first()->image_path);
        Storage::disk('public')->assertExists($copy->image);
        $this->assertSame(2, $this->item->variants()->count(), 'the original keeps its own sizes');
    }

    public function test_menu_actions_need_the_menu_permission(): void
    {
        $this->actingAs($this->user('Cashier'));

        foreach ([['POST', "items/{$this->item->id}/availability"], ['POST', 'items/bulk'], ['POST', 'items/reorder'],
            ['POST', "items/{$this->item->id}/duplicate"], ['GET', 'items/export'], ['POST', 'categories/reorder']] as [$method, $path]) {
            $this->cp($method, $path)->assertForbidden();
        }
    }

    // --- Sold out in the shop -------------------------------------------------

    public function test_sold_out_items_and_sizes_cannot_be_sold(): void
    {
        $large = $this->item->variants()->where('name', 'Large')->first();
        $order = fn (array $line = []) => app(OrderRepository::class)->createOrder([
            'order_type' => 'Takeaway', 'payment_method' => 'Cash', 'source' => 'POS', 'total_amount' => 100, 'grand_total' => 100,
            'items' => [$line + ['item_id' => $this->item->id, 'quantity' => 1, 'price' => 100, 'total' => 100]],
        ]);
        $refused = function (callable $try) {
            try {
                $try();
            } catch (\Exception $e) {
                return $e->getMessage();
            }

            return null;
        };

        $large->update(['is_available' => false]);
        $this->assertStringContainsString('no longer available', (string) $refused(fn () => $order(['variant_id' => $large->id])));
        $this->assertNull($refused(fn () => $order()));

        $this->item->update(['is_available' => 0]);
        $this->assertStringContainsString('sold out', (string) $refused(fn () => $order()));
    }

    public function test_order_screens_leave_out_sold_out_choices(): void
    {
        $this->item->variants()->where('name', 'Large')->update(['is_available' => false]);
        $this->newItem('Hidden Dish', ['is_available' => 0]);
        Shift::create(['user_id' => auth()->id(), 'opening_balance' => 0, 'status' => 'Open', 'opened_at' => now()]);

        $this->get($this->tenantUrl($this->cafe, '/'))->assertOk()
            ->assertSee('Medium')->assertDontSee('Large')->assertDontSee('Hidden Dish');

        foreach (['/cp/pos', '/cp/pos/express'] as $screen) {
            $html = $this->get($this->tenantUrl($this->cafe, $screen))->assertOk()->getContent();
            $this->assertStringContainsString('Medium', $html);
            $this->assertStringNotContainsString('Large', $html);
            $this->assertStringNotContainsString("'Hidden Dish'", $html, 'not clickable');
        }
    }

    // --- CSV ----------------------------------------------------------------

    public function test_exported_file_can_be_edited_and_sent_back(): void
    {
        $this->item->update(['food_type' => 'veg', 'tags' => ['new', 'spicy'], 'available_from' => '08:00', 'description' => '=danger()']);
        $large = $this->item->variants()->where('name', 'Large')->first();

        $csv = $this->get($this->tenantUrl($this->cafe, '/cp/items/export'))->assertOk()->streamedContent();
        $this->actingAsTenant($this->cafe);
        $this->assertStringContainsString("'=danger()", $csv, 'no live formula in the file');

        $before = Item::with('variants', 'extras')->find($this->item->id)->makeHidden('updated_at')->toArray();
        $this->upload($csv)->assertSessionHas('success', '0 items added, 1 updated.');
        $after = Item::with('variants', 'extras')->find($this->item->id)->makeHidden('updated_at')->toArray();
        $this->assertEquals($before['description'], $after['description']);
        $this->assertEquals([$before['tags'], $before['available_from'], $before['price'], $before['category_id']], [$after['tags'], $after['available_from'], $after['price'], $after['category_id']]);

        $this->upload(str_replace('Large:200', 'Large:222', $csv));
        $this->assertEquals(222, $large->fresh()->price, 'the same size, with a new price');
        $this->assertSame(1, Item::count());
    }

    public function test_import_changes_only_the_columns_in_the_file(): void
    {
        $this->upload("id,price\n{$this->item->id},120\n")->assertSessionHas('success');

        $item = $this->item->fresh();
        $this->assertEquals(120, $item->price);
        $this->assertSame('Farmhouse', $item->name);
        $this->assertSame(2, $item->variants()->count());
    }

    public function test_import_adds_items_and_reports_wrong_lines(): void
    {
        $csv = "category_name,name,price,food_type,available_from,is_available,variants\n"
            ."Snacks,Samosa,15,Non-Veg,8:00,yes,Half : Half:10|Plate:40\n"
            ."Snacks,Broken,abc,veg,,1,\n"
            ."Snacks,Too,few\n"
            .",No Category,10,,,1,\n";

        $this->upload($csv)->assertSessionHas('success', '1 items added, 0 updated.')
            ->assertSessionHas('csv_errors', fn ($errors) => count($errors) === 3
                && str_starts_with($errors[0], 'Line 3:') && str_starts_with($errors[1], 'Line 4:') && str_starts_with($errors[2], 'Line 5:'));

        $samosa = Item::where('name', 'Samosa')->firstOrFail();
        $this->assertSame('non_veg', $samosa->food_type);
        $this->assertSame('08:00', substr($samosa->available_from, 0, 5));
        $this->assertEquals(['Half : Half' => 10, 'Plate' => 40], $samosa->variants->pluck('price', 'name')->map(fn ($p) => (float) $p)->all());
        $this->assertTrue((bool) $samosa->category->is_active);
    }

    public function test_the_sample_file_can_be_imported(): void
    {
        $csv = $this->get($this->tenantUrl($this->cafe, '/cp/items/sample-csv'))->assertOk()->streamedContent();
        $this->actingAsTenant($this->cafe);

        $this->upload($csv)->assertSessionHas('success', '2 items added, 0 updated.')->assertSessionHas('csv_errors', []);
        $this->assertSame(['bestseller', 'spicy'], Item::where('name', 'Premium Cheese Burger')->first()->tags);
    }
}
