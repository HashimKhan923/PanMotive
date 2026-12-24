<?php

namespace Tests\Feature\Storefront;

use App\Models\Banner;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Product;
use App\Models\SellerProfile;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Subscriptions\SubscriptionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Buyer storefront things that used to confuse or contradict (2026-12-24 review). */
class StorefrontClarityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function product(array $extra = []): Product
    {
        $u = User::factory()->create();
        $u->assignRole('seller');
        SellerProfile::create(['user_id' => $u->id, 'business_name' => 'SC '.uniqid(), 'business_type' => 'llc', 'status' => 'approved', 'slug' => 'sc-'.uniqid()]);

        return Product::create([
            'seller_id' => $u->id,
            'category_id' => Category::create(['name' => 'C'.uniqid(), 'slug' => 'c-'.uniqid()])->id,
            'title' => 'Oil filter '.uniqid(), 'slug' => 'f-'.uniqid(),
            'price' => 40, 'quantity' => 10, 'status' => 'active', 'weight_lbs' => 2,
        ] + $extra);
    }

    public function test_new_listings_do_not_offer_subscribe_and_save_unless_turned_on(): void
    {
        $this->assertFalse((bool) $this->product()->fresh()->subscription_enabled);
    }

    public function test_closed_checkout_is_said_in_the_cart_and_nothing_can_be_bought_around_it(): void
    {
        config(['marketplace.platform.checkout_enabled' => false]);
        $product = $this->product(['subscription_enabled' => true]);
        $buyer = User::factory()->create(['wallet_balance' => 500]);
        $cart = Cart::firstOrCreate(['user_id' => $buyer->id]);
        CartItem::create(['cart_id' => $cart->id, 'product_id' => $product->id, 'quantity' => 1]);

        $this->actingAs($buyer)->get(route('cart.index'))->assertOk()
            ->assertSee('Checkout is closed for now')
            ->assertDontSee('Proceed to checkout');

        // The Subscribe & Save box is not offered on the listing.
        $this->get(route('products.show', $product->slug))->assertOk()->assertDontSee('Subscribe &amp; Save 5%', false);

        // A new subscription or Plus can't be started either (web and app).
        $this->actingAs($buyer)->post(route('subscriptions.store'), ['product_id' => $product->id, 'quantity' => 1, 'interval_days' => 30])
            ->assertRedirect()->assertSessionHas('error');
        $this->assertSame(0, Subscription::count());
        $this->actingAs($buyer)->post(route('plus.join'), ['method' => 'wallet'])->assertRedirect()->assertSessionHas('error');
        $this->assertFalse($buyer->fresh()->isPlusMember());
        $this->actingAs($buyer)->get(route('plus.show'))->assertOk()->assertSee("you can't join yet", false);

        $token = $buyer->createToken('app')->plainTextToken;
        $this->withToken($token)->postJson('/api/shop/v1/subscriptions', ['product_id' => $product->id, 'quantity' => 1, 'interval_days' => 30])
            ->assertStatus(503)->assertJsonPath('code', 'checkout_paused');
        $this->withToken($token)->postJson('/api/shop/v1/plus/join')->assertStatus(503);
    }

    public function test_repeat_orders_wait_while_checkout_is_closed_and_run_when_it_opens(): void
    {
        $product = $this->product(['subscription_enabled' => true]);
        $buyer = User::factory()->create(['wallet_balance' => 500]);
        $sub = app(SubscriptionService::class)->create($buyer, $product, [
            'quantity' => 1, 'interval_days' => 30, 'discount_pct' => 5, 'starts_now' => true,
            'shipping_address' => ['line1' => '1 A St', 'city' => 'X', 'state' => 'CA', 'postal_code' => '90001', 'country' => 'US'],
        ]);

        config(['marketplace.platform.checkout_enabled' => false]);
        $this->assertSame(0, app(SubscriptionService::class)->runDue());
        $this->assertSame(0, (int) $sub->fresh()->orders_count);
        $this->assertFalse($sub->fresh()->next_run_at->isFuture()); // still due

        config(['marketplace.platform.checkout_enabled' => true]);
        $this->assertSame(1, app(SubscriptionService::class)->runDue());
    }

    public function test_sell_links_and_banners_hide_while_seller_signups_are_closed(): void
    {
        $banner = Banner::create([
            'placement' => 'home_mid', 'title' => 'Sell with us', 'style' => 'charcoal', 'is_active' => true,
            'button_label' => 'Start selling', 'button_url' => 'https://sell.panmotive.com/onboarding',
        ]);
        $this->assertNotEmpty(collect(Banner::forHome())->flatten());

        config(['marketplace.platform.seller_signups' => false]);
        $this->assertEmpty(collect(Banner::forHome())->flatten());
        $this->get(route('home'))->assertOk()->assertDontSee('Start selling')->assertDontSee('Sell on Panmotive');
        $this->get(route('about'))->assertOk()->assertSee('New seller sign-ups are closed for now');
        $this->assertNotNull($banner->fresh());
    }

    public function test_plus_page_only_promises_what_plus_gives(): void
    {
        $this->get(route('plus.show'))->assertOk()
            ->assertSee('Panmotive Plus')
            ->assertDontSee('Members-only pricing')
            ->assertDontSee('Priority support')
            ->assertDontSee('Panmotive Membership');
    }

    public function test_plus_switched_off_is_hidden_and_cannot_be_joined_or_renewed(): void
    {
        Banner::create(['placement' => 'below_listings', 'title' => 'Plus', 'style' => 'charcoal', 'is_active' => true, 'button_label' => 'Join Plus', 'button_url' => '/plus']);
        $member = User::factory()->create(['wallet_balance' => 500, 'plus_until' => now()->addHours(2), 'plus_auto_renew' => true]);
        $buyer = User::factory()->create(['wallet_balance' => 500]);
        $this->assertNotEmpty(collect(Banner::forHome())->flatten());

        config(['marketplace.plus.enabled' => false]);

        $this->assertEmpty(collect(Banner::forHome())->flatten());
        $this->get(route('plus.show'))->assertRedirect(route('home'));
        $this->actingAs($buyer)->post(route('plus.join'), ['method' => 'wallet'])->assertRedirect(route('home'));
        $this->assertFalse($buyer->fresh()->isPlusMember());
        $this->actingAs($buyer)->get(route('dashboard'))->assertOk()->assertDontSee('href="'.route('plus.show').'"', false);
        $this->get('/sitemap.xml');
        $this->assertSame(0, app(\App\Services\Membership\MembershipService::class)->renewDue());
        $this->assertEquals(500, (float) $member->fresh()->wallet_balance); // not charged

        $token = $buyer->createToken('app')->plainTextToken;
        $this->withToken($token)->postJson('/api/shop/v1/plus/join')->assertStatus(503)->assertJsonPath('code', 'plus_off');
        $this->withToken($token)->getJson('/api/shop/v1/plus')->assertOk()->assertJsonPath('enabled', false);
    }

    public function test_app_is_told_what_is_switched_off(): void
    {
        $this->getJson('/api/shop/v1/features')->assertOk()
            ->assertJson(['checkout' => true, 'plus' => true, 'guides' => false]);

        config(['marketplace.platform.checkout_enabled' => false, 'marketplace.plus.enabled' => false]);
        $this->getJson('/api/shop/v1/features')->assertOk()->assertJson(['checkout' => false, 'plus' => false]);
        $this->getJson('/api/shop/v1/cart')->assertOk()->assertJsonPath('checkout_open', false);
    }

    public function test_account_loyalty_tile_says_what_the_tier_gives(): void
    {
        $buyer = User::factory()->create(['loyalty_tier' => 'bronze', 'lifetime_spend' => 100]);

        $this->actingAs($buyer)->get(route('dashboard'))->assertOk()
            ->assertSee('1% back')
            ->assertSee('Spend $400 more for Silver');
    }
}
