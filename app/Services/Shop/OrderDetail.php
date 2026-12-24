<?php

namespace App\Services\Shop;

use App\Enums\OrderStatus;
use App\Models\BuyerClaim;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Services\Buyer\OrderActions;
use App\Services\FitGuarantee;
use App\Services\ReviewService;

/**
 * A buyer's order as the app shows it (list card, detail, timeline, what they can do next). Shared by the
 * app API (/api/shop/v1/orders) and the website's phone order pages, so both always match.
 */
class OrderDetail
{
    /** One row of the orders list. Load items.product.media first. */
    public static function card(Order $o): array
    {
        return [
            'number' => $o->order_number,
            'status' => $o->status->value,
            'status_label' => self::headline($o),
            'total' => round((float) $o->total, 2),
            'placed_at' => ($o->placed_at ?? $o->created_at)?->toIso8601String(),
            'items_count' => (int) $o->items->sum('quantity'),
            // "Brembo rotor" or "Brembo rotor + 2 more" — what's in the box at a glance.
            'summary' => (string) $o->items->first()?->product_title.($o->items->count() > 1 ? ' + '.($o->items->count() - 1).' more' : ''),
            'images' => $o->items->take(4)->map(fn ($i) => $i->product?->getFirstMediaUrl('images', 'thumb') ?: null)->filter()->values(),
            'progress' => self::progress($o),
        ];
    }

    public static function detail(Order $order, ?User $user): array
    {
        $reviews = app(ReviewService::class);
        $order->load('items.product.media', 'items.seller.sellerProfile', 'items.statusHistory', 'items.returnRequests.events');

        return [
            'number' => $order->order_number,
            'status' => $order->status->value,
            'status_label' => self::headline($order),
            'status_note' => self::note($order),
            'placed_at' => ($order->placed_at ?? $order->created_at)?->toIso8601String(),
            'pay_by' => $order->status === OrderStatus::Placed
                ? $order->created_at->copy()->addHours((int) config('marketplace.unpaid_order_hours', 48))->toIso8601String() : null,
            'totals' => [
                'subtotal' => round((float) $order->subtotal, 2),
                'shipping' => round((float) $order->shipping_total, 2),
                'tax' => round((float) $order->tax_total, 2),
                'discount' => round((float) $order->discount_total, 2),
                'credits' => round((float) $order->credits_used, 2),
                'total' => round((float) $order->total, 2),
            ],
            'ship_to' => $order->shipping_address,
            'progress' => self::progress($order),
            'items' => $order->items->map(function (OrderItem $item) use ($user, $reviews) {
                $return = $item->returnRequests->sortByDesc('id')->first(fn ($r) => in_array($r->status, ['requested', 'approved', 'received'], true))
                    ?? $item->returnRequests->sortByDesc('id')->first();
                $claim = BuyerClaim::where('order_item_id', $item->id)->latest('id')->first();
                $status = $item->status->value;
                $delivered = in_array($status, ['delivered', 'payout_released'], true);

                return [
                    'id' => $item->id,
                    'title' => $item->product_title,
                    'variant' => $item->variant_label,
                    'slug' => $item->product?->slug,
                    'product_id' => $item->product_id,
                    'image' => $item->product?->getFirstMediaUrl('images', 'thumb') ?: null,
                    'quantity' => (int) $item->quantity,
                    'unit_price' => round((float) $item->unit_price, 2),
                    'line_total' => round((float) $item->line_total, 2),
                    'status' => $status,
                    'status_label' => $item->status->buyerLabel(),
                    'seller' => $item->seller?->sellerProfile ? ['name' => $item->seller->sellerProfile->business_name, 'slug' => $item->seller->sellerProfile->slug] : null,
                    'tracking' => $item->tracking_number ? [
                        'carrier' => $item->carrier, 'number' => $item->tracking_number, 'url' => $item->trackingUrl(),
                        'shipped_at' => $item->shipped_at?->toIso8601String(), 'delivered_at' => $item->delivered_at?->toIso8601String(),
                    ] : null,
                    'timeline' => $item->statusHistory->where('status', '!=', 'payout_released')->sortBy('created_at')->map(fn ($h) => [
                        'status' => $h->status,
                        'label' => OrderStatus::tryFrom((string) $h->status)?->buyerLabel() ?? ucfirst(str_replace('_', ' ', (string) $h->status)),
                        'note' => $h->note,
                        'at' => $h->created_at?->toIso8601String(),
                    ])->values(),
                    'delivery' => $item->speedLabel(),
                    'fit' => $item->fit_vehicle_label ? ['vehicle' => $item->fit_vehicle_label, 'guaranteed' => (bool) $item->fit_confirmed] : null,
                    'return' => $return ? [
                        'id' => $return->id, 'rma' => $return->rma_number, 'status' => $return->status, 'reason' => $return->reason,
                        'resolution' => $return->resolution_note, 'fit_guarantee' => (bool) $return->fit_guarantee,
                        'escalated' => $return->escalated_at !== null,
                        // Prepaid return label: print it, stick it on the box, drop it off.
                        'label' => $return->label_url ? [
                            'url' => $return->label_url, 'carrier' => $return->label_carrier, 'tracking' => $return->label_tracking,
                            'paid_by' => $return->label_paid_by, 'cost' => round((float) $return->label_cost, 2),
                        ] : null,
                        'can_escalate' => $return->escalated_at === null && in_array($return->status, ['requested', 'approved'], true),
                        'events' => $return->events->map(fn ($e) => [
                            'event' => $e->event, 'by' => $e->actor_role, 'note' => $e->note, 'at' => $e->created_at?->toIso8601String(),
                        ])->values(),
                    ] : null,
                    'claim' => $claim ? ['number' => $claim->claim_number, 'status' => $claim->status, 'reason' => BuyerClaim::REASONS[$claim->reason] ?? $claim->reason] : null,
                    'can' => [
                        'confirm_delivery' => in_array($status, ['shipped', 'out_for_delivery'], true),
                        'return' => $delivered && ! ($return && in_array($return->status, ['requested', 'approved', 'received'], true)) && $item->isWithinReturnWindow(),
                        'claim' => in_array($status, OrderActions::CLAIM_ELIGIBLE, true) && ! ($claim && in_array($claim->status, ['open', 'seller_responded', 'escalated'], true)),
                        'review' => $user && $item->product ? $delivered && $reviews->canReview($user, $item->product) : false,
                        'message_seller' => (bool) $item->seller_id && (bool) $user,
                    ],
                    'return_deadline' => $item->returnDeadline()?->toIso8601String(),
                    'return_reasons' => $delivered ? OrderActions::returnReasons($item) : [],
                ];
            })->values(),
            'claim_reasons' => collect(BuyerClaim::REASONS)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
            'fit_guarantee_reason' => FitGuarantee::REASON,
        ];
    }

    /**
     * The order's status in a few words, from its items (an order is "Paid" while its items are
     * already being packed or shipped, so the order row alone would undersell it).
     */
    public static function headline(Order $order): string
    {
        $s = $order->items->map(fn ($i) => $i->status->value);
        $any = fn (array $set) => $s->contains(fn ($v) => in_array($v, $set, true));
        $all = fn (array $set) => $s->isNotEmpty() && $s->every(fn ($v) => in_array($v, $set, true));

        return match (true) {
            $order->status === OrderStatus::Cancelled || $all(['cancelled']) => 'Cancelled',
            $order->status === OrderStatus::Placed => 'Awaiting payment',
            $all(['refunded', 'cancelled']) => 'Refunded',
            $any(['return_requested', 'return_approved']) => 'Return in progress',
            $any(['disputed']) => 'Under review',
            $all(['delivered', 'payout_released', 'refunded', 'cancelled']) => 'Delivered',
            $any(['out_for_delivery']) => 'Out for delivery',
            $all(['shipped', 'out_for_delivery', 'delivered', 'payout_released', 'refunded', 'cancelled']) => 'Shipped',
            $any(['shipped', 'delivered', 'payout_released']) => 'Partly shipped',
            $any(['seller_accepted']) => 'Preparing to ship',
            default => 'Order confirmed',
        };
    }

    /** One plain sentence under the headline: what happens next. */
    public static function note(Order $order): string
    {
        return match (self::headline($order)) {
            'Cancelled' => 'This order was cancelled. Any payment has been refunded to your original payment method.',
            'Awaiting payment' => 'Finish paying to send this order to the sellers.',
            'Refunded' => 'Your refund has been sent to your original payment method.',
            'Return in progress' => 'We\'ll keep you posted on your return below.',
            'Under review' => 'A Panmotive specialist is reviewing this order.',
            'Delivered' => 'Everything has arrived. Your payment has been released to the sellers.',
            'Out for delivery' => 'Your package is on the truck and should arrive today.',
            'Shipped' => 'Everything is on the way. Confirm delivery once it arrives.',
            'Partly shipped' => 'Some items are on the way; the rest are still being prepared.',
            'Preparing to ship' => 'The sellers are packing your items. Your payment stays held until delivery.',
            default => 'Your payment went through. The sellers will confirm and ship your items soon.',
        };
    }

    /** 0–4: placed → paid → shipped → delivered (for the progress bar). */
    public static function progress(Order $order): int
    {
        $statuses = $order->items->map(fn ($i) => $i->status->value);

        return match (true) {
            $order->status === OrderStatus::Cancelled => 0,
            $statuses->isNotEmpty() && $statuses->every(fn ($s) => in_array($s, ['delivered', 'payout_released', 'return_requested', 'return_approved', 'refunded'], true)) => 4,
            $statuses->contains(fn ($s) => in_array($s, ['shipped', 'out_for_delivery'], true)) => 3,
            $order->status !== OrderStatus::Placed => 2,
            default => 1,
        };
    }
}
