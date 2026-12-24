<?php

namespace App\Services\Payments;

use App\Models\OrderItem;
use Illuminate\Support\Facades\Log;
use Stripe\Exception\InvalidRequestException;
use Stripe\StripeClient;
use Stripe\Transfer;

class TransferPayoutService
{
    /** @var StripeClient */
    protected object $stripe;

    public function __construct()
    {
        $this->stripe = new StripeClient(config('services.stripe.secret') ?: 'sk_test_placeholder');
    }

    public function transferToSeller(OrderItem $orderItem, string $connectedAccountId): Transfer
    {
        return $this->send($orderItem, $connectedAccountId, (int) round($orderItem->seller_payout_amount * 100), "payout-order-item-{$orderItem->id}", [
            'commission_rate' => $orderItem->commission_rate,
            'platform_fee_amount' => $orderItem->platform_fee_amount,
        ]);
    }

    /** Supply Network: the reseller's margin on a delivered resold line, as its own transfer. */
    public function transferResellerMargin(OrderItem $orderItem, string $connectedAccountId): Transfer
    {
        return $this->send($orderItem, $connectedAccountId, (int) round($orderItem->reseller_margin * 100), "reseller-margin-item-{$orderItem->id}", [
            'kind' => 'reseller_margin',
        ]);
    }

    /**
     * Front an instant payout: only the net goes out, so the fee really is kept. Same group and
     * metadata as a normal payout, so a later refund can find this transfer and pull it back.
     * Paid from our own balance only: the seller pays for speed, so it must not wait for the card money.
     */
    public function advanceToSeller(OrderItem $orderItem, string $connectedAccountId, float $net): Transfer
    {
        $cents = (int) round($net * 100);

        return $this->send($orderItem, $connectedAccountId, $cents, "instant-advance-order-item-{$orderItem->id}-{$cents}", [
            'kind' => 'instant_advance',
        ], fromCharge: false);
    }

    /**
     * A line was refunded without its shipping before the seller was paid: the seller still shipped
     * it, so they keep that shipping (less any label they bought through us). Sent once per line.
     */
    public function transferShippingKept(OrderItem $orderItem, string $connectedAccountId, float $amount): Transfer
    {
        return $this->send($orderItem, $connectedAccountId, (int) round($amount * 100), "shipping-kept-order-item-{$orderItem->id}", [
            'kind' => 'shipping_kept',
        ]);
    }

    /**
     * Card money takes days to become available on Stripe. Tying the transfer to the buyer's own payment
     * lets it go through now and land when that payment clears, whatever our balance is. When that can't
     * work (paid with store credit, or the payment is smaller than the payouts), it comes from our balance.
     *
     * @param  array<string, mixed>  $metadata
     */
    private function send(OrderItem $orderItem, string $account, int $cents, string $key, array $metadata, bool $fromCharge = true): Transfer
    {
        $params = [
            'amount' => $cents,
            'currency' => 'usd',
            'destination' => $account,
            'transfer_group' => "order_{$orderItem->order_id}",
            'metadata' => ['order_item_id' => $orderItem->id, 'order_id' => $orderItem->order_id] + $metadata,
        ];

        // Already sent by an earlier try that stopped before it could be recorded: never send twice.
        if ($sent = $this->alreadySent($params)) {
            return $sent;
        }

        if ($fromCharge && ($charge = $this->chargeFor($orderItem))) {
            try {
                return $this->stripe->transfers->create($params + ['source_transaction' => $charge], ['idempotency_key' => $key]);
            } catch (InvalidRequestException $e) {
                // Refused, so nothing was sent. Pay it from our balance instead.
                Log::info('Payout not possible from the payment, using the balance', ['order_item_id' => $orderItem->id, 'reason' => $e->getStripeCode()]);
            }
        }

        // Stripe repeats a refusal for 24 hours under the same key, so a later retry ("not enough
        // balance yet") needs a new one. alreadySent() above is what stops a second payout.
        return $this->stripe->transfers->create($params, ['idempotency_key' => $key.'-balance-'.now()->format('YmdHi')]);
    }

    /** @param  array<string, mixed>  $params */
    private function alreadySent(array $params): ?Transfer
    {
        $kind = $params['metadata']['kind'] ?? null;

        foreach ($this->stripe->transfers->all(['transfer_group' => $params['transfer_group'], 'limit' => 100])->data as $t) {
            if ((string) ($t->metadata['order_item_id'] ?? '') === (string) $params['metadata']['order_item_id']
                && ($t->metadata['kind'] ?? null) === $kind && $t->destination === $params['destination'] && ! $t->reversed) {
                return $t;
            }
        }

        return null;
    }

    private function chargeFor(OrderItem $orderItem): ?string
    {
        $intent = $orderItem->order?->stripe_payment_intent_id;

        return $intent ? ($this->stripe->paymentIntents->retrieve($intent)->latest_charge ?: null) : null;
    }
}
