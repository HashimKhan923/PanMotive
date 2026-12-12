<?php

namespace App\Services\Payments;

use App\Enums\OrderStatus;
use App\Models\AdminAlert;
use App\Models\Order;
use App\Services\AI\FraudScoringService;
use App\Services\Marketing\ReferralService;
use Illuminate\Support\Facades\Cache;

/**
 * What happens when a card payment for an order goes through, whether Stripe tells
 * us by webhook or an off-session charge succeeds right away. Safe to call twice.
 */
class OrderPaymentRecorder
{
    public function paid(Order $order, float $amountReceived): void
    {
        // One recorder at a time per order: the webhook and an instant off-session
        // success can arrive together.
        Cache::lock("order-paid:{$order->id}", 10)->block(5, function () use ($order, $amountReceived) {
            $order->refresh();

            if ($order->status === OrderStatus::Paid) {
                return; // already recorded — webhooks can be delivered more than once
            }

            // Paid after we'd already cancelled it as unpaid (its stock is back on sale):
            // give the money straight back rather than fulfil an order we can't stand behind.
            if ($order->status === OrderStatus::Cancelled) {
                app(RefundService::class)->refundAmount($order, $amountReceived, ['kind' => 'late_payment_on_cancelled_order']);
                AdminAlert::create([
                    'type' => 'late_payment_refunded',
                    'message' => "Order {$order->order_number} was paid after it had been cancelled as unpaid — the payment was refunded automatically.",
                ]);

                return;
            }

            if ($order->status !== OrderStatus::Placed) {
                return;
            }

            $order->update(['status' => OrderStatus::Paid, 'placed_at' => $order->placed_at ?? now()]);
            $order->items()->update(['status' => OrderStatus::Paid]);
            app(\App\Services\Integrations\WebhookDispatcher::class)->orderEvent('order.paid', $order->items()->with('order')->get());
            app(\App\Services\Tax\SalesTaxService::class)->recordSale($order);

            // Referral bonus is gated on a real first paid order (not signup).
            if ($order->buyer) {
                app(ReferralService::class)->completeIfEligible($order->buyer);
            }

            // The buyer's receipt, and each seller hears a paid order is waiting for them.
            app(\App\Services\Orders\OrderPaidNotifier::class)->notify($order);

            $fraud = app(FraudScoringService::class)->score($order);
            if ($fraud['flagged']) {
                AdminAlert::create([
                    'type' => 'fraud_review',
                    'message' => "Order {$order->order_number} flagged, risk score {$fraud['risk_score']}: ".json_encode($fraud['signals']),
                ]);
            }
        });
    }
}
