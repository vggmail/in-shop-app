<?php

namespace Tests\Unit\Orders;

use App\Models\Coupon;
use App\Models\Item;
use App\Models\ItemVariant;
use App\Models\Order;
use App\Models\Tenant;
use App\Services\Orders\Gst;
use App\Services\Orders\OrderPricer;
use App\Services\Orders\OrderQuote;
use PHPUnit\Framework\TestCase;

class OrderRulesTest extends TestCase
{
    public function test_a_shown_total_may_differ_by_rounding_only(): void
    {
        $quote = new OrderQuote(collect(), 100.05, 10.01);
        $this->assertSame(90.04, $quote->total());
        foreach ([90.04, '90.04', 90.03, 90.05] as $same) {
            $this->assertTrue($quote->matches($same), (string) $same);
        }
        foreach ([90.02, 90.06, 0, 1, null, 'free', [90.04]] as $other) {
            $this->assertFalse($quote->matches($other), json_encode($other));
        }
    }

    public function test_the_price_of_a_size_is_its_full_price(): void
    {
        [$pizza, $large] = [new Item(['price' => 100]), new ItemVariant(['price' => 180])];
        $this->assertSame(100.0, OrderPricer::basePrice($pizza, null));
        $this->assertSame(180.0, OrderPricer::basePrice($pizza, $large));
    }

    public function test_the_central_and_the_state_half_of_gst_are_the_same(): void
    {
        // 5% of 467.78 is 23.39, which can not be split in two equal halves
        $lines = [['total' => 519.75, 'gst_rate' => 5], ['total' => 200, 'gst_rate' => 0]];
        $this->assertSame(23.38, Gst::tax($lines, 71.98, false));

        $order = (new Order)->forceFill(['tax_amount' => 23.38, 'discount_amount' => 71.98, 'tax_included' => false]);
        $order->setRelation('items', collect($lines));
        $this->assertSame([['label' => 'CGST 2.5%', 'amount' => 11.69], ['label' => 'SGST 2.5%', 'amount' => 11.69]], Gst::billLines($order));
    }

    public function test_coupon_rules(): void
    {
        $coupon = new Coupon(['discount_percentage' => 12.5, 'min_bill_amount' => 100, 'expiry_date' => date('Y-m-d')]);
        $this->assertNull($coupon->problemFor(100)); // still valid on its last day
        $this->assertStringContainsString('Minimum bill', $coupon->problemFor(99.99));
        $this->assertSame(12.51, $coupon->discountOn(100.1));
        $coupon->expiry_date = date('Y-m-d', strtotime('-1 day'));
        $this->assertStringContainsString('expired', $coupon->problemFor(500));

        $this->assertSame(80.0, (new Coupon(['discount_percentage' => 250]))->discountOn(80));
        $this->assertSame(0.0, (new Coupon(['discount_percentage' => -5]))->discountOn(80));
    }

    public function test_what_the_online_menu_offers(): void
    {
        $cafe = new Tenant(['cash_enabled' => true, 'online_enabled' => true, 'dine_in_enabled' => true, 'home_delivery_enabled' => true]);
        $this->assertSame(['Dine-in', 'Home Delivery'], $cafe->orderTypes());
        $this->assertSame(['Cash'], $cafe->onlineMenuPaymentMethods(false));
        $this->assertSame(['Cash', 'UPI', 'PayU'], $cafe->onlineMenuPaymentMethods(true));
        $cafe->upi_id = 'cafe@upi';
        $this->assertSame(['Cash', 'UPI'], $cafe->onlineMenuPaymentMethods(false));

        $this->assertSame(['Takeaway'], (new Tenant())->orderTypes());
        $this->assertSame(['Cash'], (new Tenant(['online_enabled' => true]))->onlineMenuPaymentMethods(false));
    }
}
