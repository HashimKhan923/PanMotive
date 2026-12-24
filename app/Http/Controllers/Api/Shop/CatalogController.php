<?php

namespace App\Http\Controllers\Api\Shop;

use App\Http\Controllers\Controller;
use App\Http\Resources\Shop\ShopPresenter;
use App\Models\Banner;
use App\Models\Brand;
use App\Models\Bundle;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductView;
use App\Models\Subscription;
use App\Services\GarageService;
use App\Services\Recommendations\RecommendationService;
use App\Services\Search\CatalogSearch;
use App\Services\Search\ShopQuery;
use App\Services\Shipping\ShippingEstimateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** Browsing in the shopping app: home, categories, search + filters, product pages, deals. */
class CatalogController extends Controller
{
    /** Which parts of the shop are switched on, so the app hides what would only lead to "not available". */
    public function features(): JsonResponse
    {
        return response()->json([
            'checkout' => \App\Services\Orders\CheckoutService::isOpen(),
            'plus' => \App\Services\Membership\MembershipService::enabled(),
            'guides' => \App\Models\Guide::published()->exists(),
            'seller_signups' => (bool) config('marketplace.platform.seller_signups', true),
        ]);
    }

    /** Everything the home screen shows, in one call. */
    public function home(Request $request, \App\Services\Shop\HomeFeed $feed): JsonResponse
    {
        $present = new ShopPresenter;
        $home = $feed->build($request->user());
        $vehicle = $home['vehicle'];
        $banners = $home['banners'];

        return response()->json([
            'hero' => [
                'badge' => config('marketplace.platform.hero_badge'),
                'line_1' => config('marketplace.platform.hero_line_1'),
                'line_2' => config('marketplace.platform.hero_line_2'),
                'accent' => config('marketplace.platform.hero_accent'),
                'text' => config('marketplace.platform.hero_text'),
                'points' => array_values(array_filter([
                    config('marketplace.platform.hero_point_1'), config('marketplace.platform.hero_point_2'), config('marketplace.platform.hero_point_3'),
                ])),
                // The photo slider's settings (Admin → Content → Homepage); slides come in banners.hero.
                'slider' => [
                    'effect' => (string) config('marketplace.platform.hero_slider_effect', 'cut'),
                    'seconds' => max(3, min(20, (int) config('marketplace.platform.hero_slider_seconds', 6))),
                    'captions' => (bool) config('marketplace.platform.hero_slider_captions', true),
                ],
            ],
            'announcement' => $this->announcement(),
            'garage' => $vehicle,
            'categories' => $home['categories']->map(fn ($c) => $present->category($c))->values(),
            'banners' => collect($banners)->map(fn ($group) => collect($group)->map(fn ($b) => $present->banner($b))->values()),
            'deals' => $home['deals'],
            'for_vehicle' => $home['for_vehicle'],
            'from_followed' => $home['from_followed'],
            'new' => $home['new'],
        ]);
    }

    public function categories(): JsonResponse
    {
        $present = new ShopPresenter;
        $all = Category::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(['id', 'parent_id', 'name', 'slug']);
        $roots = Category::shopRoots();

        return response()->json([
            'categories' => $roots->map(function ($root) use ($all, $present) {
                $row = $present->category($root);
                $row['children'] = $all->where('parent_id', $root->id)->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'slug' => $c->slug])->values();

                return $row;
            })->values(),
        ]);
    }

    /** The shop / search results — the same search and filters as the website's shop page. */
    public function products(Request $request): JsonResponse
    {
        $request->validate([
            'q' => 'nullable|string|max:120', 'category' => 'nullable|string|max:120', 'brand' => 'nullable|string|max:120', 'condition' => 'nullable|in:new,open_box,used,refurbished',
            'make' => 'nullable|string|max:80', 'model' => 'nullable|string|max:80', 'vehicleId' => 'nullable|integer',
            'sort' => 'nullable|in:,relevance,newest,price_asc,price_desc', 'page' => 'nullable|integer|min:1|max:500',
            'per_page' => 'nullable|integer|min:6|max:48', 'facets' => 'nullable|boolean',
        ]);

        $search = ShopQuery::make($request->only(['q', 'category', 'brand', 'condition', 'make', 'model', 'vehicleId', 'sort']));
        $results = $search->results((int) $request->input('per_page', 24), (int) $request->input('page', 1));
        $results->getCollection()->loadCount('activeVariants');

        $present = new ShopPresenter;
        $out = [
            'products' => $present->cards($results->getCollection()),
            'meta' => ShopPresenter::page($results),
            'notice' => $search->fallbackNotice ?: null,
        ];

        // Filter counts only on the first page (the filter sheet needs them once).
        if ($request->boolean('facets', true) && $results->currentPage() === 1) {
            $out['facets'] = [
                'categories' => $search->categoryTree()->map(fn ($c) => $present->category($c))->values(),
                'conditions' => $search->conditionCounts(),
                'selected_category' => $search->selectedCategory()?->only(['name', 'slug', 'parent_id']),
                // Same brand list as the website's shop filter: brands with listings under the other filters.
                'brands' => (function () use ($search, $request) {
                    $counts = $search->brandCounts();

                    return Brand::orderBy('name')->get(['id', 'name', 'slug'])
                        ->map(fn ($b) => ['name' => $b->name, 'slug' => $b->slug, 'count' => (int) ($counts[$b->id] ?? 0)])
                        ->filter(fn ($b) => $b['count'] > 0 || $b['slug'] === $request->input('brand'))->values();
                })(),
                'selected_brand' => $request->filled('brand') ? Brand::where('slug', $request->input('brand'))->first(['name', 'slug']) : null,
            ];
        }

        return response()->json($out);
    }

    public function product(Request $request, string $slug, \App\Services\Shop\ProductDetail $details): JsonResponse
    {
        $product = Product::query()->where('slug', $slug)->listed()
            ->with([
                'category.parent', 'seller.sellerProfile', 'media',
                'fitments.make', 'fitments.model', 'fitments.engine',
                'attributeValues.attribute', 'volumeDiscounts', 'activeVariants',
            ])->withCount('activeVariants')->firstOrFail();

        $product->increment('views_count');
        ProductView::create([
            'product_id' => $product->id,
            'viewer_key' => $request->user()
                ? 'u'.$request->user()->id
                : 'a'.substr((string) (app()->bound('shop.device') ? app('shop.device') : $request->ip()), 0, 40),
            'viewed_at' => now(),
        ]);

        return response()->json(['product' => $details->detail($product, $request->user())]);
    }

    /** Recommendations under a product, loaded after the page so it opens fast. */
    public function related(int $id, \App\Services\Shop\ProductDetail $details): JsonResponse
    {
        return response()->json($details->related(Product::listed()->findOrFail($id)));
    }

    /** Products by id, in the order asked — for the recently viewed row the app keeps on the phone. */
    public function byIds(Request $request): JsonResponse
    {
        $ids = collect(explode(',', (string) $request->query('ids')))->map(fn ($v) => (int) $v)->filter()->unique()->take(30)->values();
        $products = Product::listed()->whereIn('id', $ids)->with('seller.sellerProfile', 'media')->withCount('activeVariants')->get()
            ->sortBy(fn ($p) => $ids->search($p->id))->values();

        return response()->json(['products' => (new ShopPresenter)->cards($products)]);
    }

    public function deals(Request $request): JsonResponse
    {
        $deals = Product::onDeal()->listed()->original()->with('seller.sellerProfile', 'media')->withCount('activeVariants')
            ->orderByRaw('CASE WHEN deal_ends_at IS NULL THEN 1 ELSE 0 END, deal_ends_at ASC')
            ->orderByRaw('(price - sale_price) / price DESC')
            ->paginate(24, ['*'], 'page', (int) $request->input('page', 1));

        $present = new ShopPresenter;
        $out = ['products' => $present->cards($deals->getCollection()), 'meta' => ShopPresenter::page($deals)];

        if ($deals->currentPage() === 1) {
            $top = Product::onDeal()->listed()->original()->with('seller.sellerProfile', 'media')->withCount('activeVariants')
                ->orderByRaw('(price - sale_price) / price DESC')->first();
            $out['deal_of_the_day'] = $top ? $present->prime([$top])->card($top) : null;
            $out['total'] = $deals->total();
        }

        return response()->json($out);
    }

    /** Suggestions while typing — the same search as the results page. */
    public function suggest(Request $request, CatalogSearch $search, GarageService $garage): JsonResponse
    {
        $q = trim(mb_substr((string) $request->query('q', ''), 0, 80));
        if (mb_strlen($q) < 2) {
            return response()->json(['products' => [], 'categories' => []]);
        }

        $vehicleId = $garage->vehicleId();
        // Cache only what's the same for everyone; "fits" and "saved" are worked out per shopper below.
        $data = Cache::remember('app.suggest.'.md5(mb_strtolower($q)), 60, function () use ($q, $search) {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';

            return [
                'ids' => $search->orderByRelevance($search->apply(Product::listed()->original(), $q), $q)->take(6)->pluck('products.id')->all(),
                'categories' => Category::where('is_active', true)->where('name', 'like', $like)->orderBy('name')->take(4)
                    ->get(['name', 'slug'])->map(fn ($c) => ['name' => $c->name, 'slug' => $c->slug])->all(),
            ];
        });
        $ids = collect($data['ids']);
        $products = Product::listed()->whereIn('id', $ids)->with('media', 'seller.sellerProfile')->withCount('activeVariants')->get()
            ->sortBy(fn ($p) => $ids->search($p->id))->values();

        return response()->json([
            'products' => (new ShopPresenter)->cards($products),
            'categories' => $data['categories'],
            'vehicle' => $vehicleId ? $garage->label() : null,
        ]);
    }

    /** @return array<string, mixed>|null the admin's site-wide announcement while it's on */
    private function announcement(): ?array
    {
        $text = trim((string) config('marketplace.platform.announcement'));
        $until = config('marketplace.platform.announcement_until');
        if (\App\Services\Shop\HomeFeed::announcement() === null) {
            return null;
        }
        $link = config('marketplace.platform.announcement_link');

        return [
            'text' => $text,
            'tone' => config('marketplace.platform.announcement_tone', 'accent'),
            'link' => $link ? \App\Http\Resources\Shop\AppLink::from($link) : null,
        ];
    }
}
