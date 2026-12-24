<?php

namespace App\Services\Orders;

use App\Models\OrderItem;
use App\Models\PayoutAdvance;
use App\Services\Marketing\WalletService;
use App\Services\Payments\PayoutReversalService;
use App\Services\Payments\RefundService;
use App\Services\Tax\SalesTaxService;
use RuntimeException;

/**
 * The one place that gives a buyer their money back for an order line — used by
 * seller cancellations and returns. It refunds exactly what the buyer paid (after
 * every discount), split the same way they paid (card vs store credit), and when
 * the seller had already been paid it pulls that payout back and reverses the
 * cashback the buyer earned on the purchase.
 */
class BuyerRefundService
{
    public function __construct(
        private RefundService $refunds,
        private WalletService $wallet,
        private PayoutReversalService $reversals,
        private SalesTaxService $salesTax,
    ) {}

    /** What the buyer actually paid for this line: after seller and platform discounts, with its sales tax. */
    public function paidForLine(OrderItem $item, bool $includeShipping = false): float
    {
        $order = $item->order()->with('items')->first();

        // line_total already has any seller-funded discount (bundle / seller coupon) taken off;
        // what's left of the order discount is platform-funded and shared across all lines.
        $netSubtotal = max((float) $order->items->sum('line_total'), 0.01);
        $platformDiscount = max(0, (float) $order->discount_total - (float) $order->items->sum('discount_amount'));

        $amount = (float) $item->line_total * max(0, $netSubtotal - $platformDiscount) / $netSubtotal;
        $amount += (float) $item->tax_amount;
        if ($includeShipping && ! $item->shipping_refunded) {
            // Only this line's own share of the shipping, never the whole order's (other
            // sellers' parcels, other lines), and never twice.
            $amount += (float) $item->shipping_amount + (float) $item->shipping_tax_amount;
        }

        return round($amount, 2);
    }

    /**
     * Refund this line to the buyer. Call inside a DB transaction: if the card refund
     * fails it throws first, before anything else has changed.
     *
     * @return float amount refunded
     */
    /** @param  float  $deduct  taken off the refund (a buyer-paid return label, like eBay) */
    public function refundLine(OrderItem $item, string $kind, string $description, bool $includeShipping = false, float $deduct = 0.0): float
    {
        $order = $item->order;

        // An instant payout fronted to the seller can't be clawed back automatically.
        if (PayoutAdvance::where('order_item_id', $item->id)->where('status', 'advanced')->exists()) {
            throw new RuntimeException('You took an instant payout on this order — contact Panmotive support to refund it.');
        }

        $amount = round(max(0, $this->paidForLine($item, $includeShipping) - $deduct), 2);

        // Split the same way they paid: card (order total) vs store credit (credits_used).
        $paidPool = (float) $order->total + (float) $order->credits_used;
        $creditShare = $order->stripe_payment_intent_id
            ? ($paidPool > 0 ? round($amount * (float) $order->credits_used / $paidPool, 2) : 0.0)
            : $amount; // no card payment at all — wallet/credit-covered order
        $cardShare = round($amount - $creditShare, 2);

        $refundsShipping = $includeShipping && ! $item->shipping_refunded && (float) $item->shipping_amount > 0;
        // The seller shipped it; when the buyer isn't given the shipping back, the seller keeps it
        // (less our fee on it — the fee comes back only on what's refunded, like eBay and Etsy).
        $shippingKept = $item->shipping_refunded || $refundsShipping ? 0.0 : self::shippingKeptNet($item);

        // The seller was already paid for this line → take that payout back first: the item part
        // and any refunded shipping, plus the label they bought through us (that postage is theirs).
        if ($item->payout_released_at) {
            try {
                $this->reversals->reverseTransfer($item, self::payoutToReverse($item, $shippingKept));
            } catch (\Stripe\Exception\ApiErrorException $e) {
                throw new RuntimeException('The seller payout could not be pulled back: '.$e->getMessage(), 0, $e);
            }
        }
        // Supply Network: the reseller's margin for this line goes back too.
        if ($item->reseller_paid_at) {
            try {
                $this->reversals->reverseResellerMargin($item);
            } catch (\Stripe\Exception\ApiErrorException $e) {
                throw new RuntimeException('The reseller\'s margin could not be pulled back: '.$e->getMessage(), 0, $e);
            }
        }

        $this->refunds->refundAmount($order, $cardShare, ['order_item_id' => $item->id, 'kind' => $kind]);

        if ($creditShare > 0 && $order->buyer) {
            $this->wallet->credit($order->buyer, $creditShare, 'admin_adjustment', $description, $item);
        }

        if ($refundsShipping) {
            $item->forceFill(['shipping_refunded' => true])->save();
        }

        // Not paid yet, and it never will be now that the line is refunded: send the seller the
        // shipping they keep (less their label) on its own.
        if (! $item->payout_released_at && $shippingKept > 0) {
            $this->payShippingKept($item, round($shippingKept - (float) $item->label_fee - (float) $item->return_label_fee, 2));
        }

        $this->reverseCashback($item);

        $this->salesTax->recordRefund($order, $item, $amount);

        return $amount;
    }

    /**
     * How much of a released payout to take back when a line is refunded. The payout was
     * (line + shipping) − fee − other fees − label; the seller ends up keeping only the shipping
     * they keep (after our fee on it), less the label they bought (Stripe never reverses more than the transfer has left).
     */
    /** What the seller keeps of a line's shipping when it isn't refunded: the shipping less our fee on it. */
    public static function shippingKeptNet(OrderItem $item): float
    {
        return round(max(0, (float) $item->shipping_amount - $item->shippingFee()), 2);
    }

    public static function payoutToReverse(OrderItem $item, float $shippingKept): float
    {
        // A store-paid return label was already taken off the payout (and off the transfer), so it's
        // added back here to find what's still to come back.
        return round(max(0, (float) $item->seller_payout_amount + (float) $item->label_fee + (float) $item->return_label_fee - $shippingKept), 2);
    }

    private function payShippingKept(OrderItem $item, float $amount): void
    {
        if ($amount <= 0 || $item->shipping_kept_paid_at) {
            return;
        }
        $profile = $item->seller?->sellerProfile;
        if (! $profile?->stripe_account_id || ! $profile->stripe_onboarding_complete) {
            \App\Models\AdminAlert::create([
                'type' => 'payout_held',
                'related_order_item_id' => $item->id,
                'message' => "Order item #{$item->id} was refunded without its shipping: the seller keeps \$".number_format($amount, 2).' for shipping, but has no payout account yet — pay it when they connect one.',
            ]);

            return;
        }
        try {
            app(\App\Services\Payments\TransferPayoutService::class)->transferShippingKept($item, $profile->stripe_account_id, $amount);
            $item->forceFill(['shipping_kept_paid_at' => now()])->save();
        } catch (\Throwable $e) {
            // The buyer's refund already went through; don't undo it over the seller's part.
            \App\Models\AdminAlert::create([
                'type' => 'payout_failed',
                'related_order_item_id' => $item->id,
                'message' => "Order item #{$item->id}: couldn't send the seller the \$".number_format($amount, 2)." shipping they keep after a refund: {$e->getMessage()}",
            ]);
        }
    }

    /** Cashback paid on a purchase that's now refunded is taken back (as far as the balance allows). */
    private function reverseCashback(OrderItem $item): void
    {
        $buyer = $item->order?->buyer;
        if (! $buyer || ! $item->cashback_credited_at) {
            return;
        }

        $buyer->refresh();
        $take = round(min((float) $item->cashback_amount, (float) $buyer->wallet_balance), 2);
        if ($take > 0) {
            $this->wallet->credit($buyer, -$take, 'refund_reversal', "Cashback reversed — refund on order {$item->order->order_number}", $item);
        }
        $buyer->forceFill(['lifetime_spend' => max(0, (float) $buyer->lifetime_spend - (float) $item->line_total)])->save();
        $item->forceFill(['cashback_credited_at' => null])->save();
    }
}
