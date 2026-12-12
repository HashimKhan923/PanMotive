<?php

namespace App\Services\Payments;

use App\Enums\OrderStatus;
use App\Jobs\ReleaseSellerPayout;
use App\Models\AdminAlert;
use App\Models\CardDispute;
use App\Models\MembershipPayment;
use App\Models\Order;
use Illuminate\Support\Carbon;

/**
 * Chargebacks. Stripe takes the disputed money (plus its fee) from the platform
 * balance straight away, so: record it, keep the sellers' payouts for that order
 * waiting, tell the admin what to send Stripe and by when, and let the payouts go
 * again if the dispute is won.
 */
class CardDisputeService
{
    public function sync(object $dispute): CardDispute
    {
        $pi = is_string($dispute->payment_intent ?? null) ? $dispute->payment_intent : ($dispute->payment_intent->id ?? null);
        $order = $pi ? Order::where('stripe_payment_intent_id', $pi)->first() : null;
        $membership = ! $order && $pi ? MembershipPayment::where('stripe_payment_intent_id', $pi)->first() : null;
        $dueBy = $dispute->evidence_details->due_by ?? null;
        $closed = in_array($dispute->status ?? '', ['won', 'lost', 'warning_closed'], true);

        $existing = CardDispute::where('stripe_dispute_id', $dispute->id)->first();

        $record = CardDispute::updateOrCreate(['stripe_dispute_id' => $dispute->id], [
            'stripe_payment_intent_id' => $pi,
            'order_id' => $order?->id,
            'membership_payment_id' => $membership?->id,
            'amount' => (float) ($dispute->amount ?? 0) / 100,
            'reason' => $dispute->reason ?? null,
            'status' => $dispute->status ?? 'needs_response',
            'evidence_due_by' => $dueBy ? Carbon::createFromTimestamp($dueBy) : null,
            'outcome' => match ($dispute->status ?? '') { 'won', 'warning_closed' => 'won', 'lost' => 'lost', default => null },
            'closed_at' => $closed ? ($existing?->closed_at ?? now()) : null,
        ]);

        $what = $order ? "order {$order->order_number}" : ($membership ? 'a membership payment' : "payment {$pi}");

        if (! $existing) {
            AdminAlert::create([
                'type' => 'card_dispute',
                'message' => 'Chargeback opened on '.$what.' for $'.number_format($record->amount, 2).' (reason: '.str_replace('_', ' ', (string) $record->reason).').'
                    .($record->evidence_due_by ? ' Send evidence in the Stripe dashboard by '.$record->evidence_due_by->format('M j, Y').'.' : '')
                    .($order ? ' Seller payouts for this order are on hold until it closes.' : ''),
            ]);
        }

        if ($closed && (! $existing || ! $existing->closed_at)) {
            $this->onClosed($record, $order, $what);
        }

        return $record;
    }

    private function onClosed(CardDispute $record, ?Order $order, string $what): void
    {
        if ($record->outcome === 'won') {
            AdminAlert::create(['type' => 'card_dispute', 'message' => "Chargeback on {$what} closed in our favour — the money is back."]);

            // Payouts that waited on it go out now (the job's own checks still apply).
            if ($order && ! CardDispute::openOn($order->id)) {
                $order->items()->where('status', OrderStatus::Delivered)->whereNull('payout_released_at')
                    ->pluck('id')->each(fn ($id) => ReleaseSellerPayout::dispatch($id));
            }

            return;
        }

        AdminAlert::create([
            'type' => 'card_dispute',
            'message' => "Chargeback on {$what} was lost — \$".number_format($record->amount, 2).' and the dispute fee are gone.'
                .($order ? ' Payouts for it stay held; decide whether the seller covers it (refund/reversal) from the order page.' : ''),
        ]);
    }
}
