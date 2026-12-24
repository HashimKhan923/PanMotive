<?php

namespace Tests\Feature\Orders;

use App\Enums\OrderStatus;
use App\Jobs\ReleaseSellerPayout;
use App\Jobs\StartTracking;
use App\Models\AdminAlert;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\SellerProfile;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Tracking numbers sellers type in themselves are followed through EasyPost, like Panmotive labels. */
class SellerTrackingTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->seed(RoleSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        config(['services.easypost.key' => 'EZTK_test', 'services.easypost.webhook_secret' => 'the-secret']);
        $this->seller = User::factory()->create();
        $this->seller->assignRole('seller');
        SellerProfile::create(['user_id' => $this->seller->id, 'business_name' => 'Shop', 'business_type' => 'llc', 'status' => 'approved', 'slug' => 's-'.uniqid()]);
        $this->seller = $this->withTwoFactor($this->seller);
    }

    private function item(OrderStatus $status = OrderStatus::SellerAccepted, array $extra = []): OrderItem
    {
        $order = Order::create([
            'order_number' => 'PM-'.strtoupper(uniqid()), 'buyer_id' => User::factory()->create()->id,
            'subtotal' => 50, 'total' => 50, 'status' => OrderStatus::Paid,
            'shipping_address' => ['name' => 'Jo', 'line1' => '1 Main', 'city' => 'Austin', 'state' => 'TX', 'postal_code' => '78701', 'country' => 'US'],
            'billing_address' => ['line1' => 'x'],
        ]);
        $product = Product::create(['seller_id' => $this->seller->id, 'category_id' => Category::create(['name' => 'C'.uniqid(), 'slug' => 'c-'.uniqid()])->id,
            'title' => 'Rotor', 'slug' => 'r-'.uniqid(), 'price' => 50, 'quantity' => 5, 'status' => 'active']);

        return $order->items()->create($extra + [
            'seller_id' => $this->seller->id, 'product_id' => $product->id, 'product_title' => 'Rotor',
            'quantity' => 1, 'unit_price' => 50, 'line_total' => 50, 'commission_rate' => 10,
            'platform_fee_amount' => 5, 'seller_payout_amount' => 45, 'status' => $status,
        ]);
    }

    public function test_typing_a_tracking_number_starts_following_the_parcel(): void
    {
        Queue::fake();
        $item = $this->item();
        $this->actingAs($this->seller)->post(route('seller.orders.ship', $item), ['carrier' => 'FedEx', 'tracking_number' => '7712'])->assertRedirect();
        Queue::assertPushed(StartTracking::class, fn ($job) => $job->orderItemIds === [$item->id]);
    }

    public function test_the_tracker_is_made_with_the_right_carrier_and_remembered(): void
    {
        Queue::fake([ReleaseSellerPayout::class]);
        Http::fake(['api.easypost.com/v2/trackers' => Http::response(['id' => 'trk_1', 'tracking_code' => '7712', 'status' => 'in_transit'])]);
        $item = $this->item(OrderStatus::Shipped, ['carrier' => 'FedEx', 'tracking_number' => '7712']);

        (new StartTracking([$item->id]))->handle(app(\App\Services\Fulfilment\TrackingUpdater::class));

        Http::assertSent(fn ($r) => $r['tracker']['carrier'] === 'FedEx' && $r['tracker']['tracking_code'] === '7712');
        $this->assertSame('trk_1', $item->fresh()->tracker_id);
        $this->assertSame(OrderStatus::Shipped, $item->fresh()->status);
    }

    public function test_tracking_added_after_delivery_marks_it_delivered_straight_away(): void
    {
        Queue::fake([ReleaseSellerPayout::class]);
        Http::fake(['api.easypost.com/v2/trackers' => Http::response(['id' => 'trk_2', 'tracking_code' => '9400', 'status' => 'delivered',
            'carrier_detail' => ['destination_location' => 'AUSTIN TX, 78701']])]);
        $item = $this->item(OrderStatus::Shipped, ['carrier' => 'USPS', 'tracking_number' => '9400']);

        (new StartTracking([$item->id]))->handle(app(\App\Services\Fulfilment\TrackingUpdater::class));

        $this->assertSame(OrderStatus::Delivered, $item->fresh()->status);
        Queue::assertPushed(ReleaseSellerPayout::class);
    }

    public function test_a_parcel_delivered_to_another_zip_is_not_this_order(): void
    {
        Queue::fake([ReleaseSellerPayout::class]);
        $item = $this->item(OrderStatus::Shipped, ['carrier' => 'UPS', 'tracking_number' => '1Z55']);
        $body = json_encode(['description' => 'tracker.updated', 'result' => ['tracking_code' => '1Z55', 'status' => 'delivered',
            'carrier_detail' => ['destination_location' => 'MIAMI FL, 33101']]]);
        $this->call('POST', route('webhooks.easypost'), [], [], [], ['CONTENT_TYPE' => 'application/json',
            'HTTP_X_HMAC_SIGNATURE' => 'hmac-sha256-hex='.hash_hmac('sha256', $body, 'the-secret')], $body)->assertOk();

        $this->assertSame(OrderStatus::Shipped, $item->fresh()->status);
        Queue::assertNotPushed(ReleaseSellerPayout::class);
        $this->assertSame(1, AdminAlert::where('type', 'tracking_wrong_address')->count());
    }

    public function test_a_tracking_number_the_carrier_doesnt_know_alerts_staff(): void
    {
        Http::fake(['api.easypost.com/v2/trackers' => Http::response(['error' => ['message' => 'Invalid tracking number']], 422)]);
        $item = $this->item(OrderStatus::Shipped, ['carrier' => 'DHL', 'tracking_number' => 'nope']);

        (new StartTracking([$item->id]))->handle(app(\App\Services\Fulfilment\TrackingUpdater::class));

        $this->assertNull($item->fresh()->tracker_id);
        $this->assertSame(1, AdminAlert::where('type', 'tracking_not_started')->count());
    }

    public function test_without_easypost_nothing_is_sent(): void
    {
        config(['services.easypost.key' => null]);
        Http::fake();
        $item = $this->item(OrderStatus::Shipped, ['carrier' => 'UPS', 'tracking_number' => '1Z']);
        (new StartTracking([$item->id]))->handle(app(\App\Services\Fulfilment\TrackingUpdater::class));
        Http::assertNothingSent();
    }
}
