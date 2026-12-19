<?php

namespace Tests\Unit\Orders;

use App\Models\Coupon;
use App\Models\Item;
use App\Models\ItemVariant;
use App\Models\Tenant;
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

    public function test_each_screen_is_charged_the_size_price_it_shows(): void
    {
        [$pizza, $large] = [new Item(['price' => 100]), new ItemVariant(['price' => 180])];
        $this->assertSame(100.0, OrderPricer::basePrice($pizza, null, true));
        $this->assertSame(280.0, OrderPricer::basePrice($pizza, $large, true));
        $this->assertSame(180.0, OrderPricer::basePrice($pizza, $large, false));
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
