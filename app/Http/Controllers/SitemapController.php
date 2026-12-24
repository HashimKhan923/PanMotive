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
            $vehiclePages = max(1, (int) ceil($this->vehicleLandings()->count() / self::PER_FILE));
            foreach (range(1, $vehiclePages) as $n) {
                $parts->push(route('sitemap.part', ['vehicles', $n]));
            }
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
        abort_if($page < 1 || (! in_array($type, ['products', 'vehicles'], true) && $page !== 1), 404);

        $xml = Cache::remember("sitemap.{$type}.{$page}.v".Product::catalogVersion(), now()->addHours(6), function () use ($type, $page) {
            $urls = match ($type) {
                'pages' => $this->pageUrls(),
                'categories' => $this->categoryUrls(),
                'brands' => $this->brandUrls(),
                'sellers' => $this->sellerUrls(),
                'vehicles' => $this->vehicleLandings()->forPage($page, self::PER_FILE)->values(),
                'products' => $this->productUrls($page),
            };

            return view('seo.sitemap-urls', ['urls' => $urls])->render();
        });

        abort_if(in_array($type, ['products', 'vehicles'], true) && $page > 1 && ! str_contains($xml, '<loc>'), 404);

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
        $fixed = collect(['home', 'products.index', 'deals.index', 'find-parts', ...(\App\Services\Membership\MembershipService::enabled() ? ['plus.show'] : []), 'fit-guarantee', 'returns-shipping', 'about', 'contact', 'privacy', 'terms'])
            ->map(fn ($r) => ['loc' => route($r)]);

        $guides = \App\Models\Guide::published()->latest('published_at')->get(['slug', 'updated_at']);
        if ($guides->isNotEmpty()) {
            $fixed->push(['loc' => route('guides.index'), 'lastmod' => $guides->max('updated_at')?->toAtomString()]);
        }

        return $fixed->merge(Page::where('is_published', true)->get(['slug', 'updated_at'])
            ->map(fn ($p) => ['loc' => route('pages.show', $p->slug), 'lastmod' => $p->updated_at?->toAtomString()]))
            ->merge($guides->map(fn ($g) => ['loc' => route('guides.show', $g->slug), 'lastmod' => $g->updated_at?->toAtomString()]));
    }

    /** Category pages (/parts/headlights) with enough live listings for Google. */
    public function categoryUrls(): Collection
    {
        return $this->landings()->where('type', 'category')->values();
    }

    /** Brand pages (/brands/yofer) with enough live listings for Google. */
    public function brandUrls(): Collection
    {
        return $this->landings()->where('type', 'brand')->values();
    }

    /** Make, model, year and "part for a vehicle" pages (/parts/honda/civic/2018/headlights). */
    public function vehicleLandings(): Collection
    {
        return $this->landings()->whereNotIn('type', ['category', 'brand'])->values();
    }

    private function landings(): Collection
    {
        $site = \App\Support\Seo\Seo::siteUrl();

        return app(\App\Services\Seo\LandingPages::class)->indexable()
            ->map(fn ($p) => ['loc' => $site.$p['path'], 'type' => $p['type']]);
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
        $copies = app(\App\Services\Seo\DuplicateGroups::class)->copies();   // same part from another seller → only the main listing

        return $this->products()->reorder()->orderBy('id')
            ->with(['media', 'category.parent'])
            ->withCount(['fitments', 'media as photos_count' => fn ($q) => $q->where('collection_name', 'images')])
            ->skip(($page - 1) * self::PER_FILE)->take(self::PER_FILE)
            ->get(['id', 'slug', 'title', 'description', 'category_id', 'universal_fit', 'updated_at', 'source_product_id'])
            ->filter(fn (Product $p) => ! isset($copies[$p->id]) && \App\Support\Seo\ListingSeo::isReady($p))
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
