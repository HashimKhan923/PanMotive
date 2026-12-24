<?php

namespace Tests\Feature\Storefront;

use App\Livewire\Storefront\BuyerMessages;
use App\Models\Category;
use App\Models\Conversation;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockAlert;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** The phone layout copies the app: Home, Search and Account tab screens plus the floating tab bar. */
class PhoneLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_renders_the_app_home_and_tab_bar(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('pa-heroblock', false)
            ->assertSee('pa-tabbar', false)
            ->assertSee('Shop by category');
    }

    public function test_search_tab_lists_categories_and_redirects_queries(): void
    {
        $this->get('/search')->assertOk()->assertSee('Shop by category')->assertSee('Find by VIN');
        $this->get('/search?q=brake')->assertRedirect(route('products.index', ['q' => 'brake']));
    }

    public function test_account_tab_for_guests_and_members(): void
    {
        $this->get('/account')->assertOk()->assertSee('Sign in for the full Panmotive');

        $user = User::factory()->create(['name' => 'Rae Buyer']);
        $this->actingAs($user)->get('/account')->assertOk()->assertSee('Rae Buyer')->assertSee('Sign out');
    }

    public function test_inner_pages_get_the_back_bar_not_the_tab_bar(): void
    {
        $this->get(route('track.form'))->assertOk()->assertSee('pa-backbar', false)->assertDontSee('pa-tabbar-wrap', false);
    }
    private function product(array $overrides = []): Product
    {
        $category = Category::firstOrCreate(['slug' => 'brakes'], ['name' => 'Brakes', 'is_active' => true]);

        return Product::create(array_merge([
            'seller_id' => User::factory()->create()->id,
            'category_id' => $category->id,
            'title' => 'Phone Test Rotor',
            'slug' => 'phone-test-rotor-'.uniqid(),
            'price' => 100,
            'quantity' => 10,
            'status' => 'active',
        ], $overrides));
    }

    public function test_deals_and_shop_render_the_app_grid(): void
    {
        $this->product(['sale_price' => 80, 'title' => 'Deal Rotor']);

        $this->get('/deals')->assertOk()->assertSee('LIVE DEALS')->assertSee('data-pa-grid', false)->assertSee('Deal Rotor');
        $this->get('/shop?category=brakes')->assertOk()->assertSee('data-pa-grid', false)->assertSee('Filters')->assertSee('Deal Rotor');
    }

    public function test_cart_renders_the_app_cart(): void
    {
        $p = $this->product(['title' => 'Cart Rotor']);
        $this->postJson('/cart/add', ['product_id' => $p->id, 'quantity' => 2])->assertOk()->assertJson(['count' => 2]);

        $this->get('/cart')->assertOk()->assertSee('Estimated total')->assertSee('Save for later')->assertSee('Cart Rotor');
    }

    public function test_product_page_renders_the_app_screen_and_stock_alert_toggles(): void
    {
        $p = $this->product(['title' => 'Sold Out Rotor', 'quantity' => 0]);

        $this->get(route('products.show', $p->slug))->assertOk()->assertSee('pa-buybar', false)->assertSee('Does it fit your vehicle?');

        $this->postJson("/products/{$p->id}/stock-alert")->assertUnauthorized();
        $user = User::factory()->create();
        $this->actingAs($user)->postJson("/products/{$p->id}/stock-alert")->assertOk()->assertJson(['stock_alert' => true]);
        $this->assertTrue(StockAlert::where('user_id', $user->id)->where('product_id', $p->id)->exists());
        $this->actingAs($user)->postJson("/products/{$p->id}/stock-alert")->assertOk()->assertJson(['stock_alert' => false]);
    }

    private function orderFor(User $buyer, string $status = 'delivered'): Order
    {
        $p = $this->product(['title' => 'Order Rotor']);
        $order = Order::create([
            'order_number' => 'PM-'.strtoupper(uniqid()), 'buyer_id' => $buyer->id, 'status' => $status,
            'subtotal' => 100, 'shipping_total' => 10, 'total' => 110, 'placed_at' => now(),
            'shipping_address' => ['name' => 'Rae Buyer', 'line1' => '1 Main St', 'city' => 'Austin', 'state' => 'TX', 'postal_code' => '78701'],
            'billing_address' => ['name' => 'Rae Buyer', 'line1' => '1 Main St', 'city' => 'Austin', 'state' => 'TX', 'postal_code' => '78701'],
        ]);
        $order->items()->create([
            'product_id' => $p->id, 'seller_id' => $p->seller_id, 'product_title' => $p->title, 'unit_price' => 100, 'quantity' => 1,
            'line_total' => 100, 'commission_rate' => 10, 'platform_fee_amount' => 10, 'seller_payout_amount' => 90, 'status' => $status, 'delivered_at' => now(),
        ]);

        return $order;
    }

    public function test_checkout_renders_the_app_checkout_and_reprices_by_state_and_coupon(): void
    {
        $p = $this->product(['title' => 'Checkout Rotor']);
        $this->postJson('/cart/add', ['product_id' => $p->id, 'quantity' => 1])->assertOk();

        $this->get(route('checkout.index'))->assertOk()->assertSee('pa-paybar', false)->assertSee('Checking out as a guest')->assertSee('d.groups', false)->assertSee(route('cart.index'), false);
        $this->getJson(route('checkout.quote', ['state' => 'TX']))->assertOk()->assertJson(['count' => 1, 'subtotal' => 100]);
        $this->postJson(route('checkout.apply-coupon'), ['code' => 'NOPE'])->assertStatus(422)->assertJsonStructure(['message']);

        Coupon::create(['code' => 'TEN', 'type' => 'fixed', 'value' => 10, 'is_active' => true]);
        $this->postJson(route('checkout.apply-coupon'), ['code' => 'ten'])->assertOk()->assertJson(['code' => 'TEN', 'discount' => 10]);
        $this->getJson(route('checkout.quote'))->assertOk()->assertJson(['coupon_discount' => 10]);
        $this->deleteJson(route('checkout.remove-coupon'))->assertOk();
        $this->getJson(route('checkout.quote'))->assertOk()->assertJson(['coupon_discount' => 0]);
    }

    public function test_orders_list_and_order_page_render_the_app_screens(): void
    {
        $buyer = User::factory()->create();
        $this->actingAs($buyer)->get(route('orders.index'))->assertOk()->assertSee('No orders yet');

        $order = $this->orderFor($buyer);
        $this->get(route('orders.index'))->assertOk()->assertSee('pa-seg', false)->assertSee($order->order_number);
        $this->get(route('orders.show', $order))->assertOk()->assertSee('pa-otrack', false)->assertSee('Request a return')->assertSee('Buyer-protection claim');
        $this->get(route('checkout.confirmation', $order->order_number))->assertOk()->assertSee('Order placed!')->assertSee('Track this order');

        $unpaid = $this->orderFor($buyer, 'placed');
        $this->get(route('orders.show', $unpaid))->assertOk()->assertSee("This order hasn't been paid yet.", false);
        $this->actingAs(User::factory()->create())->get(route('orders.show', $order))->assertForbidden();
    }

    public function test_saved_parts_show_price_drops(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('wishlist.index'))->assertOk()->assertSee('Nothing saved yet');

        $p = $this->product(['title' => 'Saved Rotor']);
        $this->postJson('/wishlist/toggle', ['product_id' => $p->id])->assertOk();
        $p->update(['price' => 75]);
        $this->get(route('wishlist.index'))->assertOk()->assertSee('Saved Rotor')->assertSee('$25.00 since saved');
    }

    public function test_messages_open_and_close_a_thread_for_its_buyer_only(): void
    {
        $buyer = User::factory()->create();
        $this->actingAs($buyer)->get(route('messages.index'))->assertOk()->assertSee('No messages yet');

        $c = Conversation::create(['buyer_id' => $buyer->id, 'seller_id' => User::factory()->create()->id, 'subject' => 'Rotor', 'last_message_at' => now()]);
        Livewire::test(BuyerMessages::class)->call('open', $c->id)->assertSee('pa-thread', false)
            ->set('body', 'Does it ship today?')->call('reply')->assertHasNoErrors()->assertSee('Does it ship today?')
            // desktop: list preview marks your own last message, the thread has day separators
            ->assertSee('You: Does it ship today?')->assertSee('Today')
            ->call('closeThread')->assertSet('activeId', null)->assertDontSee('pa-composer', false);

        $this->actingAs(User::factory()->create())->get(route('messages.index', ['c' => $c->id]))->assertNotFound();
    }

    public function test_sign_in_returns_to_checkout_but_never_to_another_site(): void
    {
        $this->get(route('login', ['redirect' => route('checkout.index')]))->assertSessionHas('url.intended', route('checkout.index'));
        $this->flushSession();
        $this->get(route('login', ['redirect' => 'https://evil.example/x']))->assertSessionMissing('url.intended');
    }

    public function test_garage_screen_and_setting_the_vehicle(): void
    {
        $this->get(route('find-parts'))->assertOk()->assertSee('paGarage', false)->assertSee('Add a vehicle');

        $make = \App\Models\VehicleMake::create(['name' => 'Honda', 'slug' => 'honda']);
        $model = \App\Models\VehicleModel::create(['vehicle_make_id' => $make->id, 'name' => 'Civic', 'slug' => 'civic']);
        $vehicle = \App\Models\Vehicle::create(['vehicle_make_id' => $make->id, 'vehicle_model_id' => $model->id, 'year' => 2019]);

        $this->postJson(route('garage.set'), ['vehicle_id' => $vehicle->id])->assertOk()->assertJsonPath('vehicle.id', $vehicle->id);
        $this->assertSame($vehicle->id, app(\App\Services\GarageService::class)->vehicleId());
        $this->get(route('find-parts'))->assertOk()->assertSee($vehicle->label());
        $this->postJson(route('garage.set'), ['vehicle_id' => null])->assertOk()->assertJson(['vehicle' => null]);
        $this->postJson(route('garage.set'), ['vehicle_id' => 999999])->assertNotFound();
    }

    public function test_store_screen_lists_parts_and_follow_works(): void
    {
        $p = $this->product(['title' => 'Store Rotor']);
        $profile = \App\Models\SellerProfile::create(['user_id' => $p->seller_id, 'business_name' => 'Rotor Shop', 'slug' => 'rotor-shop', 'status' => 'approved', 'business_type' => 'llc']);

        $this->get(route('sellers.show', $profile))->assertOk()->assertSee('pa-sbanner', false)->assertSee('Store Rotor')->assertSee('0 followers');
        $this->get(route('sellers.show', [$profile, 'q' => 'nothing-like-this']))->assertOk()->assertSee('Nothing matches');

        $this->postJson(route('sellers.follow', $profile))->assertUnauthorized();
        $fan = User::factory()->create();
        $this->actingAs($fan)->postJson(route('sellers.follow', $profile))->assertOk()->assertJson(['following' => true, 'followers' => 1]);
        $this->actingAs($fan)->postJson(route('sellers.follow', $profile))->assertOk()->assertJson(['following' => false, 'followers' => 0]);
        $this->actingAs($profile->user)->postJson(route('sellers.follow', $profile))->assertStatus(422);
    }

    public function test_wallet_plus_and_subscriptions_render_the_app_screens(): void
    {
        $buyer = User::factory()->create(['wallet_balance' => 12.5]);
        $this->actingAs($buyer)->get(route('wallet.index'))->assertOk()
            ->assertSee('pa-wcard', false)->assertSee('Invite a friend')->assertSee('Cashback from delivered orders shows up here.');

        $this->get(route('plus.show'))->assertOk()->assertSee('pa-phero', false)->assertSee('Extra cashback on every order.')->assertSee('/year');
        auth()->logout();
        $this->get(route('plus.show'))->assertOk()->assertSee('Sign in to join');

        $this->actingAs($buyer)->get(route('subscriptions.index'))->assertOk()->assertSee('No subscriptions');
        $p = $this->product(['title' => 'Cabin Filter']);
        $sub = \App\Models\Subscription::create([
            'buyer_id' => $buyer->id, 'seller_id' => $p->seller_id, 'product_id' => $p->id, 'quantity' => 2,
            'interval_days' => 60, 'discount_pct' => 10, 'status' => 'active', 'next_run_at' => now()->addDays(5),
        ]);
        $this->get(route('subscriptions.index'))->assertOk()->assertSee('pa-sub', false)->assertSee('Cabin Filter')
            ->assertSee('2 × every 2 months · 10% off', false)->assertSee('Add a delivery address')->assertSee('Skip next');
        $this->patch(route('subscriptions.update', $sub), ['action' => 'pause'])->assertRedirect();
        $this->assertSame('paused', $sub->fresh()->status);
    }

    public function test_track_finds_an_order_read_only_for_guests(): void
    {
        $buyer = User::factory()->create();
        $order = $this->orderFor($buyer);
        $this->get(route('track.form'))->assertOk()->assertSee('Find my order')->assertSee('Track an order');

        $this->post(route('track.lookup'), ['order_number' => $order->order_number, 'email' => 'nobody@example.com'])
            ->assertSessionHasErrors('order_number');

        $this->post(route('track.lookup'), ['order_number' => $order->order_number, 'email' => $buyer->email])->assertOk()
            ->assertSee('pa-otrack', false)->assertSee('Order Rotor')->assertDontSee('Request a return')->assertDontSee('Buyer-protection claim');

        $this->actingAs($buyer)->post(route('track.lookup'), ['order_number' => $order->order_number, 'email' => $buyer->email])->assertOk()
            ->assertSee('Request a return');
    }

    public function test_compare_guides_and_fit_guarantee_render_the_app_screens(): void
    {
        $this->get(route('compare.index'))->assertOk()->assertSee('Nothing to compare yet');
        $p = $this->product(['title' => 'Compare Rotor', 'part_number' => 'CR-77']);
        $this->withSession(['compare' => [$p->id]])->get(route('compare.index'))->assertOk()
            ->assertSee('pa-cmp-col', false)->assertSee('Compare Rotor')->assertSee('CR-77')->assertSee('Fits your vehicle');

        $this->get(route('fit-guarantee'))->assertOk()->assertSee('Panmotive Fit Guarantee')->assertSee('Add your vehicle')->assertSee('When it doesn');

        $this->get(route('guides.index'))->assertOk()->assertSee('No guides yet');
        \App\Models\Guide::create(['title' => 'Pick brake pads', 'slug' => 'pick-brake-pads', 'excerpt' => 'Ceramic or not?', 'status' => 'published', 'published_at' => now()->subDay(),
            'body' => '<h2>Ceramic</h2><p>Quiet.</p><h2>Semi-metallic</h2><p>Bite.</p>']);
        $this->get(route('guides.index'))->assertOk()->assertSee('Pick brake pads')->assertSee('min read');
        $this->get(route('guides.show', 'pick-brake-pads'))->assertOk()->assertSee('pa-guide', false)->assertSee('In this guide')->assertSee('aria-label="Share"', false);
    }

    public function test_help_page_is_the_app_help_chat(): void
    {
        $this->mock(\App\Services\Support\SupportAssistant::class, function ($m) {
            $m->shouldReceive('wantsPerson')->andReturn(false);
            $m->shouldReceive('reply')->andReturn('Returns are easy.');
        });
        $this->get(route('help'))->assertOk()->assertSee('pa-help', false)->assertSee('Where is my order?')->assertDontSee('Open support chat');

        Livewire::test(\App\Livewire\Storefront\SupportChat::class, ['page' => true])
            ->call('ask', 1)->assertSee('How do returns work?')->assertSee('Returns are easy.')
            ->call('ask', 99)->call('askForPerson')->assertSee('Send to support');
    }

    public function test_sign_in_create_account_and_reset_are_the_app_screens(): void
    {
        $this->get(route('login'))->assertOk()->assertSee('pa-tabs2', false)->assertSee('Welcome back')->assertSee('Forgot password?');
        $this->get(route('register'))->assertOk()->assertSee('Create your account')->assertSee('Full name');
        $this->get(route('password.request'))->assertOk()->assertSee('Reset your password')->assertSee('Back to sign in');

        // One password box on phones: the confirmation is filled from it, and sign-up returns to checkout.
        $this->get(route('register', ['redirect' => route('checkout.index')]));
        \Livewire\Volt\Volt::test('pages.auth.register')
            ->set('name', 'Rae Buyer')->set('email', 'rae@example.com')->set('password', 'Secret-pass-123')->set('password_confirmation', 'Secret-pass-123')
            ->call('register')->assertRedirect(route('checkout.index'));
        $this->assertAuthenticated();
    }

    public function test_profile_preferences_affiliates_and_delete_account(): void
    {
        $buyer = User::factory()->create(['name' => 'Rae Buyer', 'password' => bcrypt('old-password-1')]);
        $this->actingAs($buyer)->get(route('profile'))->assertOk()->assertSee('Your details')->assertSee('Change password')->assertSee('Profile Information');

        Livewire::test(\App\Livewire\Storefront\PhoneProfile::class)
            ->set('name', 'Rae B')->set('phone', '512 555 0100')->call('saveProfile')->assertHasNoErrors()
            ->set('current_password', 'wrong')->set('password', 'New-password-22')->call('savePassword')->assertHasErrors('current_password')
            ->set('current_password', 'old-password-1')->set('password', 'New-password-22')->call('savePassword')->assertHasNoErrors();
        $this->assertSame('Rae B', $buyer->fresh()->name);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('New-password-22', $buyer->fresh()->password));

        $this->get(route('marketing.preferences'))->assertOk()->assertSee('pa-switchrow', false)->assertSee('Emails from stores')->assertSee('Text messages');
        $this->get(route('affiliate.dashboard'))->assertOk()->assertSee('No affiliate programs yet');

        $this->get(route('account.delete'))->assertOk()->assertSee('Delete my account')->assertSee('Wallet credit is lost.');
        Livewire::test(\App\Livewire\Storefront\PhoneDeleteAccount::class)->set('password', 'nope')->call('delete')->assertHasErrors('password');
        $this->assertNotSoftDeleted($buyer);
        Livewire::test(\App\Livewire\Storefront\PhoneDeleteAccount::class)->set('password', 'New-password-22')->call('delete')->assertRedirect('/');
        $this->assertSoftDeleted($buyer);
    }

    public function test_profile_and_text_message_phones_are_us_only(): void
    {
        $buyer = User::factory()->create(['phone' => '+15125550100']);
        $this->actingAs($buyer);

        Livewire::test(\App\Livewire\Storefront\PhoneProfile::class)->assertSet('phone', '(512) 555-0100')
            ->set('phone', '+923410225636')->call('saveProfile')->assertHasErrors(['phone'])
            ->set('phone', '(214) 555-0199')->call('saveProfile')->assertHasNoErrors();
        $this->assertSame('+12145550199', $buyer->fresh()->phone);
        Livewire::test(\App\Livewire\Storefront\PhoneProfile::class)->set('phone', '')->call('saveProfile')->assertHasNoErrors();
        $this->assertNull($buyer->fresh()->phone);

        Livewire::test(\App\Livewire\Storefront\MarketingPreferences::class)
            ->set('phone', '+44 20 7946 0958')->call('toggleSms')->assertHasErrors(['phone'])
            ->set('phone', '512 555 0100')->call('toggleSms')->assertHasNoErrors();
        $this->assertSame('+15125550100', $buyer->fresh()->phone);
        $this->assertNotNull($buyer->fresh()->sms_opt_in_at);

        // The app's profile screen: a real app token, like the phone sends.
        auth()->forgetGuards();
        $app = ['Authorization' => 'Bearer '.$buyer->createToken('test app')->plainTextToken, 'Accept' => 'application/json'];
        $this->withHeaders($app)->patchJson('/api/shop/v1/me', ['phone' => '+923410225636'])->assertStatus(422)->assertJsonValidationErrors('phone');
        $this->withHeaders($app)->patchJson('/api/shop/v1/me', ['phone' => '(425) 623-4651'])->assertOk();
        $this->assertSame('+14256234651', $buyer->fresh()->phone);
    }
}
