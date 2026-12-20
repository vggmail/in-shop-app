<?php

namespace Tests\Feature\Orders;

use App\Authorization\RolePermissionSync;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\HappyHour;
use App\Models\Item;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Tenant;
use App\Models\User;
use App\Repositories\ItemRepository;
use App\Services\Orders\OrderEditor;
use App\Services\Reports\SalesReport;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/** GST is a setting of the cafe with an own rate per item; happy hour is a switch per item. */
class GstAndHappyHourTest extends TestCase
{
    use InteractsWithTenancy;

    private Tenant $cafe;
    private Item $pizza;
    private Item $beer;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Mail::fake();
        $this->cafe = $this->createTenant('cafea', ['cash_enabled' => true, 'dine_in_enabled' => true, 'takeaway_enabled' => true, 'gst_number' => '27ABCDE1234F1Z5']);
        $this->actingAsTenant($this->cafe);
        RolePermissionSync::run();
        $category = Category::create(['name' => 'Food', 'is_active' => 1])->id;
        $make = fn (array $a) => app(ItemRepository::class)->create($a + ['category_id' => $category, 'stock_quantity' => 50, 'is_available' => 1])->fresh(['variants', 'extras']);
        $this->pizza = $make(['name' => 'Pizza', 'price' => 100, 'variants' => [['name' => 'Large', 'price' => 180]], 'extras' => [['name' => 'Cheese', 'price' => 20]]]);
        $this->beer = $make(['name' => 'Beer', 'price' => 200, 'gst_rate' => 0]);
        $this->as('Admin');
        Shift::create(['user_id' => auth()->id(), 'opening_balance' => 0, 'status' => 'Open', 'opened_at' => now()]);
    }

    private function as(string $role): void
    {
        $this->actingAs(User::firstOrCreate(['email' => strtolower($role).'@cafea.test'], ['name' => $role, 'password' => 'secret-pass', 'role_id' => Role::where('name', $role)->value('id')]));
    }

    private function gst(string $mode, float $rate = 5): void
    {
        $this->cafe->update(['gst_mode' => $mode, 'gst_rate' => $rate]);
        $this->actingAsTenant($this->cafe);
    }

    private function order(string $path, array $items, float $total, array $more = []): TestResponse
    {
        $response = $this->postJson($this->tenantUrl($this->cafe, $path), $more + ['order_type' => 'Takeaway', 'payment_method' => 'Cash', 'items' => $items, 'total_amount' => $total, 'grand_total' => $total]);
        $this->actingAsTenant($this->cafe);

        return $response;
    }

    private function line(Item $item, int $quantity = 1, array $more = []): array
    {
        return $more + ['item_id' => $item->id, 'quantity' => $quantity];
    }

    private function page(string $path): TestResponse
    {
        $page = $this->get($this->tenantUrl($this->cafe, $path));
        $this->actingAsTenant($this->cafe);

        return $page;
    }

    private function happyHour(array $more = []): HappyHour
    {
        return HappyHour::create($more + ['name' => 'Sundowner', 'discount_percent' => 20, 'start_time' => '17:00', 'end_time' => '19:00', 'days_of_week' => 'Monday,Tuesday', 'is_active' => true]);
    }

    // --- GST ----------------------------------------------------------------------

    public function test_without_the_setting_nothing_changes(): void
    {
        $this->order('/place-order', [$this->line($this->pizza)], 100)->assertOk();
        $order = Order::latest('id')->first();
        $this->assertEquals([100, 0, []], [$order->grand_total, $order->tax_amount, $order->gstLines()]);
        $this->page("/cp/orders/{$order->id}/invoice")->assertOk()->assertDontSee('CGST');
    }

    public function test_gst_on_top_of_the_prices(): void
    {
        $this->gst('added');
        foreach (['/place-order', '/cp/pos/store'] as $path) {
            // The old total is refused, the answer holds what the screen needs to show the right one
            $this->order($path, [$this->line($this->pizza, 3)], 300)->assertStatus(422)
                ->assertJson(['code' => 'price_changed', 'data' => ['subtotal' => 300, 'tax' => 15, 'gst_mode' => 'added', 'total' => 315, 'lines' => [['gst_rate' => 5]]]]);
            $this->order($path, [$this->line($this->pizza, 3)], 315)->assertOk();
        }
        $order = Order::latest('id')->first();
        $this->assertEquals([300, 15, 315, false], [$order->total_amount, $order->tax_amount, $order->grand_total, $order->tax_included]);
        $this->assertEquals(315, Payment::where('order_id', $order->id)->value('amount'));
        $this->assertEquals([['label' => 'CGST 2.5%', 'amount' => 7.5], ['label' => 'SGST 2.5%', 'amount' => 7.5]], $order->gstLines());
        $this->page("/cp/orders/{$order->id}/invoice")->assertOk()->assertSeeInOrder(['Subtotal', '300.00', 'CGST 2.5%', '7.50', 'SGST 2.5%', '7.50', 'TOTAL', '315.00']);
        $this->page("/cp/orders/{$order->id}")->assertOk()->assertSee('CGST 2.5%');
    }

    public function test_gst_inside_the_prices(): void
    {
        $this->gst('included');
        $this->order('/place-order', [$this->line($this->pizza)], 100)->assertOk();
        $order = Order::latest('id')->first();
        $this->assertEquals([100, 4.76, 100, true], [$order->total_amount, $order->tax_amount, $order->grand_total, $order->tax_included]);
        $this->assertEquals([['label' => 'Incl. CGST 2.5%', 'amount' => 2.38], ['label' => 'Incl. SGST 2.5%', 'amount' => 2.38]], $order->gstLines());
    }

    public function test_items_with_their_own_rate_and_a_discount(): void
    {
        $this->gst('added');
        $coupon = Coupon::create(['code' => 'TEN', 'discount_percentage' => 10, 'min_bill_amount' => 0, 'coupon_type' => 'Internal']);
        // Beer has no GST: 300 - 30, and 5% of the pizza after its part of the discount (90)
        $this->order('/cp/pos/store', [$this->line($this->pizza), $this->line($this->beer)], 274.5, ['coupon_id' => $coupon->id])->assertOk();
        $this->assertEquals(4.5, Order::latest('id')->value('tax_amount'));

        $this->beer->update(['gst_rate' => 18]);
        $this->order('/cp/pos/store', [$this->line($this->pizza), $this->line($this->beer)], 341)->assertOk(); // 5 + 36
        $order = Order::latest('id')->first();
        $this->assertSame(['CGST 2.5%', 'SGST 2.5%', 'CGST 9%', 'SGST 9%'], array_column($order->gstLines(), 'label'));
        $this->assertEquals(41, array_sum(array_column($order->gstLines(), 'amount')));
    }

    public function test_the_lines_on_the_bill_add_up_to_the_gst(): void
    {
        $this->gst('added', 5);
        $this->pizza->update(['price' => 33.33]);
        $this->beer->update(['price' => 17.17, 'gst_rate' => 12]);
        $total = round(33.33 * 3 + 17.17 * 7 + 33.33 * 3 * .05 + 17.17 * 7 * .12, 2);
        $this->order('/cp/pos/store', [$this->line($this->pizza, 3), $this->line($this->beer, 7)], $total)->assertOk();
        $order = Order::latest('id')->first();
        $this->assertEqualsWithDelta((float) $order->tax_amount, array_sum(array_column($order->gstLines(), 'amount')), 0.0001);
    }

    public function test_changing_an_order_keeps_the_rates_it_was_placed_with(): void
    {
        $this->gst('added');
        $this->order('/place-order', [$this->line($this->pizza, 2)], 210)->assertOk();
        $order = Order::latest('id')->with('items')->first();
        $this->gst('none');

        app(OrderEditor::class)->setQuantities($order, [$order->items[0]->id => 1]);
        $order->refresh();
        $this->assertEquals([100, 5, 105], [$order->total_amount, $order->tax_amount, $order->grand_total]);
        $this->assertEquals(105, Payment::where('order_id', $order->id)->value('amount'));
    }

    public function test_the_report_keeps_gst_apart_from_the_sales(): void
    {
        $this->gst('added');
        $this->order('/cp/pos/store', [$this->line($this->pizza, 2)], 210)->assertOk();
        $this->gst('included');
        $this->order('/cp/pos/store', [$this->line($this->pizza)], 100)->assertOk();

        $today = app(SalesReport::class)->today();
        $this->assertEquals([300, 14.76, 295.24, 310], [$today['gross'], $today['tax'], $today['net'], $today['collected']]);
        $this->page('/cp/reports/daily')->assertOk()->assertSee('14.76');
    }

    public function test_the_setting_needs_a_gst_number(): void
    {
        $save = function (array $data) {
            $response = $this->post($this->tenantUrl($this->cafe, '/cp/settings'), $data + ['name' => 'Cafe A', 'cash_enabled' => 1]);
            $this->cafe->refresh();

            return $response;
        };
        $this->page('/cp/settings')->assertOk()->assertSee('gst_mode')->assertSee('Menu prices already include GST');
        $save(['gst_mode' => 'added', 'gst_rate' => 5, 'gst_number' => ''])->assertSessionHasErrors('gst_number');
        $this->assertSame('none', $this->cafe->gst_mode);
        $save(['gst_mode' => 'sometimes', 'gst_number' => 'X'])->assertSessionHasErrors('gst_mode');
        $save(['gst_mode' => 'included', 'gst_rate' => 12, 'gst_number' => '27ABCDE1234F1Z5'])->assertSessionHasNoErrors();
        $this->assertEquals(['included', 12], [$this->cafe->gst_mode, $this->cafe->gst_rate]);
        $save(['gst_mode' => 'none', 'gst_number' => ''])->assertSessionHasNoErrors();
        $this->assertSame('none', $this->cafe->gst_mode);
    }

    // --- Happy hour ---------------------------------------------------------------

    public function test_happy_hour_lowers_only_the_items_with_the_switch(): void
    {
        $this->happyHour();
        $this->pizza->update(['happy_hour' => true]);
        $large = ['variant_id' => $this->pizza->variants[0]->id, 'extras' => [['id' => $this->pizza->extras[0]->id]]];

        $this->travelTo('2026-12-21 18:00:00'); // a Monday
        foreach (['/place-order', '/cp/pos/store'] as $path) {
            $this->order($path, [$this->line($this->pizza)], 80)->assertOk();
            $this->order($path, [$this->line($this->pizza, 1, $large)], 164)->assertOk(); // 180 - 20%, cheese 20 in full
            $this->order($path, [$this->line($this->beer)], 200)->assertOk();
        }
        $this->assertEquals(100, $this->pizza->fresh()->price, 'the menu itself is not changed');

        $this->travelTo('2026-12-21 19:30:00'); // over: the cart with the old price is asked again
        $this->order('/place-order', [$this->line($this->pizza)], 80)->assertStatus(422)->assertJsonPath('data.total', 100);
        $this->travelTo('2026-12-23 18:00:00'); // a Wednesday
        $this->order('/place-order', [$this->line($this->pizza)], 100)->assertOk();
    }

    public function test_the_screens_show_the_happy_hour_price(): void
    {
        $this->happyHour(['discount_percent' => 25]);
        $this->pizza->update(['happy_hour' => true]);
        $this->travelTo('2026-12-21 18:00:00');

        $this->page('/')->assertOk()->assertSee('₹75.00')->assertSee('₹100.00')->assertSee('25% OFF');
        $this->page('/cp/pos')->assertOk()->assertSee('75.00')->assertSee('Sundowner');
        $this->page('/cp/pos/express')->assertOk()->assertSee('₹75.00');
        $this->travelTo('2026-12-21 20:00:00');
        $this->page('/')->assertOk()->assertDontSee('₹75.00');
    }

    public function test_happy_hour_over_midnight_and_with_the_bar_menu_off(): void
    {
        $this->happyHour(['start_time' => '22:00', 'end_time' => '02:00', 'days_of_week' => 'Monday']);
        $this->pizza->update(['happy_hour' => true]);
        $open = function (string $time) {
            $this->travelTo($time);

            return (bool) \App\Services\Menu\HappyHourPrices::running();
        };
        $this->assertSame([false, true, true, false, false], array_map($open, [
            '2026-12-21 21:59:00', '2026-12-21 23:00:00', '2026-12-22 01:30:00', '2026-12-22 02:30:00', '2026-12-22 23:00:00',
        ]));

        $this->cafe->update(['enabled_menus' => Tenant::menusFromForm(array_diff(array_keys(Tenant::MENUS), ['bar']))]);
        $this->actingAsTenant($this->cafe);
        $this->assertFalse($open('2026-12-21 23:00:00'), 'the cafe cannot see or stop it');
    }

    public function test_both_settings_are_saved_with_the_item(): void
    {
        $url = $this->tenantUrl($this->cafe, '/cp/items/'.$this->pizza->id);
        $base = ['name' => 'Pizza', 'price' => 100, 'category_id' => $this->pizza->category_id];
        $this->putJson($url, $base + ['happy_hour' => 1, 'gst_rate' => 12])->assertOk();
        $this->actingAsTenant($this->cafe);
        $this->assertEquals([true, 12], [$this->pizza->fresh()->happy_hour, $this->pizza->fresh()->gst_rate]);

        $this->putJson($url, $base + ['happy_hour' => 0, 'gst_rate' => ''])->assertOk();
        $this->actingAsTenant($this->cafe);
        $this->assertEquals([false, null], [$this->pizza->fresh()->happy_hour, $this->pizza->fresh()->gst_rate]);
        $this->putJson($url, $base + ['gst_rate' => 90])->assertStatus(422);
        $this->page('/cp/items')->assertOk()->assertSee('f_happy_hour')->assertSee('f_gst');
        $this->page('/cp/bar/wastage')->assertOk()->assertSee('No item has the happy hour discount yet');
    }
}
