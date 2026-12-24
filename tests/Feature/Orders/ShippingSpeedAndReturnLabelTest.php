<?php

namespace Tests\Feature\Orders;

use App\Enums\OrderStatus;
use App\Models\Cart;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ReturnRequest;
use App\Models\SellerProfile;
use App\Models\ShippingPolicy;
use App\Models\User;
use App\Services\Orders\ReturnService;
use App\Services\Payments\CheckoutPaymentService;
use App\Services\Payments\RefundService;
use App\Services\Shipping\ShippingEstimateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Stripe\PaymentIntent;
use Tests\TestCase;

/** Delivery speeds the buyer picks, and prepaid return labels — like eBay and Etsy. */
class ShippingSpeedAndReturnLabelTest extends TestCase
{
    use RefreshDatabase;

    private User $buyer;

    private User $seller;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->mock(CheckoutPaymentService::class)->shouldReceive('createPaymentIntent')
            ->andReturn(PaymentIntent::constructFrom(['id' => 'pi_speed', 'client_secret' => 'pi_speed_secret']));

        $this->buyer = User::factory()->create();
        $this->seller = User::factory()->create();
        SellerProfile::create(['user_id' => $this->seller->id, 'business_name' => 'Dock Parts', 'business_type' => 'llc', 'status' => 'approved', 'slug' => 'dock-'.Str::random(4),
            'ship_from' => ['name' => 'Dock', 'line1' => '1 Shop Rd', 'city' => 'Austin', 'state' => 'TX', 'postal_code' => '78701']]);
        // $8 standard, Expedited +$10, no One-day.
        ShippingPolicy::create(['seller_id' => $this->seller->id, 'name' => 'Std', 'is_default' => true, 'handling_days' => 1, 'flat_rate' => 8, 'expedited_extra' => 10]);
        $this->product = Product::create([
            'seller_id' => $this->seller->id,
            'category_id' => Category::create(['name' => 'C', 'slug' => 'c-'.Str::random(6)])->id,
            'title' => 'Brake pads', 'slug' => 'pads-'.Str::random(6), 'price' => 100, 'quantity' => 10, 'status' => 'active',
        ]);
    }

    private function line(): array
    {
        return [['product' => $this->product, 'quantity' => 1, 'line_total' => 100.0]];
    }

    private function place(): Order
    {
        $this->actingAs($this->buyer)->post(route('checkout.store'), [
            'name' => 'Jane Buyer', 'line1' => '1 Main St', 'city' => 'Detroit', 'state' => 'MI', 'postal_code' => '48201',
            'country' => 'US', 'phone' => '+15551234567', 'billing_same' => '1',
        ])->assertOk();

        return Order::with('items')->latest('id')->firstOrFail();
    }

    public function test_the_buyer_sees_only_the_speeds_the_store_offers_with_their_prices(): void
    {
        $quote = app(ShippingEstimateService::class)->estimate($this->line());
        $this->assertSame(
            [['standard', 8.0], ['expedited', 18.0]],
            collect($quote['options'][$this->seller->id])->map(fn ($o) => [$o['key'], $o['price']])->all()
        );
        $this->assertEquals(8.0, $quote['shipping']);

        // One-day isn't offered: asking for it gives standard.
        $this->assertSame('standard', app(ShippingEstimateService::class)->estimate($this->line(), null, null, [$this->seller->id => 'express'])['speeds'][$this->seller->id]);
    }

    public function test_free_standard_shipping_still_charges_for_faster_delivery(): void
    {
        ShippingPolicy::where('seller_id', $this->seller->id)->update(['flat_rate' => 0, 'expedited_extra' => 12, 'express_extra' => 25]);
        $quote = app(ShippingEstimateService::class)->estimate($this->line(), null, null, [$this->seller->id => 'express']);
        $this->assertEquals(25.0, $quote['shipping']);
        $this->assertSame([0.0, 12.0, 25.0], collect($quote['options'][$this->seller->id])->pluck('price')->all());
    }

    public function test_picking_expedited_at_checkout_charges_it_pays_the_seller_and_tells_them(): void
    {
        Cart::create(['user_id' => $this->buyer->id])->items()->create(['product_id' => $this->product->id, 'quantity' => 1]);

        $this->actingAs($this->buyer)->getJson(route('checkout.index'))->assertOk()->assertSee('Expedited')->assertSee('2–3 business days');
        $this->actingAs($this->buyer)->postJson(route('checkout.speed'), ['seller_id' => $this->seller->id, 'speed' => 'expedited'])
            ->assertOk()->assertJsonPath('shipping', 18)->assertJsonPath('groups.0.speed', 'expedited');

        $order = $this->place();
        $item = $order->items->first();
        $this->assertEquals(18.0, (float) $order->shipping_total);
        $this->assertSame('expedited', $item->shipping_speed);
        $this->assertEquals(18.0, (float) $item->shipping_amount);
        $this->assertEquals(11.80, (float) $item->platform_fee_amount);   // 10% of $100 + $18
        $this->assertEquals(106.20, (float) $item->seller_payout_amount);
        $this->assertSame('Expedited (2–3 business days)', $item->speedLabel());
        $this->assertNull(session('checkout.speeds'));
    }

    public function test_the_app_prices_the_cart_with_a_speed_and_places_the_order_with_it(): void
    {
        $app = fn () => $this->withHeaders(['Accept' => 'application/json', 'X-Device-Id' => 'speed-test-device']);
        $app()->postJson('/api/shop/v1/cart/items', ['product_id' => $this->product->id, 'quantity' => 1])->assertOk();

        // What the app sends: GET /cart?speeds[<seller id>]=expedited
        $app()->getJson('/api/shop/v1/cart?'.http_build_query(['speeds' => [$this->seller->id => 'expedited']]))->assertOk()
            ->assertJsonPath('groups.0.seller_id', $this->seller->id)
            ->assertJsonPath('groups.0.speed', 'expedited')
            ->assertJsonPath('groups.0.speed_options.1.label', 'Expedited')
            ->assertJsonPath('shipping', 18);
        $app()->getJson('/api/shop/v1/cart?'.http_build_query(['speeds' => [$this->seller->id => 'warp']]))->assertStatus(422);

        $this->mock(\App\Services\Payments\CheckoutPaymentService::class)->shouldReceive('createPaymentIntent')
            ->andReturn(PaymentIntent::constructFrom(['id' => 'pi_app', 'client_secret' => 'pi_app_secret']));
        $app()->postJson('/api/shop/v1/checkout', [
            'name' => 'Sam Driver', 'line1' => '1 Main St', 'city' => 'Austin', 'state' => 'TX', 'postal_code' => '78701',
            'country' => 'US', 'phone' => '(512) 555-0100', 'email' => 'guest@example.com',
            'speeds' => [(string) $this->seller->id => 'expedited'],
        ])->assertCreated();

        $item = Order::latest('id')->first()->items->first();
        $this->assertSame('expedited', $item->shipping_speed);
        $this->assertEquals(18.0, (float) $item->shipping_amount);
    }

    private function returnFor(string $reason, ?array $fake = null): ReturnRequest
    {
        config()->set('services.easypost.key', 'EZTK_test');
        Http::fake($fake ?? [
            'api.easypost.com/v2/shipments' => Http::response(['id' => 'shp_r', 'rates' => [
                ['id' => 'rate_b', 'carrier' => 'UPS', 'service' => 'Ground', 'rate' => '11.00'],
                ['id' => 'rate_a', 'carrier' => 'USPS', 'service' => 'GroundAdvantage', 'rate' => '7.25'],
            ]]),
            'api.easypost.com/v2/shipments/shp_r/buy' => Http::response([
                'tracking_code' => '9400100000000000000000',
                'postage_label' => ['label_url' => 'https://easypost-files.s3.amazonaws.com/return.png'],
                'selected_rate' => ['carrier' => 'USPS', 'service' => 'GroundAdvantage', 'rate' => '7.25'],
            ]),
        ]);
        Cart::create(['user_id' => $this->buyer->id])->items()->create(['product_id' => $this->product->id, 'quantity' => 1]);
        $order = $this->place();
        $order->update(['status' => OrderStatus::Paid, 'stripe_payment_intent_id' => 'pi_speed']);
        $item = $order->items->first();
        $item->update(['status' => OrderStatus::ReturnRequested, 'delivered_at' => now()]);

        return ReturnRequest::create(['rma_number' => 'RMA-'.Str::random(5), 'order_item_id' => $item->id, 'user_id' => $this->buyer->id, 'reason' => $reason, 'status' => 'requested']);
    }

    public function test_a_changed_mind_return_gets_the_cheapest_label_and_the_buyer_pays_it_from_the_refund(): void
    {
        $rma = $this->returnFor('No longer needed');
        $returns = app(ReturnService::class);
        $returns->act($rma, 'approve', $this->seller);

        $rma->refresh();
        $this->assertSame('buyer', $rma->label_paid_by);
        $this->assertEquals(7.25, (float) $rma->label_cost);
        $this->assertSame('https://easypost-files.s3.amazonaws.com/return.png', $rma->label_url);
        Http::assertSent(fn ($r) => str_contains($r->url(), '/shipments') && ($r['shipment']['to_address']['street1'] ?? null) === '1 Shop Rd' && ($r['shipment']['from_address']['street1'] ?? null) === '1 Main St');

        $this->actingAs($this->buyer)->get(route('orders.show', $rma->orderItem->order))->assertSee('Print label')->assertSee('taken off your refund');

        $refunded = null;
        $this->mock(RefundService::class)->shouldReceive('refundAmount')->andReturnUsing(function ($o, $amount) use (&$refunded) { $refunded = $amount; });
        app(ReturnService::class)->act($rma->fresh(), 'refund', $this->seller);
        // $100 item back (no original shipping on a changed-mind return), less the $7.25 label.
        $this->assertEqualsWithDelta(100 + (float) $rma->orderItem->tax_amount - 7.25, $refunded, 0.001);
        $this->assertEquals(0, (float) $rma->orderItem->fresh()->return_label_fee);
    }

    public function test_a_store_fault_return_label_is_paid_by_the_store(): void
    {
        $rma = $this->returnFor('Wrong part received');
        $before = (float) $rma->orderItem->seller_payout_amount;
        app(ReturnService::class)->act($rma, 'approve', $this->seller);

        $rma->refresh();
        $item = $rma->orderItem->fresh();
        $this->assertSame('seller', $rma->label_paid_by);
        $this->assertEquals(7.25, (float) $item->return_label_fee);
        $this->assertEqualsWithDelta($before - 7.25, (float) $item->seller_payout_amount, 0.001);

        $refunded = null;
        $this->mock(RefundService::class)->shouldReceive('refundAmount')->andReturnUsing(function ($o, $amount) use (&$refunded) { $refunded = $amount; });
        app(ReturnService::class)->act($rma->fresh(), 'refund', $this->seller);
        // Store's fault: everything back — the item and the original $8 shipping, nothing off for the label.
        $this->assertEqualsWithDelta(100 + 8 + (float) $item->tax_amount + (float) $item->shipping_tax_amount, $refunded, 0.001);
    }

    public function test_if_the_cheapest_carrier_is_down_the_next_cheapest_label_is_bought(): void
    {
        $rma = $this->returnFor('No longer needed', [
            'api.easypost.com/v2/shipments' => Http::response(['id' => 'shp_x', 'rates' => [
                ['id' => 'rate_fedex', 'carrier' => 'FedEx', 'service' => 'SmartPost', 'rate' => '6.00'],
                ['id' => 'rate_usps', 'carrier' => 'USPS', 'service' => 'GroundAdvantage', 'rate' => '7.25'],
            ]]),
            'api.easypost.com/v2/shipments/shp_x/buy' => fn ($request) => $request['rate']['id'] === 'rate_fedex'
                ? Http::response(['error' => ['message' => 'The service is currently unavailable']], 422)
                : Http::response(['tracking_code' => '9400', 'postage_label' => ['label_url' => 'https://x/l.png'], 'selected_rate' => ['carrier' => 'USPS', 'service' => 'GroundAdvantage', 'rate' => '7.25']]),
        ]);
        app(ReturnService::class)->act($rma, 'approve', $this->seller);
        $this->assertSame('https://x/l.png', $rma->fresh()->label_url);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'shp_x/buy') && $r['rate']['id'] === 'rate_fedex');
    }

    public function test_without_easypost_no_label_is_bought_and_the_buyer_ships_it_themselves(): void
    {
        $rma = $this->returnFor('No longer needed');
        config()->set('services.easypost.key', null);
        app(ReturnService::class)->act($rma, 'approve', $this->seller);
        $this->assertNull($rma->fresh()->label_url);
    }
}
