<?php

namespace Tests\Feature\Orders;

use App\Enums\OrderStatus;
use App\Models\Cart;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ShippingPolicy;
use App\Models\User;
use App\Services\Marketing\CouponService;
use App\Services\Orders\BuyerRefundService;
use App\Services\Orders\OrderCancellationService;
use App\Services\Payments\CheckoutPaymentService;
use App\Services\Payments\PayoutReversalService;
use App\Services\Payments\RefundService;
use App\Services\Seller\SellerLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Stripe\PaymentIntent;
use Tests\TestCase;

/**
 * Where every dollar of an order goes: the buyer's total, each seller's payout (with the
 * shipping they charged), Panmotive's fee, and what a refund gives back.
 */
class MoneyFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $buyer;

    private User $sellerA;

    private User $sellerB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mock(CheckoutPaymentService::class)->shouldReceive('createPaymentIntent')
            ->andReturn(PaymentIntent::constructFrom(['id' => 'pi_money', 'client_secret' => 'pi_money_secret']));

        $this->buyer = User::factory()->create();
        $this->sellerA = User::factory()->create();
        $this->sellerB = User::factory()->create();
        // Store A: $8 for the first item, $2 for each extra. Store B: $5 flat.
        ShippingPolicy::create(['seller_id' => $this->sellerA->id, 'name' => 'A', 'is_default' => true, 'handling_days' => 1, 'flat_rate' => 8, 'additional_item_rate' => 2]);
        ShippingPolicy::create(['seller_id' => $this->sellerB->id, 'name' => 'B', 'is_default' => true, 'handling_days' => 1, 'flat_rate' => 5]);
    }

    private function product(User $seller, float $price): Product
    {
        return Product::create([
            'seller_id' => $seller->id,
            'category_id' => Category::create(['name' => 'C', 'slug' => 'c-'.Str::random(6)])->id,
            'title' => 'Part '.Str::random(4), 'slug' => 'p-'.Str::random(8), 'price' => $price, 'quantity' => 10, 'status' => 'active',
        ]);
    }

    /** Store A: $100 + $50, store B: $30 → shipping A $10 (8 + 2), B $5. */
    private function placeTwoStoreOrder(?string $coupon = null): Order
    {
        $cart = Cart::create(['user_id' => $this->buyer->id]);
        $cart->items()->create(['product_id' => $this->product($this->sellerA, 100)->id, 'quantity' => 1]);
        $cart->items()->create(['product_id' => $this->product($this->sellerA, 50)->id, 'quantity' => 1]);
        $cart->items()->create(['product_id' => $this->product($this->sellerB, 30)->id, 'quantity' => 1]);

        $this->actingAs($this->buyer)->withSession($coupon ? ['checkout.coupon_code' => $coupon] : [])->post(route('checkout.store'), [
            'name' => 'Jane Buyer', 'line1' => '1 Main St', 'city' => 'Detroit', 'state' => 'MI', 'postal_code' => '48201',
            'country' => 'US', 'phone' => '+15551234567', 'billing_same' => '1',
        ])->assertOk();

        return Order::with('items')->firstOrFail();
    }

    private function markPaid(Order $order): void
    {
        $order->update(['status' => OrderStatus::Paid, 'stripe_payment_intent_id' => 'pi_money']);
        $order->items()->update(['status' => OrderStatus::Paid]);
    }

    public function test_each_seller_is_paid_the_shipping_they_charged_and_every_dollar_adds_up(): void
    {
        $order = $this->placeTwoStoreOrder();

        $this->assertEquals(15.00, (float) $order->shipping_total);
        $this->assertEquals(round(180 + 15 + (float) $order->tax_total, 2), (float) $order->total);

        $a = $order->items->where('seller_id', $this->sellerA->id);
        $b = $order->items->where('seller_id', $this->sellerB->id)->first();
        $this->assertEquals(10.00, round($a->sum(fn ($i) => (float) $i->shipping_amount), 2), "store A's lines carry its \$10 shipping");
        $this->assertEquals(6.67, (float) $a->firstWhere('line_total', 100)->shipping_amount);   // shared by value
        $this->assertEquals(3.33, (float) $a->firstWhere('line_total', 50)->shipping_amount);
        $this->assertEquals(5.00, (float) $b->shipping_amount);
        $this->assertEquals(3.50, (float) $b->platform_fee_amount);   // 10% of $30 + $5
        $this->assertEquals(31.50, (float) $b->seller_payout_amount);

        foreach ($order->items as $item) {
            // Like eBay and Etsy: 10% fee on item + shipping (not tax); the seller gets both, less the fee.
            $this->assertEquals(round(((float) $item->line_total + (float) $item->shipping_amount) * 0.10, 2), (float) $item->platform_fee_amount);
            $this->assertEquals(round((float) $item->line_total + (float) $item->shipping_amount - (float) $item->platform_fee_amount, 2), (float) $item->seller_payout_amount);
        }

        // Buyer paid (less tax) = sellers' payouts + Panmotive's fees, to the cent.
        $this->assertEquals(
            round((float) $order->total - (float) $order->tax_total, 2),
            round($order->items->sum(fn ($i) => (float) $i->seller_payout_amount + (float) $i->platform_fee_amount), 2)
        );
    }

    public function test_a_platform_coupon_is_paid_by_panmotive_not_the_sellers_and_a_guest_use_still_counts(): void
    {
        Coupon::create(['code' => 'TEN', 'type' => 'fixed', 'value' => 10, 'is_active' => true, 'usage_limit' => 1]);
        $order = $this->placeTwoStoreOrder('TEN');

        $this->assertEquals(10.00, (float) $order->discount_total);
        $this->assertEquals(round(180 + 15 + (float) $order->tax_total - 10, 2), (float) $order->total);
        // Sellers are paid in full; the $10 is Panmotive's.
        $this->assertEquals(
            round((float) $order->total - (float) $order->tax_total + 10, 2),
            round($order->items->sum(fn ($i) => (float) $i->seller_payout_amount + (float) $i->platform_fee_amount), 2)
        );

        // A guest's use is counted too, so a "1 use" code can't be reused by guests.
        $coupons = app(CouponService::class);
        $this->assertFalse($coupons->validate('TEN', null, 100)['valid']);
        $guestCode = Coupon::create(['code' => 'GUEST', 'type' => 'fixed', 'value' => 5, 'is_active' => true, 'usage_limit' => 1]);
        $coupons->redeem($guestCode, null, $order, 5);
        $this->assertSame(1, $guestCode->fresh()->times_used);
        $this->assertFalse($coupons->validate('GUEST', null, 100)['valid']);
    }

    public function test_a_once_per_shopper_code_needs_the_shopper_to_sign_in(): void
    {
        Coupon::create(['code' => 'ONCE', 'type' => 'fixed', 'value' => 5, 'is_active' => true, 'usage_limit_per_user' => 1]);
        $result = app(CouponService::class)->validate('ONCE', null, 100);
        $this->assertFalse($result['valid']);
        $this->assertStringContainsString('Sign in', $result['message']);
        $this->assertTrue(app(CouponService::class)->validate('ONCE', $this->buyer, 100)['valid']);
    }

    public function test_a_refund_with_shipping_gives_back_only_that_lines_shipping_and_only_once(): void
    {
        $order = $this->placeTwoStoreOrder();
        $this->markPaid($order);
        $this->mock(RefundService::class)->shouldReceive('refundAmount');
        $refunds = app(BuyerRefundService::class);

        $b = $order->items->firstWhere('seller_id', $this->sellerB->id)->fresh();
        // $30 item + its tax + store B's $5 shipping — not the whole order's $15.
        $this->assertEquals(round(30 + (float) $b->tax_amount + 5 + (float) $b->shipping_tax_amount, 2), $refunds->paidForLine($b, true));

        $refunds->refundLine($b, 'claim', 'test', true);
        $this->assertTrue($b->fresh()->shipping_refunded);
        // Asked again: the shipping isn't given back a second time.
        $this->assertEquals(round(30 + (float) $b->tax_amount, 2), $refunds->paidForLine($b->fresh(), true));
    }

    public function test_cancelling_one_stores_items_refunds_that_stores_shipping(): void
    {
        $order = $this->placeTwoStoreOrder();
        $this->markPaid($order);
        $refunded = [];
        $this->mock(RefundService::class)->shouldReceive('refundAmount')
            ->andReturnUsing(function ($o, $amount) use (&$refunded) { $refunded[] = $amount; });

        // Store B cancels its only item while store A's items are still live.
        $b = $order->items->firstWhere('seller_id', $this->sellerB->id)->fresh();
        app(OrderCancellationService::class)->cancel($b, array_key_first(OrderCancellationService::REASONS), null, $this->sellerB);

        $this->assertEquals(round(30 + (float) $b->tax_amount + 5 + (float) $b->shipping_tax_amount, 2), round(array_sum($refunded), 2));
    }

    public function test_a_return_refunded_after_payout_lets_the_seller_keep_shipping_less_their_label(): void
    {
        $order = $this->placeTwoStoreOrder();
        $b = $order->items->firstWhere('seller_id', $this->sellerB->id)->fresh();
        // Seller bought a $4 label through us: payout 30 + 5 shipping − 3.50 fee − 4 label = 27.50.
        $b->update(['label_fee' => 4, 'seller_payout_amount' => 27.50, 'payout_released_at' => now(), 'status' => OrderStatus::PayoutReleased]);

        // Shipping not refunded: the seller keeps it less our 50¢ fee on it = $4.50.
        $this->assertEquals(4.50, BuyerRefundService::shippingKeptNet($b->fresh()));
        // Take back 27.50 + 4 − 4.50 = 27, so the seller ends with 4.50 − 4 label = 50¢.
        $this->assertEquals(27.00, BuyerRefundService::payoutToReverse($b->fresh(), 4.50));
        // Shipping refunded too: take back 31.50, so the seller is left paying only their label.
        $this->assertEquals(31.50, BuyerRefundService::payoutToReverse($b->fresh(), 0));

        $this->mock(PayoutReversalService::class)->shouldReceive('reverseTransfer')->once()
            ->withArgs(fn ($item, $amount) => $item->id === $b->id && abs($amount - 27.0) < 0.001);
        $this->mock(RefundService::class)->shouldReceive('refundAmount');
        app(BuyerRefundService::class)->refundLine($b->fresh(), 'return', 'test');
    }

    public function test_the_sellers_ledger_shows_shipping_income_and_adds_up(): void
    {
        $order = $this->placeTwoStoreOrder();
        $this->markPaid($order);

        $pnl = app(SellerLedgerService::class)->pnl($this->sellerA->id, now()->subDay(), now()->addDay());
        $this->assertEquals(150.00, $pnl['gross_sales']);
        $this->assertEquals(10.00, $pnl['shipping_income']);
        $this->assertEquals(16.00, $pnl['platform_fees']);   // 10% of $150 + $10
        // 150 + 10 shipping − 16 fee = what store A is owed.
        $this->assertEquals(144.00, $pnl['net_earnings']);
        $this->assertEquals(144.00, round((float) OrderItem::where('seller_id', $this->sellerA->id)->sum('seller_payout_amount'), 2));
    }

    public function test_a_store_fault_return_refunds_the_original_shipping_and_a_changed_mind_return_does_not(): void
    {
        $order = $this->placeTwoStoreOrder();
        $this->markPaid($order);
        $refunded = [];
        $this->mock(RefundService::class)->shouldReceive('refundAmount')
            ->andReturnUsing(function ($o, $amount) use (&$refunded) { $refunded[] = $amount; });

        [$big, $small] = [$order->items->firstWhere('line_total', 100)->fresh(), $order->items->firstWhere('line_total', 50)->fresh()];
        foreach ([[$big, 'Wrong part received'], [$small, 'No longer needed']] as $n => [$item, $reason]) {
            $item->update(['status' => OrderStatus::ReturnApproved]);
            $rma = \App\Models\ReturnRequest::create(['rma_number' => 'RMA-'.$n, 'order_item_id' => $item->id, 'user_id' => $this->buyer->id, 'reason' => $reason, 'status' => 'approved']);
            app(\App\Services\Orders\ReturnService::class)->act($rma, 'refund', $this->sellerA);
        }

        // Wrong part: $100 + tax + its $6.67 shipping (+ tax). Changed mind: $50 + tax only.
        $this->assertEquals(round(100 + (float) $big->tax_amount + 6.67 + (float) $big->shipping_tax_amount, 2), $refunded[0]);
        $this->assertEquals(round(50 + (float) $small->tax_amount, 2), $refunded[1]);
        $this->assertTrue($big->fresh()->shipping_refunded);
        $this->assertFalse($small->fresh()->shipping_refunded);

        // The seller keeps the changed-mind line's shipping less our fee on it, and gets that fee back on the rest.
        $pnl = app(SellerLedgerService::class)->pnl($this->sellerA->id, now()->subDay(), now()->addDay());
        $this->assertEquals(round(3.33 - 0.33, 2), $pnl['net_earnings']);
    }
}
