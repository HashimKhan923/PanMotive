<?php

namespace Tests\Feature\Security;

use App\Enums\OrderStatus;
use App\Models\ApiToken;
use App\Models\Category;
use App\Models\Conversation;
use App\Models\MarketingCampaign;
use App\Models\Message;
use App\Models\Order;
use App\Models\Product;
use App\Models\ReturnRequest;
use App\Models\Review;
use App\Models\SellerProfile;
use App\Models\SocialAccount;
use App\Models\Subscription;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Security audit: one account must never read or change another account's things. Seller B and buyer B
 * try every ID-taking URL with seller A's / buyer A's records; each must be refused (403/404), and the
 * records must be unchanged.
 */
class CrossAccountAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $sellerA;

    private User $sellerB;

    private User $buyerA;

    private User $buyerB;

    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Notification::fake();
        Queue::fake();

        $this->sellerA = $this->seller('Store A');
        $this->sellerB = $this->seller('Store B');
        $this->buyerA = User::factory()->create();
        $this->buyerB = User::factory()->create();

        $cat = Category::create(['name' => 'C', 'slug' => 'c-'.Str::random(4)]);
        $product = Product::create(['seller_id' => $this->sellerA->id, 'category_id' => $cat->id, 'title' => 'A part', 'slug' => 'a-part-'.Str::random(4), 'price' => 100, 'quantity' => 5, 'status' => 'active']);
        $order = Order::create([
            'order_number' => 'PM-SECA'.Str::upper(Str::random(4)), 'buyer_id' => $this->buyerA->id, 'status' => OrderStatus::Paid,
            'subtotal' => 100, 'total' => 100, 'currency' => 'USD', 'stripe_payment_intent_id' => 'pi_a',
            'shipping_address' => ['name' => 'A', 'line1' => '1', 'city' => 'X', 'state' => 'TX', 'postal_code' => '75001', 'country' => 'US'],
            'billing_address' => ['name' => 'A', 'line1' => '1', 'city' => 'X', 'state' => 'TX', 'postal_code' => '75001', 'country' => 'US'],
        ]);
        $item = $order->items()->create([
            'seller_id' => $this->sellerA->id, 'product_id' => $product->id, 'product_title' => 'A part', 'quantity' => 1,
            'unit_price' => 100, 'line_total' => 100, 'commission_rate' => 10, 'platform_fee_amount' => 10, 'seller_payout_amount' => 90,
            'status' => OrderStatus::Delivered, 'delivered_at' => now(),
        ]);
        $return = ReturnRequest::create(['order_item_id' => $item->id, 'user_id' => $this->buyerA->id, 'reason' => 'damaged', 'status' => 'requested']);
        $review = Review::create(['product_id' => $product->id, 'user_id' => $this->buyerA->id, 'rating' => 4, 'body' => 'ok', 'status' => 'published']);
        $campaign = MarketingCampaign::create(['seller_id' => $this->sellerA->id, 'channel' => 'email', 'name' => 'A camp', 'subject' => 'S', 'body' => 'B', 'audience' => [], 'status' => 'draft']);
        $social = SocialAccount::create(['seller_id' => $this->sellerA->id, 'platform' => 'facebook', 'handle' => 'a', 'external_id' => '1', 'access_token' => 'x', 'status' => 'connected']);
        $sub = Subscription::create(['buyer_id' => $this->buyerA->id, 'seller_id' => $this->sellerA->id, 'product_id' => $product->id, 'quantity' => 1, 'interval_days' => 30, 'discount_pct' => 5, 'status' => 'active', 'next_run_at' => now()->addDay()]);
        $conv = Conversation::create(['buyer_id' => $this->buyerA->id, 'seller_id' => $this->sellerA->id, 'product_id' => $product->id, 'subject' => 'Q', 'last_message_at' => now()]);
        Message::create(['conversation_id' => $conv->id, 'sender_id' => $this->buyerA->id, 'body' => 'secret message']);

        $this->ids = compact('product', 'order', 'item', 'return', 'review', 'campaign', 'social', 'sub', 'conv');
    }

    private function seller(string $name): User
    {
        $u = $this->withTwoFactor(User::factory()->create());
        $u->assignRole('seller');
        SellerProfile::create(['user_id' => $u->id, 'business_name' => $name, 'business_type' => 'llc', 'status' => 'approved', 'slug' => Str::slug($name).'-'.Str::random(4)]);

        return $u->fresh();
    }

    private function refused(string $label, $response, array &$problems): void
    {
        $s = $response->getStatusCode();
        if (! in_array($s, [401, 403, 404, 405, 422], true)) {
            $problems[] = "{$label} → {$s}".($s >= 300 && $s < 400 ? ' (redirect to '.$response->headers->get('Location').')' : '');
        }
    }

    public function test_seller_b_cannot_touch_seller_a(): void
    {
        $i = $this->ids;
        $b = $this->sellerB;
        $problems = [];
        $calls = [
            ['get', route('seller.orders.show', $i['item'])],
            ['post', route('seller.orders.accept', $i['item'])],
            ['post', route('seller.orders.cancel', $i['item']), ['reason' => 'out_of_stock']],
            ['post', route('seller.orders.ship', $i['item']), ['carrier' => 'ups', 'tracking_number' => '1Z']],
            ['post', route('seller.orders.note', $i['item']), ['note' => 'x']],
            ['post', route('seller.orders.instant-payout', $i['item'])],
            ['get', route('seller.orders.invoice', $i['order'])],
            ['get', route('seller.fulfilment.label', $i['order'])],
            ['post', route('seller.fulfilment.buy-label', $i['order']), ['shipment_id' => 'x', 'rate_id' => 'y']],
            ['get', route('seller.fulfilment.packing-slip', $i['order'])],
            ['get', route('seller.products.edit', $i['product'])],
            ['post', route('seller.insights.run-sale', $i['product'])],
            ['get', route('seller.social.image', $i['product'])],
            ['post', route('seller.returns.update', $i['return']), ['status' => 'approved']],
            ['post', route('seller.reviews.respond', $i['review']), ['response' => 'hijack']],
            ['get', route('seller.campaigns.design', $i['campaign'])],
            ['get', route('seller.campaigns.export', $i['campaign'])],
            ['get', route('seller.campaigns.preview', $i['campaign'])],
            ['get', route('seller.campaigns.report', $i['campaign'])],
            ['get', route('seller.customers.show', $this->buyerA)],
            ['delete', route('seller.social.disconnect', $i['social'])],
        ];
        foreach ($calls as $c) {
            [$m, $url, $data] = $c + [2 => []];
            $this->app['auth']->forgetGuards();
            \App\Support\SellerContext::clear();
            $this->refused(strtoupper($m).' '.parse_url($url, PHP_URL_PATH), $this->actingAs($b)->{$m}($url, $data), $problems);
        }

        // Nothing of A's changed.
        $this->assertSame(OrderStatus::Delivered, $i['item']->fresh()->status);
        $this->assertSame('requested', $i['return']->fresh()->status);
        $this->assertNull($i['review']->fresh()->seller_response);
        $this->assertNotNull($i['social']->fresh());
        $this->assertSame([], $problems, "Seller B reached seller A's data:\n".implode("\n", $problems));
    }

    public function test_buyer_b_cannot_touch_buyer_a(): void
    {
        $i = $this->ids;
        $problems = [];
        $calls = [
            ['get', route('orders.show', $i['order'])],
            ['get', route('orders.pay', $i['order'])],
            ['post', route('orders.return', $i['item']), ['reason' => 'damaged', 'details' => 'x']],
            ['post', route('orders.claim', $i['item']), ['reason' => 'damaged', 'details' => 'x']],
            ['post', route('orders.confirm-delivery', $i['item'])],
            ['post', route('orders.contact-seller', $i['item']), ['body' => 'hi']],
            ['post', route('orders.return.escalate', $i['return'])],
            ['patch', route('subscriptions.update', $i['sub']), ['action' => 'cancel']],
        ];
        foreach ($calls as $c) {
            [$m, $url, $data] = $c + [2 => []];
            $this->app['auth']->forgetGuards();
            $this->refused(strtoupper($m).' '.parse_url($url, PHP_URL_PATH), $this->actingAs($this->buyerB)->{$m}($url, $data), $problems);
        }
        // Signed out entirely: the same.
        $this->app['auth']->forgetGuards();
        foreach ([route('orders.show', $i['order']), route('orders.pay', $i['order'])] as $url) {
            $r = $this->get($url);
            if ($r->getStatusCode() === 200) {
                $problems[] = "GUEST GET {$url} → 200";
            }
        }

        $this->assertSame('active', $i['sub']->fresh()->status);
        $this->assertSame(0, ReturnRequest::where('order_item_id', $i['item']->id)->where('user_id', $this->buyerB->id)->count());
        $this->assertSame([], $problems, "Buyer B reached buyer A's data:\n".implode("\n", $problems));
    }

    public function test_app_api_buyer_b_cannot_touch_buyer_a(): void
    {
        $i = $this->ids;
        $token = $this->buyerB->createToken('app')->plainTextToken;
        $h = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json', 'X-Device-Id' => 'dev-b-'.Str::random(8)];
        $problems = [];
        $calls = [
            ['getJson', "/api/shop/v1/orders/{$i['order']->order_number}"],
            ['getJson', "/api/shop/v1/orders/{$i['order']->order_number}/status"],
            ['postJson', "/api/shop/v1/orders/{$i['order']->order_number}/pay"],
            ['postJson', "/api/shop/v1/order-items/{$i['item']->id}/return", ['reason' => 'damaged']],
            ['postJson', "/api/shop/v1/order-items/{$i['item']->id}/claim", ['reason' => 'damaged']],
            ['postJson', "/api/shop/v1/order-items/{$i['item']->id}/confirm-delivery"],
            ['postJson', "/api/shop/v1/order-items/{$i['item']->id}/contact-seller", ['body' => 'hi']],
            ['postJson', "/api/shop/v1/returns/{$i['return']->id}/escalate"],
            ['getJson', "/api/shop/v1/messages/{$i['conv']->id}"],
            ['postJson', "/api/shop/v1/messages/{$i['conv']->id}", ['body' => 'hijack']],
            ['patchJson', "/api/shop/v1/subscriptions/{$i['sub']->id}", ['action' => 'cancel']],
        ];
        foreach ($calls as $c) {
            [$m, $url, $data] = $c + [2 => []];
            $this->app['auth']->forgetGuards();
            $r = $this->withHeaders($h)->{$m}($url, $data);
            $this->refused(strtoupper($m).' '.$url, $r, $problems);
            if (str_contains((string) $r->getContent(), 'secret message')) {
                $problems[] = "{$url} leaked buyer A's message";
            }
            $this->flushHeaders();
        }
        $this->assertSame([], $problems, "App buyer B reached buyer A's data:\n".implode("\n", $problems));
    }

    public function test_seller_api_token_b_cannot_touch_seller_a(): void
    {
        $i = $this->ids;
        $plain = ApiToken::issue($this->sellerB, 'B', ['orders:read', 'orders:write', 'products:read', 'products:write'])['plain'];
        $h = ['Authorization' => "Bearer {$plain}", 'Accept' => 'application/json'];
        $problems = [];
        foreach ([
            ['getJson', "/api/v1/orders/{$i['item']->id}"],
            ['postJson', "/api/v1/orders/{$i['item']->id}/accept"],
            ['postJson', "/api/v1/orders/{$i['item']->id}/ship", ['carrier' => 'ups', 'tracking_number' => '1Z']],
            ['getJson', "/api/v1/products/{$i['product']->id}"],
            ['patchJson', "/api/v1/products/{$i['product']->id}", ['price' => 1]],
        ] as $c) {
            [$m, $url, $data] = $c + [2 => []];
            $this->refused(strtoupper($m).' '.$url, $this->withHeaders($h)->{$m}($url, $data), $problems);
            $this->flushHeaders();
        }
        $this->assertEquals(100, (float) $i['product']->fresh()->price);
        $this->assertSame([], $problems, "Seller B's API token reached seller A's data:\n".implode("\n", $problems));
    }
}
