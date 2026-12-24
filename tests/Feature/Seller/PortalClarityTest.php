<?php

namespace Tests\Feature\Seller;

use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\SellerProfile;
use App\Models\User;
use App\Services\Orders\CheckoutService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Seller portal pages that used to say confusing or contradicting things (2026-12-24 review). */
class PortalClarityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function seller(string $account = 'acct_real123'): User
    {
        $u = User::factory()->create();
        $u->assignRole('seller');
        SellerProfile::create([
            'user_id' => $u->id, 'business_name' => 'Acme '.uniqid(), 'business_type' => 'llc', 'status' => 'approved',
            'stripe_account_id' => $account, 'stripe_onboarding_complete' => true,
        ]);

        return $this->withTwoFactor($u);
    }

    private function sale(User $seller, OrderStatus $status, float $total): void
    {
        $order = Order::create([
            'order_number' => 'PM-'.strtoupper(uniqid()), 'buyer_id' => User::factory()->create()->id,
            'subtotal' => $total, 'total' => $total,
            'shipping_address' => ['line1' => 'x'], 'billing_address' => ['line1' => 'x'], 'status' => $status,
        ]);
        $order->items()->create([
            'seller_id' => $seller->id,
            'product_id' => Product::create([
                'seller_id' => $seller->id, 'category_id' => Category::create(['name' => 'C'.uniqid(), 'slug' => 'c-'.uniqid()])->id,
                'title' => 'Part', 'slug' => 'p-'.uniqid(), 'price' => $total, 'quantity' => 3, 'status' => 'active',
            ])->id,
            'product_title' => 'Part', 'quantity' => 1, 'unit_price' => $total, 'line_total' => $total,
            'commission_rate' => 10, 'platform_fee_amount' => $total / 10, 'seller_payout_amount' => $total * 0.9,
            'status' => $status,
        ]);
    }

    public function test_lifetime_sales_are_never_smaller_than_this_month(): void
    {
        $seller = $this->seller();
        $this->sale($seller, OrderStatus::Paid, 300);        // not delivered yet: still a sale
        $this->sale($seller, OrderStatus::Delivered, 100);
        $this->sale($seller, OrderStatus::Cancelled, 999);   // not a sale

        $this->actingAs($seller)->get(route('seller.dashboard'))->assertOk()
            ->assertSee('$400.00 lifetime')->assertDontSee('$100.00 lifetime');
    }

    public function test_store_settings_only_show_shipping_options_that_do_something(): void
    {
        Livewire::actingAs($this->seller())->test(\App\Livewire\Seller\StoreSettings::class)
            ->assertDontSee('Handling fee')->assertDontSee('Free shipping over')->assertDontSee('Default carrier')
            ->assertSee('Default handling time')->assertSee(route('seller.shipping.index'));
    }

    public function test_a_demo_payout_account_is_called_out_and_can_be_replaced(): void
    {
        $seller = $this->seller('acct_demo_abc123');
        $this->app->instance(\App\Services\Payments\StripeConnectService::class, new class extends \App\Services\Payments\StripeConnectService
        {
            public function __construct() {}

            public function createConnectedAccount(User $user, SellerProfile $profile): string
            {
                return 'acct_new_real';
            }

            public function generateOnboardingLink(string $accountId): string
            {
                return 'https://connect.stripe.com/setup/e/'.$accountId;
            }
        });

        $this->actingAs($seller)->get(route('seller.payouts.index'))->assertOk()
            ->assertSee('Connect your real payout account')->assertDontSee('Payouts are on');
        Livewire::actingAs($seller)->test(\App\Livewire\Seller\StoreSettings::class)
            ->assertSee('demo payout account')
            ->call('connectStripe')->assertRedirect('https://connect.stripe.com/setup/e/acct_new_real');

        $profile = $seller->sellerProfile->fresh();
        $this->assertSame('acct_new_real', $profile->stripe_account_id);
        $this->assertFalse($profile->stripe_onboarding_complete);

        // The payout setup page (where the Payouts warning sends everyone) offers the connect step too.
        $profile->update(['stripe_account_id' => 'acct_demo_abc123', 'stripe_onboarding_complete' => true, 'setup_step' => 3]);
        Livewire::actingAs($seller->fresh())->test(\App\Livewire\Seller\OnboardingWizard::class)->assertSet('step', 3)
            ->call('connectStripe')->assertRedirect('https://connect.stripe.com/setup/e/acct_new_real');
    }

    public function test_approved_stores_skip_the_under_review_page_and_the_help_gets_payout_timing_right(): void
    {
        $seller = $this->seller();
        $this->actingAs($seller)->get(route('seller.onboarding.pending'))->assertRedirect(route('seller.dashboard'));

        Livewire::actingAs($seller)->test(\App\Livewire\Seller\Support::class)
            ->assertSee(config('marketplace.auto_confirm_delivery_days').' days after shipping')
            ->assertDontSee('days after delivery if');
    }

    public function test_health_pages_point_at_each_other_and_no_ratings_is_not_a_red_zero(): void
    {
        $seller = $this->seller();
        $this->actingAs($seller)->get(route('seller.scorecard.index'))->assertOk()->assertSee('No ratings yet');
        Livewire::actingAs($seller)->test(\App\Livewire\Seller\AccountHealth::class)
            ->assertSee(route('seller.scorecard.index'));
    }

    public function test_checkout_needs_a_real_us_state(): void
    {
        $address = fn (string $state) => ['name' => 'A B', 'line1' => '1 Main St', 'city' => 'Austin', 'state' => $state,
            'postal_code' => '78701', 'phone' => '(512) 555-0100'];

        foreach (['TX', 'tx', 'Texas', 'new york', 'DC', 'PR'] as $ok) {
            $this->assertFalse(Validator::make($address($ok), CheckoutService::addressRules(false))->fails(), $ok);
        }
        foreach (['38', 'Punjab', 'XX'] as $bad) {
            $v = Validator::make($address($bad), CheckoutService::addressRules(false));
            $this->assertTrue($v->fails(), $bad);
            $this->assertSame('Enter a US state, like TX or Texas.', $v->errors()->first('state'));
        }
    }

    public function test_the_offsite_ads_menu_item_hides_while_the_program_is_off(): void
    {
        $seller = $this->seller();
        config(['marketplace.offsite_ads.enabled' => true]);
        $this->actingAs($seller)->get(route('seller.dashboard'))->assertSee(route('seller.offsite-ads.index'));
        config(['marketplace.offsite_ads.enabled' => false]);
        $this->actingAs($seller)->get(route('seller.dashboard'))->assertDontSee(route('seller.offsite-ads.index'));
    }
}
