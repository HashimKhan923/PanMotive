<?php

namespace App\Services\Fulfilment;

use App\Enums\OrderStatus;
use App\Jobs\ReleaseSellerPayout;
use App\Models\AdminAlert;
use App\Models\OrderItem;
use Illuminate\Support\Collection;

/**
 * Moves order lines along from the carrier's tracking (through EasyPost): "out for delivery",
 * then "delivered" (which starts the seller's payout and emails the buyer). Used for labels bought
 * on Panmotive and for tracking numbers a seller typed in themselves.
 */
class TrackingUpdater
{
    /** @param  array<string, mixed>  $tracker  EasyPost tracker object */
    public function apply(array $tracker): void
    {
        $trackingNumber = $tracker['tracking_code'] ?? null;
        $status = $tracker['status'] ?? null;
        if (! $trackingNumber || ! in_array($status, ['delivered', 'out_for_delivery'], true)) {
            return;
        }

        // Only lines on their way move. A late carrier update must never bring back a line that was
        // refunded, cancelled or returned, because "delivered" would then pay the seller for it.
        // One tracking number can cover several lines of a combined shipment.
        $items = OrderItem::where('tracking_number', $trackingNumber)
            ->whereIn('status', [OrderStatus::Shipped, OrderStatus::OutForDelivery])
            ->with('order')
            ->get();

        $delivered = collect();
        foreach ($items as $orderItem) {
            if ($status === 'delivered') {
                // "Delivered" pays the seller: a parcel that went to another ZIP code isn't this order.
                if ($wrongZip = $this->wrongDestination($orderItem, $tracker)) {
                    AdminAlert::firstOrCreate([
                        'type' => 'tracking_wrong_address',
                        'related_order_item_id' => $orderItem->id,
                        'resolved_at' => null,
                    ], ['message' => "Order {$orderItem->order?->order_number}: tracking {$trackingNumber} was delivered to ZIP {$wrongZip}, not the buyer's ZIP. Not marked delivered and the payout is waiting — please check with the seller."]);

                    continue;
                }
                $orderItem->update(['status' => OrderStatus::Delivered, 'delivered_at' => now()]);
                $orderItem->statusHistory()->create(['status' => OrderStatus::Delivered->value, 'note' => 'Delivered (carrier tracking).']);
                app(\App\Services\Integrations\WebhookDispatcher::class)->orderEvent('order.delivered', [$orderItem->fresh('order')]);
                ReleaseSellerPayout::dispatch($orderItem->id);
                $delivered->push($orderItem);
            } elseif ($orderItem->status !== OrderStatus::OutForDelivery) {
                $orderItem->update(['status' => OrderStatus::OutForDelivery]);
            }
        }

        $this->tellBuyers($delivered);
    }

    /** The delivery ZIP the carrier reports, when it's a different one from the buyer's; else null. */
    private function wrongDestination(OrderItem $item, array $tracker): ?string
    {
        $shipTo = substr(preg_replace('/\D/', '', (string) ($item->order?->shipping_address['postal_code'] ?? '')), 0, 5);
        // Only the carrier's stated destination (a scan location can be a nearby depot).
        $where = (string) data_get($tracker, 'carrier_detail.destination_location');
        if ($shipTo === '' || ! preg_match('/\b(\d{5})(?:-\d{4})?\b/', $where, $m)) {
            return null; // the carrier didn't say where: trust it
        }

        return $m[1] === $shipTo ? null : $m[1];
    }

    /** One "delivered" email per package. */
    private function tellBuyers(Collection $delivered): void
    {
        foreach ($delivered->groupBy('order_id') as $package) {
            $order = $package->first()->order;
            try {
                $mail = new \App\Notifications\OrderDelivered($order, $package->values());
                if ($order->buyer) {
                    $order->buyer->notify($mail);
                } elseif ($order->guest_email) {
                    \Illuminate\Support\Facades\Notification::route('mail', $order->guest_email)->notify($mail);
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}
