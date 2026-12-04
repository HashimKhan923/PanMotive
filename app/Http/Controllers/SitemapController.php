<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use App\Models\SellerProfile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Sitemaps: the list of every page we want in Google, split by kind so Search Console can show
 * how each kind is doing. /sitemap.xml is the index; it points to /sitemaps/{kind}-{n}.xml.
 * Only pages worth finding are listed — empty categories, hidden listings and resold copies are not.
 */
class SitemapController extends Controller
{
    public const PER_FILE = 2000;

    public function index()
    {
        $xml = Cache::remember('sitemap.index.v'.Product::catalogVersion(), now()->addHours(6), function () {
            $parts = collect(['pages', 'categories', 'brands', 'sellers'])->map(fn ($t) => route('sitemap.part', [$t, 1]));
            $pages = max(1, (int) ceil($this->products()->count() / self::PER_FILE));
            foreach (range(1, $pages) as $n) {
                $parts->push(route('sitemap.part', ['products', $n]));
            }

            return view('seo.sitemap-index', ['parts' => $parts, 'lastmod' => now()->toAtomString()])->render();
        });

        return $this->xml($xml);
    }

    public function show(string $type, int $page)
    {
        abort_if($page < 1 || ($type !== 'products' && $page !== 1), 404);

        $xml = Cache::remember("sitemap.{$type}.{$page}.v".Product::catalogVersion(), now()->addHours(6), function () use ($type, $page) {
            $urls = match ($type) {
                'pages' => $this->pageUrls(),
                'categories' => $this->categoryUrls(),
                'brands' => $this->brandUrls(),
                'sellers' => $this->sellerUrls(),
                'products' => $this->productUrls($page),
            };

            return view('seo.sitemap-urls', ['urls' => $urls])->render();
        });

        abort_if($type === 'products' && $page > 1 && ! str_contains($xml, '<loc>'), 404);

        return $this->xml($xml);
    }

    /** Listings Google should know about: live, the seller's own (not a resold copy). */
    public function products()
    {
        return Product::listed()->original();
    }

    /** @return Collection<int, array{loc: string, lastmod?: string, images?: list<string>}> */
    private function pageUrls(): Collection
    {
        $fixed = collect(['home', 'products.index', 'deals.index', 'find-parts', 'plus.show', 'fit-guarantee', 'privacy', 'terms'])
            ->map(fn ($r) => ['loc' => route($r)]);

        return $fixed->merge(Page::where('is_published', true)->get(['slug', 'updated_at'])
            ->map(fn ($p) => ['loc' => route('pages.show', $p->slug), 'lastmod' => $p->updated_at?->toAtomString()]));
    }

    /** Categories with at least one live listing (in it or in one of its subcategories). */
    public function categoryUrls(): Collection
    {
        $counts = $this->products()->reorder()->selectRaw('category_id, COUNT(*) AS c, MAX(updated_at) AS last')
            ->groupBy('category_id')->get()->keyBy('category_id');
        $cats = Category::where('is_active', true)->get(['id', 'parent_id', 'slug', 'updated_at']);

        return $cats->filter(function ($c) use ($counts, $cats) {
            return isset($counts[$c->id]) || $cats->where('parent_id', $c->id)->contains(fn ($child) => isset($counts[$child->id]));
        })->map(fn ($c) => [
            'loc' => route('products.index', ['category' => $c->slug]),
            'lastmod' => optional($counts[$c->id]->last ?? $c->updated_at, fn ($d) => \Illuminate\Support\Carbon::parse($d)->toAtomString()),
        ])->values();
    }

    public function brandUrls(): Collection
    {
        $ids = $this->products()->reorder()->whereNotNull('brand_id')->distinct()->pluck('brand_id');

        return Brand::whereIn('id', $ids)->orderBy('name')->get(['slug'])
            ->map(fn ($b) => ['loc' => route('products.index', ['brand' => $b->slug])]);
    }

    public function sellerUrls(): Collection
    {
        $ids = $this->products()->reorder()->distinct()->pluck('seller_id');

        return SellerProfile::whereIn('user_id', $ids)->whereNotNull('slug')->get(['slug', 'updated_at'])
            ->map(fn ($s) => ['loc' => route('sellers.show', $s->slug), 'lastmod' => $s->updated_at?->toAtomString()]);
    }

    /** Listings that pass the quality gate (App\Support\Seo\ListingSeo) — the rest wait until the seller completes them. */
    private function productUrls(int $page): Collection
    {
        return $this->products()->reorder()->orderBy('id')
            ->with(['media', 'category.parent'])
            ->withCount(['fitments', 'media as photos_count' => fn ($q) => $q->where('collection_name', 'images')])
            ->skip(($page - 1) * self::PER_FILE)->take(self::PER_FILE)
            ->get(['id', 'slug', 'title', 'description', 'category_id', 'universal_fit', 'updated_at', 'source_product_id'])
            ->filter(fn (Product $p) => \App\Support\Seo\ListingSeo::isReady($p))
            ->map(fn (Product $p) => [
                'loc' => route('products.show', $p->slug),
                'lastmod' => $p->updated_at?->toAtomString(),
                'images' => $p->getMedia('images')->take(5)->map(fn ($m) => $m->getUrl('webp') ?: $m->getUrl())->filter()->values()->all(),
            ]);
    }

    private function xml(string $xml)
    {
        return response($xml, 200)->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
