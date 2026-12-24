<?php

namespace App\Services\Shop;

use App\Models\User;
use App\Services\Cart\CartService;
use App\Services\Orders\CheckoutService;
use Illuminate\Support\Collection;

/**
 * The cart as the app sees it (groups per seller, free-shipping progress, fit check, totals). Shared by the
 * app API (/api/shop/v1/cart) and the website's phone cart, so both show the same lines and the same totals.
 */
class CartSummary
{
    /** @param  array<int|string, string>|null  $speeds  seller id => delivery speed; null = the website's saved choice */
    public static function build(CartService $cart, CheckoutService $checkout, ?User $user = null, ?string $coupon = null, ?string $state = null, ?array $speeds = null): array
    {
        $speeds ??= (array) session('checkout.speeds', []);
        $q = $checkout->quote($cart, $user, $coupon, $state, $speeds);
        /** @var Collection $lines */
        $lines = $q['lines'];

        $groups = $lines->groupBy(fn ($l) => $l['product']->seller_id)->map(function ($group, $sellerId) use ($q) {
            $sp = $group->first()['product']->seller?->sellerProfile;

            return [
                'seller' => $sp ? ['name' => $sp->business_name, 'slug' => $sp->slug, 'logo' => $sp->logoUrl(), 'away' => $sp->salesPaused()] : null,
                'seller_id' => (int) $sellerId,
                'subtotal' => round($group->sum('line_total'), 2),
                'shipping' => round((float) ($q['shipping_per_seller'][$sellerId] ?? 0), 2),
                // Delivery speeds this store offers (Standard always; Expedited / One-day if set).
                'speed' => $q['shipping_speeds'][$sellerId] ?? 'standard',
                'speed_options' => $q['shipping_options'][$sellerId] ?? [],
                'lines' => $group->map(fn ($l) => [
                    'product_id' => $l['cart_product_id'] ?? $l['product']->id,
                    'variant_id' => $l['cart_variant_id'] ?? $l['variant']?->id,
                    'slug' => $l['product']->slug,
                    'title' => $l['product']->title,
                    'variant' => $l['variant']?->label,
                    'image' => $l['variant']?->imageUrl('thumb') ?: ($l['product']->getFirstMediaUrl('images', 'thumb') ?: null),
                    'unit_price' => round((float) $l['unit_price'], 2),
                    'list_unit_price' => round((float) ($l['list_unit_price'] ?? $l['unit_price']), 2),
                    'quantity' => (int) $l['quantity'],
                    'line_total' => round((float) $l['line_total'], 2),
                    'max' => (int) ($l['variant']?->quantity ?? $l['product']->quantity),
                ])->values(),
            ];
        })->values();

        return [
            'count' => (int) $lines->sum('quantity'),
            'groups' => $groups,
            'subtotal' => $q['subtotal'],
            'shipping' => round($q['shipping'], 2),
            'shipping_free' => $q['shipping_free'],
            'free_threshold' => $q['free_threshold'],
            'coupon_discount' => $q['coupon_discount'],
            'coupon_message' => $q['coupon_message'],
            'bundle_savings' => $q['bundle_savings'],
            'bundles' => $q['bundles'],
            'credits_available' => round((float) $q['credits_available'], 2),
            'blocked' => $q['blocked_titles'],
            'tax_note' => $q['tax_collecting'] ? 'Sales tax is added at checkout.' : null,
            'checkout_open' => \App\Services\Orders\CheckoutService::isOpen(),
            'fit' => $q['fit'],
            'estimated_total' => $q['estimated_total'],
        ];
    }
}
