<?php

namespace Tests\Feature\Tables;

use App\Authorization\RolePermissionSync;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Item;
use App\Models\Order;
use App\Models\RestaurantTable;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Tenant;
use App\Models\User;
use App\Repositories\ItemRepository;
use App\Services\Tables\FloorPlanTables;
use App\Tenancy\TenantManager;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/** Step 2.4: real tables, their QR codes, and orders that belong to a table. */
class RestaurantTableTest extends TestCase
{
    use InteractsWithTenancy;

    private Tenant $cafe;
    private Item $tea;
    private RestaurantTable $five;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Mail::fake();
        $this->cafe = $this->createTenant('cafea');
        $this->actingAsTenant($this->cafe);
        RolePermissionSync::run();
        $category = Category::create(['name' => 'Drinks', 'is_active' => 1]);
        $this->tea = app(ItemRepository::class)->create(['category_id' => $category->id, 'name' => 'Tea', 'price' => 20, 'stock_quantity' => 50, 'is_available' => 1]);
        $this->five = $this->table('5');
        $this->actingAs($this->user('Admin'));
        Shift::create(['user_id' => auth()->id(), 'opening_balance' => 0, 'status' => 'Open', 'opened_at' => now()]);
    }

    private function table(string $name, array $attributes = []): RestaurantTable
    {
        return RestaurantTable::create(['name' => $name, 'section' => 'Hall'] + $attributes)->fresh();
    }

    private function user(string $role): User
    {
        return User::create(['name' => $role, 'email' => strtolower($role).'@cafea.test', 'password' => 'secret-pass', 'role_id' => Role::where('name', $role)->value('id')]);
    }

    private function api(string $method, string $path, array $data = []): TestResponse
    {
        $response = $this->json($method, $this->tenantUrl($this->cafe, $path), $data);
        $this->actingAsTenant($this->cafe);

        return $response;
    }

    private function open(string $path, ?Tenant $cafe = null): TestResponse
    {
        $response = $this->get($this->tenantUrl($cafe ?? $this->cafe, $path));
        $this->actingAsTenant($this->cafe);

        return $response;
    }

    private function cart(array $extra = []): array
    {
        return $extra + [
            'order_type' => 'Dine-in', 'payment_method' => 'Cash', 'total_amount' => 20, 'grand_total' => 20,
            'items' => [['item_id' => $this->tea->id, 'quantity' => 1, 'price' => 20, 'total' => 20, 'extras' => []]],
        ];
    }

    private function order(array $extra = []): Order
    {
        $this->api('POST', '/cp/pos/store', $this->cart($extra))->assertOk()->assertJson(['status' => true]);

        return Order::latest('id')->first();
    }

    // --- Managing tables ------------------------------------------------------

    public function test_a_table_is_added_edited_and_deleted(): void
    {
        $this->api('POST', '/cp/tables', ['name' => 'Window 2', 'section' => 'Roof', 'seats' => 2, 'is_active' => '1'])->assertOk();
        $table = RestaurantTable::where('name', 'Window 2')->firstOrFail();
        $token = $table->qr_token;
        $this->assertSame(20, strlen($token));

        $this->api('PUT', "/cp/tables/{$table->id}", ['name' => 'Window 3', 'section' => 'Roof', 'seats' => 6, 'is_active' => '0'])->assertOk();
        $table->refresh();
        $this->assertSame(['Window 3', 6, false], [$table->name, $table->seats, $table->is_active]);
        $this->assertSame($token, $table->qr_token, 'a printed code survives a rename');

        $this->api('DELETE', "/cp/tables/{$table->id}")->assertRedirect();
        $this->assertSoftDeleted($table);
        $this->api('POST', '/cp/tables', ['name' => 'Window 3', 'section' => 'Roof', 'seats' => 2])->assertOk(); // the name is free again
    }

    public function test_wrong_input_is_refused(): void
    {
        $this->api('POST', '/cp/tables', ['name' => '5', 'section' => 'Roof', 'seats' => 2])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->api('POST', '/cp/tables', ['name' => str_repeat('x', 31), 'section' => '', 'seats' => 0])->assertJsonValidationErrors(['name', 'section', 'seats']);
        $this->api('PUT', "/cp/tables/{$this->five->id}", ['name' => '5', 'section' => 'Hall', 'seats' => 4])->assertOk(); // its own name
    }

    public function test_several_tables_are_added_at_once_or_not_at_all(): void
    {
        $this->api('POST', '/cp/tables/bulk', ['prefix' => 'T-', 'from' => 8, 'to' => 11, 'section' => 'Roof', 'seats' => 4])->assertOk();
        $this->assertSame(['T-8', 'T-9', 'T-10', 'T-11'], RestaurantTable::where('section', 'Roof')->ordered()->pluck('name')->all());

        $this->api('POST', '/cp/tables/bulk', ['from' => 3, 'to' => 7, 'section' => 'Hall', 'seats' => 4])->assertStatus(422)->assertJsonValidationErrors('from'); // 5 exists
        $this->assertSame(['5'], RestaurantTable::where('section', 'Hall')->pluck('name')->all());
        $this->api('POST', '/cp/tables/bulk', ['from' => 100, 'to' => 900, 'section' => 'Hall', 'seats' => 4])->assertJsonValidationErrors('to');
    }

    public function test_an_occupied_table_cannot_be_deleted(): void
    {
        $order = $this->order(['table_number' => '5']);
        $this->api('DELETE', "/cp/tables/{$this->five->id}")->assertSessionHas('error');
        $this->assertNotSoftDeleted($this->five);

        $order->update(['status' => 'Completed']);
        $this->api('DELETE', "/cp/tables/{$this->five->id}")->assertSessionHas('success');
        $this->assertSame('5', $order->fresh()->table->name, 'the old order keeps its table');
    }

    public function test_only_managers_manage_tables(): void
    {
        $this->assertTrue($this->user('Manager')->can('tables.manage'));
        $this->actingAs($this->user('Waiter'));
        $this->api('GET', '/cp/tables/manage')->assertForbidden();
        $this->api('POST', '/cp/tables', ['name' => '9', 'section' => 'Hall', 'seats' => 2])->assertForbidden();
        $this->api('GET', "/cp/tables/{$this->five->id}/qr.png")->assertForbidden();
        $this->api('POST', "/cp/tables/{$this->five->id}/new-qr")->assertForbidden();
        $this->api('POST', "/cp/tables/{$this->five->id}/reserve", ['reserved' => 1])->assertOk(); // a waiter may reserve

        $this->actingAs($this->user('Kitchen'));
        $this->api('POST', "/cp/tables/{$this->five->id}/reserve", ['reserved' => 0])->assertForbidden();
        $this->assertTrue($this->five->fresh()->is_reserved);
    }

    public function test_the_screens_open_and_names_are_escaped(): void
    {
        $this->table('<b>x', ['section' => '"><script>bad()</script>']);
        foreach (['/cp/tables/manage', '/cp/tables', '/cp/tables/print', '/cp/pos', '/cp/pos/express'] as $page) {
            $this->open($page)->assertOk()->assertDontSee('<b>x', false)->assertDontSee('<script>bad()', false);
        }
        $this->open('/cp/tables/manage')->assertSee('Table 5')->assertSee($this->five->qr_token);
    }

    // --- QR codes -------------------------------------------------------------

    public function test_the_qr_code_can_be_viewed_downloaded_and_printed(): void
    {
        $svg = $this->open("/cp/tables/{$this->five->id}/qr.svg")->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        $this->assertStringStartsWith('<svg', $svg->getContent());

        $png = $this->open("/cp/tables/{$this->five->id}/qr.png?download=1")->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="qr-table-5.png"');
        $this->assertSame([1000, 1000], array_slice(getimagesizefromstring($png->getContent()), 0, 2));

        $this->table('6', ['is_active' => false]);
        $seven = $this->table('7');
        $this->assertSame(2, substr_count($this->open('/cp/tables/print')->getContent(), 'class="qr-card"'));
        $this->open("/cp/tables/print?ids={$seven->id}")->assertSee('Table 7')->assertDontSee('Table 5');
    }

    public function test_scanning_opens_the_menu_with_the_table_filled_in(): void
    {
        $this->open('/')->assertDontSee('You are at');
        $this->open('/t/'.$this->five->qr_token)->assertRedirect();
        $this->open('/')->assertSee('You are at Table 5')->assertSee($this->five->qr_token);

        $this->post($this->tenantUrl($this->cafe, '/table/leave'))->assertRedirect();
        $this->open('/')->assertDontSee('You are at');

        $this->open('/t/'.$this->five->qr_token);
        $this->travel(5)->hours();
        $this->open('/')->assertDontSee('You are at'); // yesterday's guest is not at the table any more
    }

    public function test_a_wrong_switched_off_or_replaced_code_does_not_work(): void
    {
        $this->open('/t/'.str_repeat('a', 20))->assertNotFound()->assertSee('no longer in use');
        $this->open('/t/'.$this->five->id)->assertNotFound();

        $old = $this->five->qr_token;
        $this->open('/t/'.$old)->assertRedirect();
        $this->api('POST', "/cp/tables/{$this->five->id}/new-qr")->assertSessionHas('success');
        $new = $this->five->fresh()->qr_token;
        $this->assertNotSame($old, $new);
        $this->open('/')->assertDontSee('You are at'); // also for a phone that scanned it before
        $this->open('/t/'.$old)->assertNotFound();
        $this->assertFalse(ActivityLog::where('details', 'like', "%$new%")->exists(), 'the secret stays out of the log');

        $this->five->refresh()->update(['is_active' => false]);
        $this->open('/t/'.$new)->assertNotFound();
    }

    public function test_a_code_only_works_in_its_own_cafe(): void
    {
        $other = $this->createTenant('cafeb');
        $this->actingAsTenant($other);
        $theirs = RestaurantTable::withoutEvents(fn () => tap((new RestaurantTable(['name' => '5', 'section' => 'Hall']))->forceFill(['qr_token' => RestaurantTable::newToken()]))->save()); // the logged-in user is cafe A's
        $this->assertNotSame($this->five->qr_token, $theirs->qr_token);
        $this->actingAsTenant($this->cafe);

        $this->open('/t/'.$theirs->qr_token)->assertNotFound();
        // Even when a phone brings cafe A's session along
        $this->open('/t/'.$this->five->qr_token)->assertRedirect();
        $this->open('/', $other)->assertOk()->assertDontSee('You are at');
        $this->api('POST', '/place-order', $this->cart(['table_token' => $theirs->qr_token]))->assertStatus(422);
        $this->assertSame(0, Order::count());
    }

    public function test_the_code_respects_the_cafe_settings(): void
    {
        $this->cafe->update(['dine_in_enabled' => false, 'takeaway_enabled' => true]);
        $this->open('/t/'.$this->five->qr_token)->assertRedirect();
        $this->open('/')->assertOk()->assertDontSee('You are at');

        $this->cafe->update(['disable_home_page' => true]);
        $this->open('/t/'.$this->five->qr_token)->assertOk()->assertSee('switched off');
    }

    // --- Orders ---------------------------------------------------------------

    public function test_a_phone_order_belongs_to_the_scanned_table(): void
    {
        $six = $this->table('6');
        // Whatever else the phone sends, the code decides
        $this->api('POST', '/place-order', $this->cart(['table_token' => $this->five->qr_token, 'table_number' => '6', 'table_id' => $six->id]))->assertOk();
        $order = Order::latest('id')->first();
        $this->assertSame([$this->five->id, '5'], [$order->table_id, $order->table_number]);

        foreach (['nonsense', ['a' => 'b']] as $token) {
            $this->api('POST', '/place-order', $this->cart(['table_token' => $token, 'table_number' => '5']))->assertStatus(422);
        }
        $this->api('POST', '/place-order', $this->cart(['table_id' => $six->id]))->assertOk();
        $this->assertNull(Order::latest('id')->first()->table_id, 'a table id from the phone is ignored');
    }

    public function test_a_typed_number_finds_its_table(): void
    {
        $this->assertSame($this->five->id, $this->order(['table_number' => '5'])->table_id);
        $padded = $this->order(['table_number' => '05']);
        $this->assertSame([$this->five->id, '5'], [$padded->table_id, $padded->table_number]);

        $zero = $this->table('05');
        $this->assertSame($zero->id, $this->order(['table_number' => '05'])->table_id, 'the exact name wins');

        $unknown = $this->order(['table_number' => 'Sofa']);
        $this->assertSame([null, 'Sofa'], [$unknown->table_id, $unknown->table_number]);

        $takeaway = $this->order(['table_number' => '5', 'order_type' => 'Takeaway']);
        $this->assertSame([null, null], [$takeaway->table_id, $takeaway->table_number]);
    }

    public function test_the_table_view_shows_what_is_happening(): void
    {
        $this->table('6', ['reserved_at' => now(), 'reserved_for' => 'Sharma, 8 pm']);
        $this->table('7', ['is_active' => false]);
        $this->order(['table_number' => '5']);
        $this->order(['table_number' => '5']);
        $this->order(['table_number' => 'Sofa']);

        $board = fn () => app(\App\Services\Tables\TableBoard::class)->sections();
        $hall = $board()['Hall']->keyBy('name');
        $this->assertSame(['5', '6'], $hall->keys()->map(fn ($k) => (string) $k)->all()); // 7 is switched off
        $this->assertSame([2, 40.0, 'paid'], [$hall['5']['orders']->count(), (float) $hall['5']['total'], $hall['5']['state']]);
        $this->assertSame('reserved', $hall['6']['state']);
        $this->assertSame('Sofa', $board()['Other'][0]['name']);

        Order::query()->update(['payment_status' => 'Pending']);
        $this->assertSame('printed', $board()['Hall'][0]['state']);

        // Switched off with guests still at it: it stays until their order is done
        $this->five->update(['is_active' => false]);
        $this->assertSame('5', $board()['Hall'][0]['name']);
        Order::query()->update(['status' => 'Completed']);
        $this->assertSame(['6'], $board()->flatten(1)->pluck('name')->all());

        // An online payment nobody finished does not block the table for ever
        $this->five->update(['is_active' => true]);
        Order::where('table_id', $this->five->id)->first()->update(['status' => 'Pending Payment', 'payment_status' => 'Pending']);
        $this->assertSame('running', $board()['Hall'][0]['state']);
        $this->travel(31)->minutes();
        $this->assertSame('blank', $board()['Hall'][0]['state']);
    }

    public function test_polling_sends_the_board_only_when_something_changed(): void
    {
        $first = $this->api('GET', '/cp/tables/poll')->assertOk();
        $this->assertStringContainsString('Table 5', $first->json('html'));
        $etag = ['If-None-Match' => $first->headers->get('ETag')];

        $this->withHeaders($etag)->api('GET', '/cp/tables/poll')->assertStatus(304);
        $this->order(['table_number' => '5']);
        $this->withHeaders($etag)->api('GET', '/cp/tables/poll')->assertOk();
    }

    public function test_a_reservation_is_made_released_and_ended_by_the_first_order(): void
    {
        $reserve = fn (array $data) => $this->api('POST', "/cp/tables/{$this->five->id}/reserve", $data);
        $reserve(['reserved' => 1, 'reserved_for' => 'Sharma'])->assertOk();
        $this->assertSame('Sharma', $this->five->fresh()->reserved_for);
        $reserve(['reserved' => 0])->assertOk();
        $this->assertFalse($this->five->fresh()->is_reserved);

        $reserve(['reserved' => 1]);
        $this->order(['table_number' => '5']);
        $this->assertFalse($this->five->fresh()->is_reserved);
    }

    public function test_the_order_list_can_show_one_table(): void
    {
        $at5 = $this->order(['table_number' => '5']);
        $other = $this->order(['table_number' => 'Sofa']);
        $this->open("/cp/orders?table_id={$this->five->id}")->assertOk()->assertSee($at5->order_number)->assertDontSee($other->order_number)->assertSee('Table 5');
        $this->open('/cp/orders')->assertSee($other->order_number);
    }

    // --- Floor plans ----------------------------------------------------------

    public function test_the_first_tables_come_from_the_floor_plans_once(): void
    {
        $this->five->forceDelete();
        $plans = [['name' => 'Garden', 'start' => 4, 'end' => 6]];
        $this->cafe->update(['floor_plans' => $plans]);
        $old = Order::create(['order_number' => 'OLD-1', 'order_type' => 'Dine-in', 'table_number' => '4', 'total_amount' => 1, 'grand_total' => 1, 'payment_method' => 'Cash', 'status' => 'Completed']);
        $away = Order::create(['order_number' => 'OLD-2', 'order_type' => 'Takeaway', 'table_number' => '4', 'total_amount' => 1, 'grand_total' => 1, 'payment_method' => 'Cash', 'status' => 'Completed']);

        $tables = app(FloorPlanTables::class);
        $this->assertSame(3, $tables->createFirst($this->cafe));
        $this->assertSame(['4', '5', '6'], RestaurantTable::ordered()->pluck('name')->all());
        $this->assertSame(3, RestaurantTable::distinct()->count('qr_token'));
        $this->assertSame('4', $old->fresh()->table->name);
        $this->assertNull($away->fresh()->table_id);

        RestaurantTable::query()->delete(); // the cafe removed them itself
        $this->assertSame(0, $tables->createFirst($this->cafe));
        $this->assertSame(0, RestaurantTable::count());
    }

    public function test_store_settings_change_only_the_numbers_that_changed(): void
    {
        $this->five->forceDelete();
        $plans = fn ($hallEnd, $bar = 'Bar') => [['name' => 'Hall', 'start' => 1, 'end' => $hallEnd], ['name' => $bar, 'start' => 10, 'end' => 11]];
        $this->cafe->update(['floor_plans' => $plans(3)]);
        app(FloorPlanTables::class)->createFirst($this->cafe);
        RestaurantTable::where('name', '1')->first()->update(['name' => 'Window']); // renamed by hand
        RestaurantTable::where('name', '2')->first()->delete();                     // deleted by hand
        $this->table('VIP');
        $token = RestaurantTable::where('name', '3')->value('qr_token');
        $active = fn () => RestaurantTable::active()->orderBy('id')->get()->map(fn ($t) => $t->section.':'.$t->name)->all();
        $save = fn (array $p) => $this->api('POST', '/cp/settings', ['name' => 'Cafe A', 'dine_in_enabled' => 1, 'floor_plans' => $p])->assertSessionHasNoErrors();

        $save($plans(3));
        $this->assertSame(['Hall:Window', 'Hall:3', 'Bar:10', 'Bar:11', 'Hall:VIP'], $active());
        $save($plans(2, 'Lounge'));
        $this->assertSame(['Hall:Window', 'Lounge:10', 'Lounge:11', 'Hall:VIP'], $active());
        $save($plans(4, 'Lounge'));
        $this->assertSame(['Hall:Window', 'Hall:3', 'Lounge:10', 'Lounge:11', 'Hall:VIP', 'Hall:4'], $active());
        $this->assertSame($token, RestaurantTable::where('name', '3')->value('qr_token'), 'the printed code works again');
    }

    public function test_the_super_admin_form_changes_the_tables_of_that_cafe(): void
    {
        $other = $this->createTenant('cafeb', ['floor_plans' => [['name' => 'B Hall', 'start' => 1, 'end' => 2]]]);
        app(TenantManager::class)->run($other, fn () => app(FloorPlanTables::class)->createFirst($other));
        $boss = User::create(['name' => 'Boss', 'email' => 'boss@cafea.test', 'password' => 'secret-pass', 'role_id' => Role::firstOrCreate(['name' => 'Super Admin'])->id]);

        $request = \Illuminate\Http\Request::create('/', 'PUT', ['name' => 'Cafe B', 'subdomain' => 'cafeb', 'is_active' => 1, 'floor_plans' => [['name' => 'B Hall', 'start' => 1, 'end' => 3]]]);
        $this->actingAs($boss);
        app(\App\Http\Controllers\SuperAdminController::class)->update($request, $other->id);

        $this->assertSame(['5'], RestaurantTable::pluck('name')->all(), 'the current cafe is untouched');
        $this->actingAsTenant($other);
        $this->assertSame(['1', '2', '3'], RestaurantTable::ordered()->pluck('name')->all());
    }

    public function test_working_in_another_cafe_returns_to_the_current_one(): void
    {
        $other = $this->createTenant('cafeb', ['floor_plans' => [['name' => 'B Hall', 'start' => 1, 'end' => 2]]]);
        $made = app(TenantManager::class)->run($other, fn () => app(FloorPlanTables::class)->createFirst($other));

        $this->assertSame(2, $made);
        $this->assertSame(['5'], RestaurantTable::pluck('name')->all()); // still in cafe A
        $this->assertSame($this->cafe->id, app('tenant')->id);
    }
}
