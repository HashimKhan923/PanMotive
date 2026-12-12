<?php

namespace App\Services\Payments;

use App\Models\User;
use Stripe\Exception\CardException;
use Stripe\PaymentIntent;
use Stripe\SetupIntent;
use Stripe\StripeClient;

/**
 * A buyer's card on file. Used where Panmotive charges without the buyer at the
 * keyboard: Subscribe & Save repeat orders and membership renewals.
 * Every Stripe call for customers and saved cards lives here (tests mock this class).
 */
class SavedCardService
{
    protected StripeClient $stripe;

    public function __construct()
    {
        $this->stripe = new StripeClient(config('services.stripe.secret') ?: 'sk_test_placeholder');
    }

    public function hasCard(?User $user): bool
    {
        return (bool) $user?->stripe_payment_method_id;
    }

    /** The buyer's Stripe customer, created the first time it's needed. */
    public function customerId(User $user): string
    {
        if ($user->stripe_id) {
            return $user->stripe_id;
        }

        $customer = $this->stripe->customers->create([
            'email' => $user->email,
            'name' => $user->name,
            'metadata' => ['user_id' => $user->id],
        ]);
        $user->forceFill(['stripe_id' => $customer->id])->save();

        return $customer->id;
    }

    /**
     * A payment the buyer completes now (Payment Element / app pay sheet) that also
     * keeps the card for later off-session charges.
     */
    public function createIntent(User $user, int $cents, array $metadata, string $description): PaymentIntent
    {
        return $this->stripe->paymentIntents->create([
            'amount' => $cents,
            'currency' => 'usd',
            'customer' => $this->customerId($user),
            'setup_future_usage' => 'off_session',
            'description' => $description,
            'metadata' => $metadata + ['user_id' => $user->id],
            'automatic_payment_methods' => ['enabled' => true],
        ]);
    }

    /** Save a card without charging it (the "Add a card" button). */
    public function createSetupIntent(User $user): SetupIntent
    {
        return $this->stripe->setupIntents->create([
            'customer' => $this->customerId($user),
            'usage' => 'off_session',
            'metadata' => ['user_id' => $user->id],
            'automatic_payment_methods' => ['enabled' => true],
        ]);
    }

    /**
     * Charge the card on file with nobody at the keyboard. Returns the PaymentIntent
     * (status "succeeded" when it went through) or null when there's no card / it failed
     * outright. A card that needs the buyer (3-D Secure) comes back as requires_action.
     */
    public function chargeSaved(User $user, int $cents, array $metadata, string $description): ?PaymentIntent
    {
        if (! $this->hasCard($user) || $cents < 50) {
            return null;
        }

        try {
            return $this->stripe->paymentIntents->create([
                'amount' => $cents,
                'currency' => 'usd',
                'customer' => $this->customerId($user),
                'payment_method' => $user->stripe_payment_method_id,
                'off_session' => true,
                'confirm' => true,
                'description' => $description,
                'metadata' => $metadata + ['user_id' => $user->id],
            ]);
        } catch (CardException $e) {
            // Declined or needs authentication — Stripe hands back the PaymentIntent it made.
            $pi = $e->getError()?->payment_intent;

            return $pi ? PaymentIntent::constructFrom($pi->toArray()) : null;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /** Keep this card as the buyer's card on file. */
    public function remember(User $user, string $paymentMethodId): void
    {
        $brand = null;
        $last4 = null;

        try {
            $pm = $this->stripe->paymentMethods->retrieve($paymentMethodId);
            $brand = $pm->card->brand ?? $pm->type ?? null;
            $last4 = $pm->card->last4 ?? null;
        } catch (\Throwable $e) {
            report($e);
        }

        $user->forceFill([
            'stripe_payment_method_id' => $paymentMethodId,
            'pm_type' => $brand,
            'pm_last_four' => $last4,
        ])->save();
    }

    /** After a successful payment or setup: keep the card if it was saved for later use. */
    public function rememberFromIntent(object $intent): void
    {
        $customer = is_string($intent->customer ?? null) ? $intent->customer : ($intent->customer->id ?? null);
        $method = is_string($intent->payment_method ?? null) ? $intent->payment_method : ($intent->payment_method->id ?? null);
        $savesCard = ($intent->object ?? null) === 'setup_intent' || ($intent->setup_future_usage ?? null) === 'off_session';

        if (! $customer || ! $method || ! $savesCard) {
            return;
        }

        $user = User::where('stripe_id', $customer)->first();
        if ($user && $user->stripe_payment_method_id !== $method) {
            $this->remember($user, $method);
        }
    }

    public function retrieveIntent(string $id): PaymentIntent
    {
        return $this->stripe->paymentIntents->retrieve($id);
    }

    public function retrieveSetupIntent(string $id): SetupIntent
    {
        return $this->stripe->setupIntents->retrieve($id);
    }

    public function forget(User $user): void
    {
        if ($user->stripe_payment_method_id) {
            try {
                $this->stripe->paymentMethods->detach($user->stripe_payment_method_id);
            } catch (\Throwable $e) {
                report($e); // already gone on Stripe's side — still forget it here
            }
        }

        $user->forceFill(['stripe_payment_method_id' => null, 'pm_type' => null, 'pm_last_four' => null])->save();
    }
}
