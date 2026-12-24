<?php

namespace App\Services\Shop;

use App\Models\Product;
use App\Services\Seo\DuplicateGroups;
use App\Services\Shipping\ShippingEstimateService;
use Illuminate\Support\Collection;

/**
 * "Also sold by" — every other way to buy the part on this page, the way big marketplaces show
 * "Other sellers" next to the featured one:
 *
 *  - Stores that resell this exact listing through the Supply Network (same part, same price, shipped
 *    by this page's seller; the buyer may simply prefer that store).
 *  - Other sellers listing the same part themselves (same brand + part number, see DuplicateGroups).
 *
 * Shown on the original listing only. A reseller's own page keeps that store as the seller: it found
 * the buyer, so its page doesn't send them to other stores.
 *
 * Best first: in stock (and the store taking orders), then lowest price with shipping, then quickest dispatch, then seller rating.
 */
class OtherOffers
{
    public function __construct(private DuplicateGroups $dupes, private ShippingEstimateService $shipping) {}

    /** @return Collection<int, array<string, mixed>> */
    public function for(Product $product): Collection
    {
        if ($product->source_product_id) {
            return collect();
        }

        $resold = Product::listed()->where('products.source_product_id', $product->id)
            ->with('seller.sellerProfile')->get()
            ->map(fn (Product $copy) => $this->offer($copy, $product, true));

        $others = $this->dupes->othersFor($product)
            ->map(fn (Product $o) => $this->offer($o, $o, false));

        return $resold->concat($others)
            ->filter(fn ($o) => $o['store'] !== null)
            ->sortBy(fn ($o) => [
                $o['in_stock'] && ! $o['paused'] ? 0 : 1,
                round($o['price'] + ($o['shipping'] ?? 0), 2),
                $o['handling_days'],
                -$o['rating'],
                $o['resold'] ? 1 : 0,
                $o['product_id'],
            ])->values();
    }

    /** One row: $listing is what the buyer opens, $shipped is what actually ships (the same unless resold). */
    private function offer(Product $listing, Product $shipped, bool $resold): array
    {
        $profile = $listing->seller?->sellerProfile;
        $stock = $shipped->hasVariants() ? (int) $shipped->activeVariants()->sum('quantity') : (int) $shipped->quantity;
        $shipping = $this->shipping->singleItemRate($shipped);

        return [
            'product_id' => $listing->id,
            'slug' => $listing->slug,
            'store' => $profile?->business_name,
            'store_slug' => $profile?->slug,
            'rating' => round((float) ($profile?->rating ?? 0), 1),
            'rating_count' => (int) ($profile?->rating_count ?? 0),
            'condition' => Product::CONDITIONS[$shipped->condition] ?? 'New',
            'in_stock' => $stock > 0,
            'price' => round($listing->effectivePrice(), 2),
            'shipping' => round($shipping, 2),
            'handling_days' => max(0, (int) $shipped->effectiveHandlingDays()),
            'resold' => $resold,
            'ships_from' => $resold ? $shipped->seller?->sellerProfile?->business_name : null,
            'paused' => (bool) $profile?->salesPaused(),
        ];
    }
}
