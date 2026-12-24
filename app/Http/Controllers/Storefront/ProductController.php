<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\Marketing\OffsiteAdsService;
use App\Services\RecentlyViewedService;
use Illuminate\Support\Facades\Cookie;

class ProductController extends Controller
{
    public function show(string $slug, RecentlyViewedService $recentlyViewed)
    {
        $product = Product::query()
            ->where('slug', $slug)
            ->listed()
            ->with([
                'brand', 'category.parent', 'seller.sellerProfile',
                'fitments.make', 'fitments.model', 'fitments.engine',
                'attributeValues.attribute', 'volumeDiscounts', 'activeVariants',
            ])
            ->first();

        if (! $product) {
            return $this->gone($slug);
        }

        $bundles = \App\Models\Bundle::where('is_active', true)
            ->whereHas('items', fn ($q) => $q->where('product_id', $product->id))
            ->with('products')->get()
            // Only offer bundles a buyer can actually complete right now.
            ->filter(fn ($b) => $b->isAvailable());

        $product->increment('views_count');
        \App\Models\SearchLog::recordClick($product->id);   // opened soon after a search on Panmotive

        $viewerKey = auth()->id() ? 'u'.auth()->id() : 's'.substr(session()->getId(), 0, 40);

        \App\Models\ProductView::create([
            'product_id' => $product->id,
            'viewer_key' => $viewerKey,
            'viewed_at' => now(),
        ]);

        // Arrived from one of our Offsite Ads (feed links carry ?oa=<channel>): remember
        // the seller for the attribution window so a later order is credited to the ad.
        if (request()->filled('oa')) {
            $cookie = app(OffsiteAdsService::class)->recordClick(
                $product, (string) request('oa'), $viewerKey, request()->cookie(OffsiteAdsService::COOKIE)
            );
            if ($cookie) {
                Cookie::queue(OffsiteAdsService::COOKIE, $cookie, 60 * 24 * (int) config('marketplace.offsite_ads.attribution_days'));
            }
        }

        $recent = \App\Models\Product::primeForCards($recentlyViewed->products(excludeId: $product->id, limit: 6));
        $recentlyViewed->push($product->id);

        // Phones get the app's product screen, from the same data the app's API returns.
        $details = app(\App\Services\Shop\ProductDetail::class);
        $phone = $details->detail($product->loadMissing('media')->loadCount('activeVariants'), auth()->user());
        $phoneRelated = $details->related($product);
        $phoneRecent = (new \App\Http\Resources\Shop\ShopPresenter)->cards($recent);

        return view('storefront.products.show', compact('product', 'recent', 'bundles', 'phone', 'phoneRelated', 'phoneRecent'));
    }

    /**
     * A listing that isn't showing any more. Deleted → permanent move (301) to its category, so
     * Google passes the page's ranking there; paused, out of review or seller suspended → temporary
     * move (302), because it may come back. Unknown address → normal "not found".
     */
    private function gone(string $slug)
    {
        $old = Product::withTrashed()->where('slug', $slug)->with('category')->first();
        abort_unless($old, 404);

        // A resold listing that is off sale (partnership ended, Supply Network switched off): the
        // same part is still on the supplier's own page, so a shared link lands there. Temporary,
        // as the resold listing may come back.
        if ($old->source_product_id && ($source = $old->source) && $source->isListed()) {
            return redirect()->route('products.show', $source->slug, 302);
        }

        // The closest page that still has listings: this part for the same vehicle, the vehicle,
        // then the category — and only then the whole shop.
        $pages = app(\App\Services\Seo\LandingPages::class);
        $cat = $old->category?->is_active ? $old->category : null;
        $candidates = [];
        if ($v = $old->fitments()->with('make', 'model')->first()) {
            if ($v->make && $v->model) {
                if ($cat) {
                    $candidates[] = new \App\Support\Seo\Landing('year_category', $v->make, $v->model, $v->year, $cat);
                }
                $candidates[] = new \App\Support\Seo\Landing('year', $v->make, $v->model, $v->year);
                $candidates[] = new \App\Support\Seo\Landing('model', $v->make, $v->model);
            }
        }
        if ($cat) {
            $candidates[] = new \App\Support\Seo\Landing('category', category: $cat);
            if ($cat->parent) {
                $candidates[] = new \App\Support\Seo\Landing('category', category: $cat->parent);
            }
        }
        $landing = collect($candidates)->first(fn ($l) => $pages->count($l) > 0);
        $target = $landing?->url() ?? ($cat ? route('products.index', ['category' => $cat->slug]) : route('products.index'));

        return redirect()->to($target, $old->trashed() ? 301 : 302);
    }
}
