<?php

namespace Tests\Feature\Suppliers;

use App\Authorization\RolePermissionSync;
use App\Models\Ingredient;
use App\Models\Role;
use App\Models\Shift;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Inventory\StockLedger;
use App\Services\Suppliers\SupplierBilling;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/** Step 4.2: suppliers, purchase bills that put stock in, and partial payments with outstanding balances. */
class SupplierBillingTest extends TestCase
{
    use InteractsWithTenancy;

    private Tenant $cafe;
    private Ingredient $milk;
    private Supplier $dairy;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->cafe = $this->createTenant('cafea', ['cash_enabled' => true, 'dine_in_enabled' => true, 'takeaway_enabled' => true]);
        $this->actingAsTenant($this->cafe);
        RolePermissionSync::run();
        $this->as('Admin');
        Shift::create(['user_id' => auth()->id(), 'opening_balance' => 0, 'status' => 'Open', 'opened_at' => now()]);

        $this->milk = Ingredient::create(['name' => 'Milk', 'unit' => 'ml', 'stock_quantity' => 0, 'min_stock_level' => 200, 'cost_per_unit' => 0.05, 'is_active' => 1]);
        app(StockLedger::class)->open($this->milk, 1000);
        $this->dairy = Supplier::create(['name' => 'Dairy Co', 'status' => 'Active']);
    }

    private function as(string $role): User
    {
        $user = User::firstOrCreate(['email' => strtolower($role).'@cafea.test'], ['name' => $role.' Person', 'password' => 'secret-pass', 'role_id' => Role::where('name', $role)->value('id')]);
        $this->actingAs($user);

        return $user;
    }

    private function send(string $path, array $data = [], string $method = 'POST'): TestResponse
    {
        $response = $this->json($method, $this->tenantUrl($this->cafe, $path), $data);
        $this->actingAsTenant($this->cafe);

        return $response;
    }

    /** @return array<string, mixed> */
    private function bill(array $overrides = []): array
    {
        return array_merge([
            'supplier_id' => $this->dairy->id,
            'invoice_number' => 'INV-1',
            'invoice_date' => now()->toDateString(),
            'tax_amount' => 9,
            'additional_charges' => 1,
            'lines' => [['ingredient_id' => $this->milk->id, 'quantity' => 1000, 'unit_price' => 0.05]],
        ], $overrides);
    }

    private function invoice(string $number = 'INV-1'): SupplierInvoice
    {
        return SupplierInvoice::where('invoice_number', $number)->firstOrFail();
    }

    public function test_a_bill_adds_its_items_to_stock_and_totals_are_right(): void
    {
        $this->send('/cp/purchases', $this->bill())->assertRedirect();

        $invoice = $this->invoice();
        $this->assertEquals(50.0, $invoice->subtotal);
        $this->assertEquals(60.0, $invoice->total_amount);
        $this->assertEquals(0.0, $invoice->paid_amount);
        $this->assertEquals('Unpaid', $invoice->status);

        $this->assertEquals(2000, (float) $this->milk->fresh()->stock_quantity);
        $this->assertDatabaseHas('stock_movements', ['ingredient_id' => $this->milk->id, 'quantity' => 1000, 'reason' => 'Purchase', 'note' => 'Bill INV-1 from Dairy Co']);
        $this->assertLedgerAddsUp($this->milk);
    }

    public function test_the_same_bill_number_cannot_be_used_twice_for_one_supplier(): void
    {
        $this->send('/cp/purchases', $this->bill())->assertRedirect();

        $this->send('/cp/purchases', $this->bill())->assertStatus(422)->assertJsonValidationErrors('invoice_number');
        $this->assertEquals(2000, (float) $this->milk->fresh()->stock_quantity);

        $other = Supplier::create(['name' => 'Milk Farm', 'status' => 'Active']);
        $this->send('/cp/purchases', $this->bill(['supplier_id' => $other->id]))->assertRedirect();
        $this->assertEquals(2, SupplierInvoice::where('invoice_number', 'INV-1')->count());
    }

    public function test_an_inactive_supplier_gets_no_new_bills(): void
    {
        $this->dairy->update(['status' => 'Inactive']);

        $this->send('/cp/purchases', $this->bill())->assertStatus(422)->assertJsonValidationErrors('invoice_number');
        $this->assertEquals(0, SupplierInvoice::count());
    }

    public function test_a_bill_needs_at_least_one_item_and_a_positive_quantity(): void
    {
        $this->send('/cp/purchases', $this->bill(['lines' => []]))->assertStatus(422)->assertJsonValidationErrors('lines');
        $this->send('/cp/purchases', $this->bill(['lines' => [['ingredient_id' => $this->milk->id, 'quantity' => 0, 'unit_price' => 1]]]))
            ->assertStatus(422)->assertJsonValidationErrors('lines.0.quantity');

        $this->assertEquals(0, SupplierInvoice::count());
        $this->assertEquals(1000, (float) $this->milk->fresh()->stock_quantity);
    }

    public function test_part_payments_reduce_the_due_amount_until_the_bill_is_paid(): void
    {
        $this->send('/cp/purchases', $this->bill())->assertRedirect();
        $invoice = $this->invoice();

        $this->send("/cp/purchases/{$invoice->id}/payments", ['amount' => 20, 'paid_on' => now()->toDateString(), 'method' => 'UPI', 'reference' => 'UTR123'])
            ->assertRedirect()->assertSessionHas('success');
        $invoice->refresh();
        $this->assertEquals('Partly paid', $invoice->status);
        $this->assertEquals(40.0, $invoice->due_amount);

        // More than is due is refused, and nothing changes.
        $this->send("/cp/purchases/{$invoice->id}/payments", ['amount' => 50, 'paid_on' => now()->toDateString(), 'method' => 'Cash'])
            ->assertRedirect()->assertSessionHas('error');
        $this->assertEquals(20.0, $invoice->refresh()->paid_amount);

        $this->send("/cp/purchases/{$invoice->id}/payments", ['amount' => 40, 'paid_on' => now()->toDateString(), 'method' => 'Bank transfer'])->assertRedirect();
        $this->assertEquals('Paid', $invoice->refresh()->status);
        $this->assertEquals(0.0, $invoice->due_amount);

        $this->send("/cp/purchases/{$invoice->id}/payments", ['amount' => 1, 'paid_on' => now()->toDateString(), 'method' => 'Cash'])
            ->assertRedirect()->assertSessionHas('error');
        $this->assertEquals(2, $invoice->payments()->count());
    }

    public function test_a_payment_must_be_more_than_zero(): void
    {
        $this->send('/cp/purchases', $this->bill())->assertRedirect();

        $this->send('/cp/purchases/'.$this->invoice()->id.'/payments', ['amount' => 0, 'paid_on' => now()->toDateString(), 'method' => 'Cash'])
            ->assertStatus(422)->assertJsonValidationErrors('amount');
    }

    public function test_the_supplier_summary_shows_billed_paid_and_outstanding(): void
    {
        $billing = app(SupplierBilling::class);
        $this->send('/cp/purchases', $this->bill())->assertRedirect();
        $this->send('/cp/purchases', $this->bill(['invoice_number' => 'INV-2', 'tax_amount' => 0, 'additional_charges' => 0, 'lines' => [['ingredient_id' => $this->milk->id, 'quantity' => 2000, 'unit_price' => 0.05]]]))
            ->assertRedirect();

        $billing->pay($this->invoice('INV-1'), 20, 'Cash');

        $this->assertEquals(['billed' => 160.0, 'paid' => 20.0, 'outstanding' => 140.0], $billing->summary($this->dairy->fresh()));

        $this->send("/cp/suppliers/{$this->dairy->id}", [], 'GET')->assertOk()
            ->assertSee('INV-1')->assertSee('INV-2')->assertSee('Payment history');
        $this->send('/cp/suppliers', [], 'GET')->assertOk()->assertSee('Dairy Co')->assertSee('140.00');
    }

    public function test_bill_pages_show_the_bill_and_its_payments(): void
    {
        $this->send('/cp/purchases', $this->bill())->assertRedirect();
        app(SupplierBilling::class)->pay($this->invoice(), 15, 'Cheque', '000123');

        $this->send('/cp/purchases', [], 'GET')->assertOk()->assertSee('INV-1')->assertSee('Partly paid');
        $this->send('/cp/purchases/create', [], 'GET')->assertOk()->assertSee('Save bill and add stock');
        $this->send("/cp/purchases/{$this->invoice()->id}", [], 'GET')->assertOk()
            ->assertSee('Milk')->assertSee('Cheque')->assertSee('000123')->assertSee('Record payment');
    }

    public function test_a_wrong_payment_can_be_removed_and_a_wrong_bill_cancelled(): void
    {
        $this->send('/cp/purchases', $this->bill())->assertRedirect();
        $bill = $this->invoice();
        $payment = app(SupplierBilling::class)->pay($bill, 60, 'Cash');
        $this->assertSame('Paid', $bill->refresh()->status);

        $this->send("/cp/purchases/{$bill->id}/cancel")->assertSessionHas('error'); // not while it has payments
        $this->assertEquals(2000, (float) $this->milk->fresh()->stock_quantity);

        $this->send("/cp/purchases/{$bill->id}/payments/{$payment->id}", [], 'DELETE')->assertSessionHas('success');
        $this->send("/cp/purchases/{$bill->id}/payments/{$payment->id}", [], 'DELETE')->assertNotFound();
        $this->assertEquals(60.0, $bill->refresh()->due_amount);
        $this->assertSame('Unpaid', $bill->status);

        $this->send("/cp/purchases/{$bill->id}/cancel")->assertSessionHas('success');
        $this->send("/cp/purchases/{$bill->id}/cancel")->assertSessionHas('error'); // stock goes out once
        $this->assertEquals(1000, (float) $this->milk->fresh()->stock_quantity);
        $this->assertEquals(0, app(StockLedger::class)->summary($this->milk)['purchased']);
        $this->assertLedgerAddsUp($this->milk);
        $this->assertEquals(['billed' => 0.0, 'paid' => 0.0, 'outstanding' => 0.0], app(SupplierBilling::class)->summary($this->dairy));
        $this->send("/cp/purchases/{$bill->id}/payments", ['amount' => 5, 'paid_on' => now()->toDateString(), 'method' => 'Cash'])->assertSessionHas('error');

        $this->send('/cp/purchases', $this->bill())->assertRedirect(); // the number is free again
        $this->assertSame('Unpaid', $this->invoice()->status);
    }

    public function test_waiter_cannot_open_suppliers_or_bills(): void
    {
        $this->as('Waiter');

        $this->send('/cp/suppliers', [], 'GET')->assertForbidden();
        $this->send('/cp/purchases', [], 'GET')->assertForbidden();
        $this->send('/cp/purchases', $this->bill())->assertForbidden();
        $this->assertEquals(0, SupplierInvoice::count());
    }

    private function assertLedgerAddsUp(Ingredient $ingredient): void
    {
        $recorded = round((float) StockMovement::where('ingredient_id', $ingredient->id)->sum('quantity'), 3);
        $this->assertEquals($recorded, round((float) $ingredient->fresh()->stock_quantity, 3));
    }
}
