<?php

namespace Tests\Feature\Storefront;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Shop\OrderDetail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The buyer's desktop orders list, order page and printable receipt. */
class OrderPagesTest extends TestCase
{
    use RefreshDatabase;

    private function order(User $buyer, string $status, string $title = 'Order Rotor', array $item = []): Order
    {
        $category = Category::firstOrCreate(['slug' => 'brakes'], ['name' => 'Brakes', 'is_active' => true]);
        $p = Product::create([
            'seller_id' => User::factory()->create()->id, 'category_id' => $category->id, 'title' => $title,
            'slug' => 'p-'.uniqid(), 'price' => 50, 'quantity' => 10, 'status' => 'active',
        ]);
        $order = Order::create([
            'order_number' => 'PM-'.strtoupper(uniqid()), 'buyer_id' => $buyer->id, 'status' => $status === 'placed' ? 'placed' : 'paid',
            'subtotal' => 100, 'shipping_total' => 0, 'discount_total' => 5, 'total' => 95, 'placed_at' => now(),
            'shipping_address' => ['name' => 'Rae Buyer', 'line1' => '1 Main St', 'city' => 'Austin', 'state' => 'TX', 'postal_code' => '78701', 'country' => 'US', 'phone' => '+15125550100'],
            'billing_address' => ['name' => 'Rae Buyer', 'line1' => '1 Main St', 'city' => 'Austin', 'state' => 'TX', 'postal_code' => '78701', 'country' => 'US'],
        ]);
        $order->items()->create($item + [
            'product_id' => $p->id, 'seller_id' => $p->seller_id, 'product_title' => $title, 'unit_price' => 50, 'quantity' => 2,
            'line_total' => 100, 'commission_rate' => 10, 'platform_fee_amount' => 10, 'seller_payout_amount' => 90, 'status' => $status,
        ]);

        return $order;
    }

    public function test_the_order_page_shows_the_full_picture(): void
    {
        $buyer = User::factory()->create();
        $order = $this->order($buyer, 'shipped', 'Shipped Rotor', ['carrier' => 'UPS', 'tracking_number' => '1Z999', 'shipped_at' => now()]);

        $this->actingAs($buyer)->get(route('orders.show', $order))->assertOk()
            ->assertSee('Shipped')->assertSee('Everything is on the way.')
            ->assertSee('Sold and shipped by')->assertSee('Qty 2 × $50.00')
            ->assertSee('1Z999')->assertSee('Confirm delivery')
            ->assertSee('Order summary')->assertSee('Free')->assertSee('−$5.00')->assertSee('$95.00')
            ->assertSee('(512) 555-0100')->assertSee('United States')
            ->assertSee('Buy again')->assertSee(route('orders.receipt', $order));
    }

    public function test_account_counts_only_orders_still_on_their_way(): void
    {
        $buyer = User::factory()->create(['email_verified_at' => now()]);
        $this->order($buyer, 'shipped');
        $this->order($buyer, 'delivered');
        $this->order($buyer, 'payout_released');

        $html = $this->actingAs($buyer)->get(route('dashboard'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/>\s*1\s*<\/p>\s*<p[^>]*>Orders in progress/', $html);
    }

    public function test_account_page_after_login_has_the_phone_account_screen_too(): void
    {
        $buyer = User::factory()->create(['email_verified_at' => now(), 'name' => 'Sam Rivera']);

        $this->actingAs($buyer)->get(route('dashboard'))->assertOk()
            ->assertSee('Hi Sam')                       // desktop
            ->assertSee('Profile &amp; password', false) // phone menu
            ->assertSee('Sign out')
            ->assertSee('pa-has-tabbar', false);         // phone tab bar, not the squeezed desktop header
    }

    public function test_orders_list_only_offers_a_return_while_the_window_is_open(): void
    {
        $buyer = User::factory()->create();
        $this->order($buyer, 'delivered', 'Fresh Rotor', ['delivered_at' => now()->subDays(2)]);
        $this->actingAs($buyer)->get(route('orders.index'))->assertSee('Return or review')->assertDontSee('Write a review');

        $buyer2 = User::factory()->create();
        $this->order($buyer2, 'delivered', 'Old Rotor', ['delivered_at' => now()->subDays(200)]);
        $this->actingAs($buyer2)->get(route('orders.index'))->assertSee('Write a review')->assertDontSee('Return or review');
    }

    public function test_the_receipt_is_for_the_buyer_only(): void
    {
        $buyer = User::factory()->create();
        $order = $this->order($buyer, 'delivered');

        $this->actingAs($buyer)->get(route('orders.receipt', $order))->assertOk()
            ->assertSee('Receipt')->assertSee($order->order_number)->assertSee('Order Rotor')->assertSee('$95.00');
        $this->actingAs(User::factory()->create())->get(route('orders.receipt', $order))->assertForbidden();
    }

    public function test_the_orders_list_filters_and_searches(): void
    {
        $buyer = User::factory()->create();
        $open = $this->order($buyer, 'seller_accepted', 'Packing Caliper');
        $done = $this->order($buyer, 'delivered', 'Arrived Rotor');

        $this->actingAs($buyer)->get(route('orders.index'))->assertOk()
            ->assertSee('Packing Caliper')->assertSee('Arrived Rotor')->assertSee('Preparing to ship');
        $this->get(route('orders.index', ['filter' => 'open']))->assertOk()->assertSee($open->order_number)->assertDontSee($done->order_number);
        $this->get(route('orders.index', ['filter' => 'delivered']))->assertOk()->assertSee($done->order_number)->assertDontSee($open->order_number);
        $this->get(route('orders.index', ['q' => 'caliper']))->assertOk()->assertSee($open->order_number)->assertDontSee($done->order_number);
        $this->get(route('orders.index', ['q' => 'nothing-like-this']))->assertOk()->assertSee('No orders match');
    }

    public function test_the_headline_reads_the_items_not_just_the_order_row(): void
    {
        $buyer = User::factory()->create();
        $this->assertSame('Preparing to ship', OrderDetail::headline($this->order($buyer, 'seller_accepted')->load('items')));
        $this->assertSame('Order confirmed', OrderDetail::headline($this->order($buyer, 'paid')->load('items')));
        $this->assertSame('Awaiting payment', OrderDetail::headline($this->order($buyer, 'placed')->load('items')));
        $this->assertSame('Delivered', OrderDetail::headline($this->order($buyer, 'payout_released')->load('items')));
    }

    public function test_the_confirmation_page_explains_next_steps_and_links_guests_to_tracking(): void
    {
        $buyer = User::factory()->create();
        $order = $this->order($buyer, 'paid');

        $this->actingAs($buyer)->get(route('checkout.confirmation', $order->order_number))->assertOk()
            ->assertSee('Thanks, your order is placed')->assertSee('What happens next')
            ->assertSee('Order summary')->assertSee('−$5.00')->assertSee('Shipping to')
            ->assertSee(route('orders.show', $order));

        // The phone version has the same sections as the app screen.
        $this->actingAs($buyer)->get(route('checkout.confirmation', $order->order_number))
            ->assertSee('<p class="pa-h3">Your items</p>', false)->assertSee('<p class="pa-h3">What happens next</p>', false)->assertSee('<p class="pa-h3 mb-1.5">Summary</p>', false);
        $this->actingAs($buyer)->get(route('orders.index', ['filter' => 'cancelled']))->assertOk()->assertSee('No matching orders');
        $this->actingAs($buyer)->get(route('orders.index', ['filter' => 'open']))->assertOk()->assertSee($order->order_number)->assertSee('In progress');

        $guestOrder = $this->order($buyer, 'paid');
        $guestOrder->update(['buyer_id' => null, 'guest_email' => 'guest@example.com']);
        auth()->logout();
        $this->withSession(['checkout.last_order' => $guestOrder->order_number])
            ->get(route('checkout.confirmation', $guestOrder->order_number))->assertOk()
            ->assertSee('guest@example.com')->assertSee(route('track.form'))->assertDontSee(route('orders.show', $guestOrder));
    }
}
