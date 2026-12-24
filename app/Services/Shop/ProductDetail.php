<?php

namespace App\Services\Shop;

use App\Http\Resources\Shop\ShopPresenter;
use App\Models\Bundle;
use App\Models\Product;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Recommendations\RecommendationService;
use App\Services\Shipping\ShippingEstimateService;

/**
 * A product page's facts as the app shows them (price, options, stock, shipping, seller, fitment, reviews) and the
 * rows under it. Shared by the app API (/api/shop/v1/products/{slug}, /related) and the website's phone product page.
 */
class ProductDetail
{
    public function __construct(private ShippingEstimateService $shipping, private RecommendationService $recs) {}

    /** $product needs: category.parent, seller.sellerProfile, media, fitments.make/model/engine, attributeValues.attribute, volumeDiscounts, activeVariants. */
    public function detail(Product $product, ?User $user = null): array
    {
        $shipping = $this->shipping;
        $present = new ShopPresenter;
        $card = $present->prime([$product])->card($product);
        $sp = $product->seller?->sellerProfile;
        $handling = $product->effectiveHandlingDays();
        $policy = $shipping->policyForProduct($product);
        $variants = $product->activeVariants;

        $bundles = Bundle::where('is_active', true)
            ->whereHas('items', fn ($q) => $q->where('product_id', $product->id))
            ->with('products.media', 'products.seller.sellerProfile')->get()
            ->filter(fn ($b) => $b->isAvailable());

        $reviewCounts = $product->reviews()->where('status', 'published')
            ->selectRaw('rating, COUNT(*) as c')->groupBy('rating')->pluck('c', 'rating');
        $saleEvent = $product->activeSaleEvent();

        return $card + [
            'description_html' => $product->description ?: null,
            'oem_number' => $product->oem_number ?: null,
            'category' => $product->category ? [
                'name' => $product->category->name, 'slug' => $product->category->slug,
                'parent' => $product->category->parent ? ['name' => $product->category->parent->name, 'slug' => $product->category->parent->slug] : null,
            ] : null,
            'gallery' => $product->getMedia('images')->map(fn ($m) => [
                'id' => $m->id, 'thumb' => $m->getUrl('thumb'), 'large' => $m->getUrl('webp') ?: $m->getUrl(),
            ])->values(),
            'price_range' => $variants->isNotEmpty() ? [
                'min' => round($variants->min(fn ($v) => $v->effectivePrice()), 2),
                'max' => round($variants->max(fn ($v) => $v->effectivePrice()), 2),
            ] : null,
            'variants' => $variants->map(fn ($v) => [
                'id' => $v->id, 'label' => $v->label, 'options' => $v->options ?? [], 'sku' => $v->sku,
                'price' => round($v->listPrice(), 2), 'sale_price' => $v->salePrice() !== null ? round($v->salePrice(), 2) : null,
                'effective_price' => round($v->effectivePrice(), 2), 'stock' => (int) $v->quantity, 'in_stock' => $v->inStock(),
                'image' => $v->imageUrl('webp'), 'media_id' => $v->media_id,
            ])->values(),
            'stock' => $variants->isNotEmpty() ? (int) $variants->sum('quantity') : (int) $product->quantity,
            'deal' => $product->isOnDeal() && $product->deal_ends_at ? [
                'name' => $saleEvent?->name ?? 'Limited-time deal', 'ends_at' => $product->deal_ends_at->toIso8601String(),
            ] : null,
            'shipping' => [
                'handling_days' => $handling,
                'free' => $policy?->method() === 'free',
                'excluded_states' => $policy?->excluded_states ?: [],
                'eta_from' => now()->addWeekdays(max(0, $handling) + 2)->toDateString(),
                'eta_to' => now()->addWeekdays(max(0, $handling) + 5)->toDateString(),
            ],
            'returns' => ['window_days' => (int) ($sp?->return_window_days ?? 30), 'shipping' => $sp?->return_shipping ?? 'buyer'],
            'vacation' => $sp?->isOnVacation() ? [
                'message' => $sp->vacation_message ?: 'This seller is away — dispatch may be delayed.',
                'until' => $sp->vacation_until?->toDateString(), 'paused' => $sp->salesPaused(),
            ] : null,
            'stock_alert' => $user !== null
                && \App\Models\StockAlert::where('user_id', $user->id)->where('product_id', $product->id)->whereNull('notified_at')->exists(),
            'accepts_offers' => (bool) $product->accepts_offers && $variants->isEmpty(),
            'subscription' => $product->subscription_enabled && $variants->isEmpty() && $product->quantity > 0 && \App\Services\Orders\CheckoutService::isOpen() ? [
                'pct' => (float) $product->subscription_discount_pct,
                'intervals' => collect(Subscription::INTERVALS)->map(fn ($label, $days) => ['days' => $days, 'label' => $label])->values(),
            ] : null,
            'volume_discounts' => $product->volumeDiscounts->map(fn ($t) => [
                'min_quantity' => (int) $t->min_quantity, 'type' => $t->discount_type, 'value' => (float) $t->discount_value,
            ])->values(),
            'attributes' => $product->attributeValues->map(fn ($av) => ['name' => $av->attribute?->name, 'value' => $av->value])->values(),
            'fitments' => $product->fitments->sortBy([['year', 'desc']])->map(fn ($v) => [
                'vehicle_id' => $v->id, 'year' => $v->year, 'make' => $v->make?->name, 'model' => $v->model?->name,
                'engine' => $v->engine?->name, 'trim' => $v->trim, 'position' => $v->pivot?->position, 'notes' => $v->pivot?->notes,
            ])->values(),
            'bundles' => $bundles->map(fn ($b) => [
                'id' => $b->id, 'title' => $b->title, 'price' => round($b->discountedPrice(), 2), 'full_price' => round($b->fullPrice(), 2),
                'savings' => round($b->savings(), 2), 'products' => $present->cards($b->products),
            ])->values(),
            'seller' => $sp ? $present->seller($sp) + ['id' => $product->seller_id] : null,
            // Other stores selling this part (resellers + same part listed by others), best first.
            'other_offers' => app(OtherOffers::class)->for($product)->all(),
            'reviews' => [
                'average' => round((float) $product->avg_rating, 1),
                'count' => (int) $product->reviews_count,
                'breakdown' => collect(range(5, 1))->mapWithKeys(fn ($s) => [$s => (int) ($reviewCounts[$s] ?? 0)]),
            ],
            'questions_count' => $product->questions()->count(),
            'share_url' => route('products.show', $product->slug),
        ];
    }

    public function related(Product $product): array
    {
        $recs = $this->recs;
        $present = new ShopPresenter;
        $load = fn ($items) => Product::listed()->whereIn('id', collect($items)->pluck('id'))
            ->with('seller.sellerProfile', 'media')->withCount('activeVariants')->get()
            ->sortBy(fn ($p) => collect($items)->pluck('id')->search($p->id))->values();

        $companions = $recs->companions($product, 6);
        $together = $load($companions['items']);
        $alsoViewed = $load($recs->alsoViewed($product->id));
        // Never parts for some other car: when this part lists vehicles, "More like this" only shows parts
        // listed for at least one of the same vehicles (the website's rule for its rows too).
        $vehicleIds = $product->fitments()->pluck('vehicles.id');
        $sameCategory = Product::listed()->where('id', '!=', $product->id)->where('category_id', $product->category_id)
            ->when($vehicleIds->isNotEmpty(), fn ($q) => $q->whereHas('fitments', fn ($f) => $f->whereIn('vehicles.id', $vehicleIds)))
            ->with('seller.sellerProfile', 'media')->withCount('activeVariants')->take(10)->get();

        return [
            'frequently_bought' => $present->cards($together),
            'frequently_bought_title' => $companions['title'],
            'also_viewed' => $present->cards($alsoViewed),
            'related' => $present->cards($sameCategory),
        ];
    }
}
