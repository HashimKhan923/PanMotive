<?php

namespace App\Http\Controllers\Webhooks;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\SellerProfile;
use Illuminate\Http\Request;
use Stripe\Webhook;

class StripeWebhookController extends Controller
{
    public function handle(Request $request)
    {
        // Without a signing secret anyone could forge a "payment succeeded" call:
        // an empty secret still produces a "valid" signature. Refuse everything.
        // Two endpoints share this address: our own account's events and the sellers' account events,
        // each signed with its own secret.
        $secrets = array_filter([
            (string) config('services.stripe.webhook_secret'),
            (string) config('services.stripe.connect_webhook_secret'),
        ], fn ($s) => filled($s));
        if ($secrets === []) {
            return response('Webhook secret not configured', 400);
        }

        $event = null;
        foreach ($secrets as $secret) {
            try {
                $event = Webhook::constructEvent($request->getContent(), $request->header('Stripe-Signature') ?? '', $secret);
                break;
            } catch (\Throwable) {
                // Try the other secret.
            }
        }
        if (! $event) {
            return response('Invalid signature', 400);
        }

        \App\Support\Heartbeat::beat('stripe-webhook');

        match ($event->type) {
            'payment_intent.succeeded' => $this->onPaymentSucceeded($event->data->object),
            'payment_intent.payment_failed' => $this->onPaymentFailed($event->data->object),
            'setup_intent.succeeded' => app(\App\Services\Payments\SavedCardService::class)->rememberFromIntent($event->data->object),
            'account.updated' => $this->onConnectAccountUpdated($event->data->object),
            // Chargebacks: hold the order's payouts and tell the admin what to send Stripe.
            'charge.dispute.created', 'charge.dispute.updated', 'charge.dispute.closed' => app(\App\Services\Payments\CardDisputeService::class)->sync($event->data->object),
            // Ad credit bought via Stripe Checkout — grant it even if the seller closed the tab.
            'checkout.session.completed', 'checkout.session.async_payment_succeeded' => ($event->data->object->metadata['kind'] ?? null) === 'ad_credit'
                ? app(\App\Services\Seller\AdCreditPurchaseService::class)->fulfil($event->data->object->id)
                : null,
            default => null,
        };

        return response()->json(['received' => true]);
    }

    protected function onPaymentSucceeded($paymentIntent): void
    {
        // A card saved for later (Subscribe & Save, membership renewals) becomes the card on file.
        app(\App\Services\Payments\SavedCardService::class)->rememberFromIntent($paymentIntent);

        if (($paymentIntent->metadata['kind'] ?? null) === 'membership') {
            app(\App\Services\Membership\MembershipService::class)->recordCardPayment($paymentIntent->id);

            return;
        }

        $order = Order::where('stripe_payment_intent_id', $paymentIntent->id)->first();
        if ($order) {
            app(\App\Services\Payments\OrderPaymentRecorder::class)->paid($order, (float) ($paymentIntent->amount_received ?? 0) / 100);
        }
    }

    protected function onPaymentFailed($paymentIntent): void
    {
        if (($paymentIntent->metadata['kind'] ?? null) === 'membership') {
            \App\Models\MembershipPayment::where('stripe_payment_intent_id', $paymentIntent->id)->where('status', 'pending')->update(['status' => 'failed']);

            return;
        }

        $order = Order::with('items')->where('stripe_payment_intent_id', $paymentIntent->id)->first();
        if (! $order || $order->status !== OrderStatus::Placed) {
            return;
        }

        // A declined card doesn't end the order: the buyer usually just tries another card
        // on the same payment page. Note it; if they never pay, UnpaidOrderService cancels
        // the order and frees the stock after the grace period.
        foreach ($order->items as $item) {
            $item->statusHistory()->create([
                'status' => 'payment_failed',
                'note' => 'Card payment attempt failed'.(($paymentIntent->last_payment_error->message ?? null) ? ': '.$paymentIntent->last_payment_error->message : ''),
            ]);
        }
    }

    protected function onConnectAccountUpdated($account): void
    {
        $done = $account->details_submitted && $account->charges_enabled;
        SellerProfile::where('stripe_account_id', $account->id)->update(['stripe_onboarding_complete' => $done]);
        if ($done) {
            // The setup page counts the payout step as finished too.
            SellerProfile::where('stripe_account_id', $account->id)->where('setup_step', '<', 3)->update(['setup_step' => 3]);
        }
    }
}
