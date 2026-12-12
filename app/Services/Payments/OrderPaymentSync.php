<?php

namespace App\Services\Payments;

use App\Enums\OrderStatus;
use App\Models\Order;
use Stripe\StripeClient;

/**
 * Asks Stripe whether an unpaid order's card payment went through. The webhook normally
 * tells us; this is the backup for a late or lost one, so a buyer who paid is never asked
 * to pay twice and their order is never cancelled as unpaid.
 */
class OrderPaymentSync
{
    public function __construct(private OrderPaymentRecorder $recorder) {}

    /** @return string paid | processing | unpaid | unknown (Stripe couldn't be asked) */
    public function check(Order $order): string
    {
        if ($order->status !== OrderStatus::Placed) {
            return $order->status === OrderStatus::Cancelled ? 'unpaid' : 'paid';
        }
        if (! $order->stripe_payment_intent_id || blank(config('services.stripe.secret'))) {
            return 'unpaid';
        }

        try {
            $intent = $this->retrieve($order->stripe_payment_intent_id);
        } catch (\Throwable $e) {
            report($e);

            return 'unknown';
        }

        if ($intent->status === 'succeeded') {
            $this->recorder->paid($order, (float) $intent->amount_received / 100);
            $order->refresh();

            return 'paid';
        }

        return $intent->status === 'processing' ? 'processing' : 'unpaid';
    }

    protected function retrieve(string $id): object
    {
        return (new StripeClient(config('services.stripe.secret')))->paymentIntents->retrieve($id);
    }
}
