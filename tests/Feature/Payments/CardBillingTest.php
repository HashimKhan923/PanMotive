<?php

namespace Tests\Feature\Payments;

use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\MembershipPayment;
use App\Models\Order;
use App\Models\Product;
use App\Models\SellerProfile;
use App\Models\User;
use App\Services\Membership\MembershipService;
use App\Services\Payments\SavedCardService;
use App\Services\Subscriptions\SubscriptionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Stripe\PaymentIntent;
use Stripe\SetupIntent;
use Tests\TestCase;

/** Saved-card billing: Subscribe & Save repeat orders and membership by card (Stripe mocked). */
class CardBillingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        config()->set('services.stripe.webhook_secret', 'whsec_test');
    }

    private function product(float $price = 100): Product
    {
        $seller = User::factory()->create();
        $seller->assignRole('seller');
        SellerProfile::create(['user_id' => $seller->id, 'business_name' => 'CB '.uniqid(), 'business_type' => 'llc', 'status' => 'approved', 'slug' => 'cb-'.uniqid()]);

        return Product::create([
            'seller_id' => $seller->id,
            'category_id' => Category::create(['name' => 'C'.uniqid(), 'slug' => 'c-'.uniqid()])->id,
            'title' => 'Oil '.uniqid(), 'slug' => 'o-'.uniqid(),
            'price' => $price, 'quantity' => 25, 'status' => 'active', 'weight_lbs' => 3,
        ]);
    }

    private function intent(string $status, int $cents = 5900, array $extra = []): PaymentIntent
    {
        return PaymentIntent::constructFrom(['id' => 'pi_'.Str::random(12), 'object' => 'payment_intent', 'status' => $status,
            'amount' => $cents, 'amount_received' => $status === 'succeeded' ? $cents : 0, 'client_secret' => 'pi_secret_x'] + $extra);
    }

    private function buyerWithCard(float $wallet = 0): User
    {
        return User::factory()->create(['wallet_balance' => $wallet, 'stripe_id' => 'cus_test', 'stripe_payment_method_id' => 'pm_test', 'pm_type' => 'visa', 'pm_last_four' => '4242']);
    }

    /* ---------------- Subscribe & Save ---------------- */

    public function test_subscription_order_charges_card_on_file_and_is_paid(): void
    {
        $buyer = $this->buyerWithCard();
        $product = $this->product();
        $charged = null;

        $this->mock(SavedCardService::class, function ($m) use (&$charged) {
            $m->shouldReceive('hasCard')->andReturn(true);
            $m->shouldReceive('chargeSaved')->once()->andReturnUsing(function ($user, $cents, $meta) use (&$charged) {
                $charged = compact('cents', 'meta');

                return $this->intent('succeeded', $cents);
            });
        });

        app(SubscriptionService::class)->create($buyer, $product, ['interval_days' => 30, 'starts_now' => true, 'shipping_address' => ['name' => 'B', 'line1' => '1 Main St', 'city' => 'Austin', 'state' => 'TX', 'postal_code' => '78701', 'country' => 'US']]);
        app(SubscriptionService::class)->runDue();

        $order = Order::where('buyer_id', $buyer->id)->firstOrFail();
        $this->assertSame(OrderStatus::Paid, $order->status);
        $this->assertNotNull($order->stripe_payment_intent_id);
        $this->assertSame((int) round($order->total * 100), $charged['cents']);
        $this->assertSame('subscription_order', $charged['meta']['kind']);
        $this->assertTrue($order->items->every(fn ($i) => $i->status === OrderStatus::Paid));
        $this->assertSame(0.0, (float) $buyer->fresh()->wallet_balance);
    }

    public function test_declined_card_leaves_subscription_order_unpaid(): void
    {
        $buyer = $this->buyerWithCard();
        $product = $this->product();

        $this->mock(SavedCardService::class, function ($m) {
            $m->shouldReceive('hasCard')->andReturn(true);
            $m->shouldReceive('chargeSaved')->once()->andReturn($this->intent('requires_payment_method'));
        });

        app(SubscriptionService::class)->create($buyer, $product, ['interval_days' => 30, 'starts_now' => true, 'shipping_address' => ['name' => 'B', 'line1' => '1 Main St', 'city' => 'Austin', 'state' => 'TX', 'postal_code' => '78701', 'country' => 'US']]);
        app(SubscriptionService::class)->runDue();

        $order = Order::where('buyer_id', $buyer->id)->firstOrFail();
        $this->assertSame(OrderStatus::Placed, $order->status); // the buyer gets the pay-now email
    }

    public function test_wallet_still_pays_first_and_card_is_not_charged(): void
    {
        $buyer = $this->buyerWithCard(500);
        $product = $this->product();

        $this->mock(SavedCardService::class, fn ($m) => $m->shouldNotReceive('chargeSaved'));

        app(SubscriptionService::class)->create($buyer, $product, ['interval_days' => 30, 'starts_now' => true, 'shipping_address' => ['name' => 'B', 'line1' => '1 Main St', 'city' => 'Austin', 'state' => 'TX', 'postal_code' => '78701', 'country' => 'US']]);
        app(SubscriptionService::class)->runDue();

        $this->assertSame(OrderStatus::Paid, Order::where('buyer_id', $buyer->id)->firstOrFail()->status);
    }

    public function test_webhook_after_instant_success_does_not_double_process(): void
    {
        $buyer = $this->buyerWithCard();
        $product = $this->product();
        $intent = $this->intent('succeeded', 10000);

        $this->mock(SavedCardService::class, function ($m) use ($intent) {
            $m->shouldReceive('hasCard')->andReturn(true);
            $m->shouldReceive('chargeSaved')->andReturn($intent);
            $m->shouldReceive('rememberFromIntent');
        });

        app(SubscriptionService::class)->create($buyer, $product, ['interval_days' => 30, 'starts_now' => true, 'shipping_address' => ['name' => 'B', 'line1' => '1 Main St', 'city' => 'Austin', 'state' => 'TX', 'postal_code' => '78701', 'country' => 'US']]);
        app(SubscriptionService::class)->runDue();
        $order = Order::where('buyer_id', $buyer->id)->firstOrFail();
        $paidAt = $order->updated_at;

        $this->postStripe('payment_intent.succeeded', ['id' => $order->stripe_payment_intent_id, 'amount_received' => 10000])->assertOk();

        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
        $this->assertEquals($paidAt, $order->fresh()->updated_at);
    }

    public function test_subscription_without_address_is_paused_not_charged_until_one_is_added(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $buyer = $this->buyerWithCard(500);
        $product = $this->product();
        $sub = app(SubscriptionService::class)->create($buyer, $product, ['interval_days' => 30]);
        $sub->update(['next_run_at' => now()->subMinute()]);

        app(SubscriptionService::class)->runDue();
        $this->assertSame(0, Order::where('buyer_id', $buyer->id)->count());
        $this->assertSame('paused', $sub->fresh()->status);
        $this->assertEquals(500, (float) $buyer->fresh()->wallet_balance);
        \Illuminate\Support\Facades\Notification::assertSentTo($buyer, \App\Notifications\SubscriptionNeedsAddress::class);

        $this->actingAs($buyer)->get(route('subscriptions.index'))->assertOk()->assertSee('Add a delivery address');
        $this->actingAs($buyer)->patch(route('subscriptions.update', $sub), ['action' => 'address', 'name' => 'B'])->assertSessionHasErrorsIn('address'.$sub->id, ['line1']);
        $this->actingAs($buyer)->patch(route('subscriptions.update', $sub), ['action' => 'address', 'name' => 'B', 'line1' => '9 Oak Ave', 'city' => 'Dallas',
            'state' => 'Texas', 'postal_code' => '75201', 'country' => 'US', 'phone' => '(214) 555-0100'])->assertSessionHasNoErrors();

        $order = app(SubscriptionService::class)->placeOrder($sub->fresh());
        $this->assertSame('9 Oak Ave', $order->shipping_address['line1']);
        $this->assertSame('TX', $order->shipping_address['state']);

        // The next subscription starts from that order's address.
        $this->assertSame('9 Oak Ave', app(SubscriptionService::class)->create($buyer, $this->product(), ['interval_days' => 30])->shipping_address['line1']);
    }

    public function test_stripe_advice_header_does_not_crash_the_call(): void
    {
        $headers = new \Stripe\Util\CaseInsensitiveArray(['Stripe-Notice' => 'We recommend Accounts v2', 'Request-Id' => 'req_1']);
        $clean = \App\Support\StripeHttpClient::withoutNotice($headers);

        $this->assertFalse(isset($clean['stripe-notice']));
        $this->assertSame('req_1', $clean['request-id']);
        $this->assertInstanceOf(\App\Support\StripeHttpClient::class, (new \ReflectionProperty(\Stripe\ApiRequestor::class, '_httpClient'))->getValue());
    }

    /* ---------------- Membership by card ---------------- */

    public function test_join_by_card_shows_payment_page_and_webhook_activates_once(): void
    {
        $user = User::factory()->create(['wallet_balance' => 0]);
        $intent = $this->intent('requires_payment_method');

        $this->mock(SavedCardService::class, function ($m) use ($intent) {
            $m->shouldReceive('createIntent')->once()->andReturnUsing(function ($u, $cents, $meta) use ($intent) {
                $this->assertSame('membership', $meta['kind']);
                $this->assertSame((int) round(app(MembershipService::class)->price() * 100), $cents);

                return $intent;
            });
            $m->shouldReceive('rememberFromIntent')->twice();
        });

        $this->actingAs($user)->post(route('plus.join'), ['auto_renew' => 1])->assertRedirect(route('plus.pay', ['auto_renew' => 1]));
        $this->actingAs($user)->get(route('plus.pay', ['auto_renew' => 1]))->assertOk()->assertSee('pi_secret_x', false)->assertSee('Pay $');

        $this->assertDatabaseHas('membership_payments', ['user_id' => $user->id, 'status' => 'pending', 'stripe_payment_intent_id' => $intent->id]);
        $this->assertFalse(app(MembershipService::class)->isActive($user->fresh()));

        $event = ['id' => $intent->id, 'metadata' => ['kind' => 'membership']];
        $this->postStripe('payment_intent.succeeded', $event)->assertOk();
        $until = $user->fresh()->plus_until;
        $this->postStripe('payment_intent.succeeded', $event)->assertOk(); // retried delivery

        $this->assertTrue(app(MembershipService::class)->isActive($user->fresh()));
        $this->assertEquals($until, $user->fresh()->plus_until); // not extended twice
        $this->assertTrue((bool) $user->fresh()->plus_auto_renew);
        $this->assertSame('paid', MembershipPayment::first()->status);
    }

    public function test_return_page_activates_membership_without_waiting_for_webhook(): void
    {
        $user = User::factory()->create();
        MembershipPayment::create(['user_id' => $user->id, 'method' => 'card', 'stripe_payment_intent_id' => 'pi_ret', 'amount' => 59, 'status' => 'pending', 'auto_renew' => false]);

        $this->mock(SavedCardService::class, function ($m) {
            $m->shouldReceive('retrieveIntent')->with('pi_ret')->andReturn($this->intent('succeeded', 5900, ['id' => 'pi_ret']));
            $m->shouldReceive('rememberFromIntent');
        });

        $this->actingAs($user)->get(route('plus.paid', ['payment_intent' => 'pi_ret']))
            ->assertRedirect(route('plus.show'))->assertSessionHas('success');

        $this->assertTrue(app(MembershipService::class)->isActive($user->fresh()));
        $this->assertFalse((bool) $user->fresh()->plus_auto_renew);
    }

    public function test_return_page_rejects_someone_elses_payment(): void
    {
        $owner = User::factory()->create();
        MembershipPayment::create(['user_id' => $owner->id, 'method' => 'card', 'stripe_payment_intent_id' => 'pi_x', 'amount' => 59, 'status' => 'pending']);

        $this->actingAs(User::factory()->create())->get(route('plus.paid', ['payment_intent' => 'pi_x']))->assertNotFound();
    }

    public function test_failed_membership_payment_is_marked_failed(): void
    {
        $user = User::factory()->create();
        MembershipPayment::create(['user_id' => $user->id, 'method' => 'card', 'stripe_payment_intent_id' => 'pi_f', 'amount' => 59, 'status' => 'pending']);

        $this->postStripe('payment_intent.payment_failed', ['id' => 'pi_f', 'metadata' => ['kind' => 'membership']])->assertOk();

        $this->assertSame('failed', MembershipPayment::first()->status);
        $this->assertFalse(app(MembershipService::class)->isActive($user->fresh()));
    }

    public function test_renewal_charges_card_on_file_when_wallet_is_short(): void
    {
        $user = $this->buyerWithCard(0);
        $user->update(['plus_until' => now()->addHours(10), 'plus_auto_renew' => true]);
        $before = $user->fresh()->plus_until;

        $this->mock(SavedCardService::class, function ($m) {
            $m->shouldReceive('hasCard')->andReturn(true);
            $m->shouldReceive('chargeSaved')->once()->andReturn($this->intent('succeeded'));
        });

        $this->assertSame(1, app(MembershipService::class)->renewDue());
        $this->assertSame(0, app(MembershipService::class)->renewDue()); // same day: no second charge

        $this->assertTrue($user->fresh()->plus_until->gt($before->copy()->addMonths(11)));
        $this->assertDatabaseHas('membership_payments', ['user_id' => $user->id, 'method' => 'card', 'status' => 'paid', 'is_renewal' => true]);
    }

    public function test_renewal_declined_lets_membership_lapse(): void
    {
        $user = $this->buyerWithCard(0);
        $user->update(['plus_until' => now()->addHours(10), 'plus_auto_renew' => true]);
        $before = $user->fresh()->plus_until;

        $this->mock(SavedCardService::class, function ($m) {
            $m->shouldReceive('hasCard')->andReturn(true);
            $m->shouldReceive('chargeSaved')->once()->andReturn($this->intent('requires_payment_method'));
        });

        $this->assertSame(0, app(MembershipService::class)->renewDue());
        $this->assertEquals($before, $user->fresh()->plus_until);
    }

    public function test_wallet_join_still_works_and_is_recorded(): void
    {
        $user = User::factory()->create(['wallet_balance' => 100]);

        $this->actingAs($user)->post(route('plus.join'), ['method' => 'wallet', 'auto_renew' => 1])->assertRedirect(route('plus.show'));

        $this->assertTrue(app(MembershipService::class)->isActive($user->fresh()));
        $this->assertDatabaseHas('membership_payments', ['user_id' => $user->id, 'method' => 'wallet', 'status' => 'paid']);
    }

    /* ---------------- Card on file ---------------- */

    public function test_add_card_saves_it_after_setup(): void
    {
        $user = User::factory()->create(['stripe_id' => 'cus_me']);

        $this->mock(SavedCardService::class, function ($m) use ($user) {
            $m->shouldReceive('createSetupIntent')->andReturn(SetupIntent::constructFrom(['id' => 'seti_1', 'client_secret' => 'seti_secret_y']));
            $m->shouldReceive('retrieveSetupIntent')->with('seti_1')->andReturn(SetupIntent::constructFrom(['id' => 'seti_1', 'status' => 'succeeded', 'customer' => 'cus_me', 'payment_method' => 'pm_new']));
            $m->shouldReceive('remember')->once()->withArgs(fn ($u, $pm) => $u->id === $user->id && $pm === 'pm_new');
        });

        $this->actingAs($user)->get(route('card.create'))->assertOk()->assertSee('seti_secret_y', false)->assertSee('Save card');
        $this->actingAs($user)->get(route('card.saved', ['setup_intent' => 'seti_1']))->assertRedirect(route('subscriptions.index'))->assertSessionHas('success');
    }

    public function test_setup_for_another_customer_is_refused(): void
    {
        $user = User::factory()->create(['stripe_id' => 'cus_me']);

        $this->mock(SavedCardService::class, function ($m) {
            $m->shouldReceive('retrieveSetupIntent')->andReturn(SetupIntent::constructFrom(['id' => 'seti_2', 'status' => 'succeeded', 'customer' => 'cus_someone_else', 'payment_method' => 'pm_x']));
            $m->shouldNotReceive('remember');
        });

        $this->actingAs($user)->get(route('card.saved', ['setup_intent' => 'seti_2']))->assertSessionHasErrors('card');
    }

    public function test_card_saved_page_opened_without_a_setup_id_does_not_call_stripe(): void
    {
        $this->mock(SavedCardService::class, fn ($m) => $m->shouldNotReceive('retrieveSetupIntent'));

        $this->actingAs(User::factory()->create())->get(route('card.saved'))->assertRedirect(route('subscriptions.index'));
    }

    public function test_remove_card_and_subscriptions_page_shows_it(): void
    {
        $user = $this->buyerWithCard();
        $this->actingAs($user)->get(route('subscriptions.index'))->assertOk()->assertSee('ending 4242');

        $this->mock(SavedCardService::class, fn ($m) => $m->shouldReceive('forget')->once());
        $this->actingAs($user)->delete(route('card.destroy'))->assertRedirect();
    }

    public function test_remember_from_intent_only_keeps_cards_saved_for_later(): void
    {
        $user = User::factory()->create(['stripe_id' => 'cus_k']);
        $svc = \Mockery::mock(SavedCardService::class)->makePartial();
        $svc->shouldReceive('remember')->once()->withArgs(fn ($u, $pm) => $pm === 'pm_keep');

        $svc->rememberFromIntent((object) ['object' => 'payment_intent', 'customer' => 'cus_k', 'payment_method' => 'pm_once', 'setup_future_usage' => null]);
        $svc->rememberFromIntent((object) ['object' => 'payment_intent', 'customer' => 'cus_k', 'payment_method' => 'pm_keep', 'setup_future_usage' => 'off_session']);
        $this->assertTrue(true);
    }

    /* ---------------- App API ---------------- */

    public function test_app_membership_card_payment_and_confirm(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('app')->plainTextToken;
        $intent = $this->intent('requires_payment_method');

        $this->mock(SavedCardService::class, function ($m) use ($intent) {
            $m->shouldReceive('createIntent')->andReturn($intent);
            $m->shouldReceive('retrieveIntent')->andReturn($this->intent('succeeded', 5900, ['id' => $intent->id]));
            $m->shouldReceive('rememberFromIntent');
        });

        $res = $this->withToken($token)->postJson(route('api.shop.plus.payment'), ['auto_renew' => true])->assertOk()
            ->assertJsonPath('payment.client_secret', 'pi_secret_x');
        $this->withToken($token)->postJson(route('api.shop.plus.paid'), ['payment_intent' => $res->json('payment_intent')])
            ->assertOk()->assertJsonPath('active', true);

        $this->assertTrue(app(MembershipService::class)->isActive($user->fresh()));
    }

    /* ---------------- Webhook safety + direct check with Stripe ---------------- */

    public function test_webhook_refuses_everything_while_no_secret_is_set(): void
    {
        $order = $this->deliveredOrder();
        $order->update(['status' => OrderStatus::Placed]);
        $payload = json_encode(['id' => 'evt_x', 'object' => 'event', 'type' => 'payment_intent.succeeded',
            'data' => ['object' => ['id' => $order->stripe_payment_intent_id, 'object' => 'payment_intent']]]);

        foreach ([null, ''] as $secret) {
            config()->set('services.stripe.webhook_secret', $secret);
            $t = time();
            $this->call('POST', route('webhooks.stripe'), [], [], [], ['HTTP_STRIPE_SIGNATURE' => "t={$t},v1=".hash_hmac('sha256', "{$t}.{$payload}", ''), 'CONTENT_TYPE' => 'application/json'], $payload)->assertStatus(400);
        }

        $this->assertSame(OrderStatus::Placed, $order->fresh()->status);
    }

    public function test_webhook_accepts_the_connect_endpoints_own_secret(): void
    {
        config()->set('services.stripe.connect_webhook_secret', 'whsec_connect');
        $profile = $this->deliveredOrder()->items->first()->seller->sellerProfile;
        $profile->update(['stripe_account_id' => 'acct_sell', 'stripe_onboarding_complete' => false]);
        $payload = json_encode(['id' => 'evt_c', 'object' => 'event', 'type' => 'account.updated', 'account' => 'acct_sell',
            'data' => ['object' => ['id' => 'acct_sell', 'object' => 'account', 'details_submitted' => true, 'charges_enabled' => true]]]);
        $send = function (string $secret) use ($payload) {
            $t = time();

            return $this->call('POST', route('webhooks.stripe'), [], [], [], ['HTTP_STRIPE_SIGNATURE' => "t={$t},v1=".hash_hmac('sha256', "{$t}.{$payload}", $secret), 'CONTENT_TYPE' => 'application/json'], $payload);
        };

        $send('whsec_wrong')->assertStatus(400);
        $this->assertFalse((bool) $profile->fresh()->stripe_onboarding_complete);
        $send('whsec_connect')->assertOk();
        $this->assertTrue((bool) $profile->fresh()->stripe_onboarding_complete);
        $this->assertSame(3, (int) $profile->fresh()->setup_step, 'the setup page counts the payout step as done');
    }

    public function test_payouts_use_the_buyers_payment_then_the_balance_and_never_send_twice(): void
    {
        $item = $this->deliveredOrder()->items->first();
        $stripe = new class
        {
            public object $transfers;

            public object $paymentIntents;

            public function __construct()
            {
                $this->paymentIntents = new class
                {
                    public function retrieve($id)
                    {
                        return (object) ['latest_charge' => 'ch_1'];
                    }
                };
                $this->transfers = new class
                {
                    public array $made = [];

                    public bool $refuseCharge = false;

                    public function all($p)
                    {
                        return (object) ['data' => $this->made];
                    }

                    public function create($p, $o)
                    {
                        if ($this->refuseCharge && isset($p['source_transaction'])) {
                            throw new \Stripe\Exception\InvalidRequestException('too much');
                        }

                        return $this->made[] = \Stripe\Transfer::constructFrom($p + ['id' => 'tr_'.count($this->made), 'reversed' => false]);
                    }
                };
            }
        };
        $service = new \App\Services\Payments\TransferPayoutService;
        $this->assertSame('tr_0', (function () use ($service, $stripe, $item) {
            $this->stripe = $stripe;

            return $this->transferToSeller($item, 'acct_1')->id;
        })->call($service));

        $this->assertSame('ch_1', $stripe->transfers->made[0]->source_transaction);
        $this->assertSame('tr_0', $service->transferToSeller($item, 'acct_1')->id);
        $this->assertCount(1, $stripe->transfers->made);

        $stripe->transfers->made = [];
        $stripe->transfers->refuseCharge = true;
        $service->transferToSeller($item, 'acct_1');
        $this->assertCount(1, $stripe->transfers->made);
        $this->assertFalse(isset($stripe->transfers->made[0]->source_transaction));
    }

    private function stripeSays(string $status): void
    {
        config()->set('services.stripe.secret', 'sk_test_x');
        $this->app->bind(\App\Services\Payments\OrderPaymentSync::class, function ($app) use ($status) {
            return new class($app->make(\App\Services\Payments\OrderPaymentRecorder::class), $this->intent($status, 10000)) extends \App\Services\Payments\OrderPaymentSync
            {
                public function __construct($recorder, private object $answer)
                {
                    parent::__construct($recorder);
                }

                protected function retrieve(string $id): object
                {
                    return $this->answer;
                }
            };
        });
    }

    private function unpaidOrder(): Order
    {
        $order = $this->deliveredOrder();
        $order->update(['status' => OrderStatus::Placed]);
        $order->items()->update(['status' => OrderStatus::Placed, 'delivered_at' => null]);

        return $order->fresh();
    }

    public function test_confirmation_page_marks_order_paid_without_webhook(): void
    {
        $order = $this->unpaidOrder();
        $this->stripeSays('succeeded');

        $this->actingAs($order->buyer)->get(route('checkout.confirmation', $order->order_number))->assertOk();

        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
    }

    public function test_paid_order_is_not_offered_a_second_payment(): void
    {
        $order = $this->unpaidOrder();
        $this->stripeSays('succeeded');

        $this->actingAs($order->buyer)->get(route('orders.pay', $order))->assertRedirect(route('orders.show', $order));
        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
    }

    public function test_cleanup_keeps_orders_stripe_says_are_paid(): void
    {
        $order = $this->unpaidOrder();
        $order->forceFill(['created_at' => now()->subDays(5)])->save();
        $this->stripeSays('succeeded');

        $this->assertSame(0, app(\App\Services\Orders\UnpaidOrderService::class)->expireStale());
        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
    }

    /* ---------------- Chargebacks ---------------- */

    private function deliveredOrder(): Order
    {
        $product = $this->product();
        $order = Order::create([
            'order_number' => 'PM-'.strtoupper(Str::random(10)), 'buyer_id' => User::factory()->create()->id,
            'status' => OrderStatus::Paid, 'subtotal' => 100, 'total' => 100, 'currency' => 'USD',
            'shipping_address' => ['x' => 1], 'billing_address' => ['x' => 1], 'stripe_payment_intent_id' => 'pi_cb_'.Str::random(6),
        ]);
        $order->items()->create([
            'seller_id' => $product->seller_id, 'product_id' => $product->id, 'product_title' => 'Widget', 'quantity' => 1,
            'unit_price' => 100, 'line_total' => 100, 'commission_rate' => 10, 'platform_fee_amount' => 10, 'seller_payout_amount' => 90,
            'status' => OrderStatus::Delivered, 'delivered_at' => now(),
        ]);

        return $order;
    }

    private function dispute(Order $order, string $status, string $id = 'dp_1'): array
    {
        return ['id' => $id, 'object' => 'dispute', 'amount' => 10000, 'reason' => 'fraudulent', 'status' => $status,
            'payment_intent' => $order->stripe_payment_intent_id, 'evidence_details' => ['due_by' => now()->addDays(7)->timestamp]];
    }

    public function test_chargeback_holds_payout_alerts_admin_and_releases_when_won(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        $order = $this->deliveredOrder();
        $item = $order->items->first();

        $this->postStripeRaw('charge.dispute.created', $this->dispute($order, 'needs_response'))->assertOk();

        $this->assertDatabaseHas('card_disputes', ['stripe_dispute_id' => 'dp_1', 'order_id' => $order->id, 'amount' => 100]);
        $this->assertTrue(\App\Models\AdminAlert::where('type', 'card_dispute')->where('message', 'like', '%'.$order->order_number.'%')->exists());
        $this->assertTrue(\App\Models\CardDispute::openOn($order->id));

        // The payout job refuses while it's open, and instant payout says why.
        $transfers = $this->mock(\App\Services\Payments\TransferPayoutService::class);
        $transfers->shouldNotReceive('transferToSeller');
        (new \App\Jobs\ReleaseSellerPayout($item->id))->handle($transfers, app(\App\Services\Marketing\WalletService::class), app(\App\Services\Marketing\LoyaltyService::class));
        $this->assertNull($item->fresh()->payout_released_at);

        $this->postStripeRaw('charge.dispute.closed', $this->dispute($order, 'won'))->assertOk();
        $this->assertFalse(\App\Models\CardDispute::openOn($order->id));
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\ReleaseSellerPayout::class, fn ($j) => $j->orderItemId === $item->id);

        // A repeat delivery of the closed event does nothing more.
        $alerts = \App\Models\AdminAlert::count();
        $this->postStripeRaw('charge.dispute.closed', $this->dispute($order, 'won'))->assertOk();
        $this->assertSame($alerts, \App\Models\AdminAlert::count());
    }

    public function test_lost_chargeback_keeps_hold_until_admin_releases(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        $order = $this->deliveredOrder();

        $this->postStripeRaw('charge.dispute.created', $this->dispute($order, 'needs_response', 'dp_2'))->assertOk();
        $this->postStripeRaw('charge.dispute.closed', $this->dispute($order, 'lost', 'dp_2'))->assertOk();
        $this->assertTrue(\App\Models\CardDispute::openOn($order->id));
        \Illuminate\Support\Facades\Queue::assertNotPushed(\App\Jobs\ReleaseSellerPayout::class);

        $admin = $this->withTwoFactor(User::factory()->create());
        $admin->assignRole('super_admin');
        $this->actingAs($admin)->get(route('admin.orders.show', $order))->assertOk()->assertSee('Chargebacks')->assertSee('Release held payouts');
        $this->actingAs($admin)->post(route('admin.orders.chargeback-release', $order))->assertRedirect();

        $this->assertFalse(\App\Models\CardDispute::openOn($order->id));
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\ReleaseSellerPayout::class);
    }

    private function postStripeRaw(string $type, array $object)
    {
        $payload = json_encode(['id' => 'evt_'.Str::random(10), 'object' => 'event', 'type' => $type, 'data' => ['object' => $object]]);
        $t = time();
        $sig = hash_hmac('sha256', "{$t}.{$payload}", 'whsec_test');

        return $this->call('POST', route('webhooks.stripe'), [], [], [], ['HTTP_STRIPE_SIGNATURE' => "t={$t},v1={$sig}", 'CONTENT_TYPE' => 'application/json'], $payload);
    }

    private function postStripe(string $type, array $object)
    {
        $payload = json_encode(['id' => 'evt_'.Str::random(10), 'object' => 'event', 'type' => $type,
            'data' => ['object' => $object + ['object' => 'payment_intent']]]);
        $t = time();
        $sig = hash_hmac('sha256', "{$t}.{$payload}", 'whsec_test');

        return $this->call('POST', route('webhooks.stripe'), [], [], [], ['HTTP_STRIPE_SIGNATURE' => "t={$t},v1={$sig}", 'CONTENT_TYPE' => 'application/json'], $payload);
    }
}
