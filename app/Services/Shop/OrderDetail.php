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
            'status_label' => $o->status->buyerLabel(),
            'total' => round((float) $o->total, 2),
            'placed_at' => ($o->placed_at ?? $o->created_at)?->toIso8601String(),
            'items_count' => (int) $o->items->sum('quantity'),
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
            'status_label' => $order->status->buyerLabel(),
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
                        'label' => OrderStatus::tryFrom((string) $h->status)?->label() ?? ucfirst(str_replace('_', ' ', (string) $h->status)),
                        'note' => $h->note,
                        'at' => $h->created_at?->toIso8601String(),
                    ])->values(),
                    'fit' => $item->fit_vehicle_label ? ['vehicle' => $item->fit_vehicle_label, 'guaranteed' => (bool) $item->fit_confirmed] : null,
                    'return' => $return ? [
                        'id' => $return->id, 'rma' => $return->rma_number, 'status' => $return->status, 'reason' => $return->reason,
                        'resolution' => $return->resolution_note, 'fit_guarantee' => (bool) $return->fit_guarantee,
                        'escalated' => $return->escalated_at !== null,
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
