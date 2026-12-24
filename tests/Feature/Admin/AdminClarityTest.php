<?php

namespace Tests\Feature\Admin;

use App\Models\Category;
use App\Models\Product;
use App\Models\Question;
use App\Models\SellerProfile;
use App\Models\SeoTask;
use App\Models\User;
use App\Services\Seo\WeeklyTodo;
use Database\Seeders\AdminPermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Admin pages that used to say confusing or out-of-date things (2026-12-24 review). */
class AdminClarityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(AdminPermissionSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function admin(): User
    {
        $u = User::factory()->create();
        $u->assignRole('super_admin');

        return $this->withTwoFactor($u);
    }

    public function test_the_overview_says_what_is_switched_off(): void
    {
        config(['services.stripe.secret' => 'sk_test_x', 'marketplace.platform.checkout_enabled' => false, 'marketplace.offsite_ads.enabled' => false]);
        $this->actingAs($this->admin())->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Switched off right now')->assertSee('Checkout is closed', false)
            ->assertSee('Offsite Ads is off.')->assertSee('Stripe is in test mode');

        config(['services.stripe.secret' => 'sk_live_x', 'marketplace.platform.checkout_enabled' => true, 'marketplace.offsite_ads.enabled' => true,
            'marketplace.platform.seller_signups' => true, 'marketplace.platform.supply_network' => true, 'marketplace.platform.maintenance' => false]);
        $this->actingAs($this->admin())->get(route('admin.dashboard'))->assertOk()->assertDontSee('Switched off right now');
    }

    public function test_launch_checklist_covers_test_mode_closed_checkout_and_demo_accounts(): void
    {
        config(['services.stripe.secret' => 'sk_test_x', 'marketplace.platform.checkout_enabled' => false]);
        $demo = User::factory()->create(['email' => 'seller9@panmotive.test']);
        SellerProfile::create(['user_id' => $demo->id, 'business_name' => 'Demo', 'business_type' => 'llc', 'status' => 'approved',
            'slug' => 'demo-'.Str::random(5), 'stripe_account_id' => 'acct_demo_1', 'stripe_onboarding_complete' => true]);

        $this->actingAs($this->admin())->get(route('admin.system.index'))->assertOk()
            ->assertSee('Live Stripe keys')->assertSee('Checkout open')
            ->assertSee('1 account still use made-up @panmotive.test emails', false)
            ->assertSee('1 store have a demo payout account', false)
            ->assertSee('Emails leave the server');
    }

    public function test_sellers_list_does_not_call_a_store_without_a_real_payout_account_connected(): void
    {
        foreach (['Nopay Store' => null, 'Demo Pay Store' => 'acct_demo_9', 'Real Pay Store' => 'acct_real9'] as $name => $acct) {
            SellerProfile::create(['user_id' => User::factory()->create()->id, 'business_name' => $name, 'business_type' => 'llc', 'status' => 'approved',
                'slug' => Str::slug($name).'-'.Str::random(4), 'stripe_account_id' => $acct, 'setup_step' => 3]);
        }

        $html = $this->actingAs($this->admin())->get(route('admin.sellers.index'))->assertOk()->getContent();
        $this->assertSame(2, substr_count($html, 'No payout account yet'));
        $this->assertSame(1, substr_count($html, 'Payouts connected</td>') + substr_count(preg_replace('/\s+/', ' ', $html), 'Payouts connected </td>'));
    }

    public function test_a_question_on_a_deleted_listing_says_so(): void
    {
        $seller = User::factory()->create();
        $p = Product::create(['seller_id' => $seller->id, 'category_id' => Category::create(['name' => 'C', 'slug' => 'c-'.Str::random(4)])->id,
            'title' => 'Gone part', 'slug' => 'gone-'.Str::random(4), 'price' => 10, 'quantity' => 1, 'status' => 'active']);
        Question::create(['product_id' => $p->id, 'author_name' => 'Sam', 'body' => 'Does it fit?', 'status' => 'published']);
        $p->delete();

        $this->actingAs($this->admin())->get(route('admin.questions.index', ['status' => 'all']))->assertOk()
            ->assertSee('a deleted listing');
    }

    public function test_pages_list_says_the_legal_pages_are_built_in(): void
    {
        $this->actingAs($this->admin())->get(route('admin.pages.index'))->assertOk()
            ->assertSee('already built into the site')->assertDontSee('Before launch you will need');
    }

    public function test_the_maintenance_seo_job_finishes_itself_once_maintenance_is_off(): void
    {
        config(['marketplace.platform.maintenance' => false]);
        SeoTask::create(['week' => WeeklyTodo::week(), 'key' => 'health:maintenance', 'kind' => 'health',
            'title' => 'Fix: the shop is closed for maintenance (1)', 'priority' => 900]);

        $task = app(WeeklyTodo::class)->current()->firstWhere('key', 'health:maintenance');
        $this->assertNotNull($task->done_at);
    }
}
