<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\Seo\LandingPages;
use App\Support\Seo\Landing;
use App\Support\Seo\Seo;
use Illuminate\Http\Request;

/**
 * Vehicle, category and brand pages: /parts/honda, /parts/honda/civic/2018/headlights,
 * /parts/headlights, /brands/yofer. Built from live listings; a page that runs out of listings
 * forwards visitors to the next page up instead of showing an empty page.
 */
class LandingController extends Controller
{
    public function parts(Request $request, LandingPages $pages, string $a, ?string $b = null, ?string $c = null, ?string $d = null)
    {
        return $this->show($request, $pages, $pages->resolve([$a, $b, $c, $d]));
    }

    public function brand(Request $request, LandingPages $pages, string $brand)
    {
        return $this->show($request, $pages, $pages->resolveBrand($brand));
    }

    private function show(Request $request, LandingPages $pages, ?Landing $landing)
    {
        abort_if(! $landing, 404);

        // Empty page → the nearest page up that still has listings (temporary: stock comes back).
        if ($pages->count($landing) === 0) {
            $up = $landing->parent();
            while ($up && $pages->count($up) === 0) {
                $up = $up->parent();
            }

            return redirect()->to($up ? $up->url() : route('products.index'), 302);
        }

        $products = $pages->query($landing)->with('brand', 'seller.sellerProfile')
            ->orderByDesc('products.quantity')->latest('products.id')
            ->paginate(24)->withPath($landing->url());
        abort_if($products->isEmpty() && $products->currentPage() > 1, 404);
        Product::primeForCards($products);

        $stats = $pages->stats($landing);
        $content = $pages->content($landing, $stats);

        $page = $products->currentPage();
        $seo = Seo::page()->canonical($landing->url().($page > 1 ? '?page='.$page : ''))
            ->breadcrumbs($this->crumbs($landing))
            ->image($products->first()?->getFirstMediaUrl('images', 'webp') ?: null)
            ->schema([
                '@type' => 'CollectionPage',
                'name' => $content['heading'],
                'url' => $landing->url(),
                'mainEntity' => [
                    '@type' => 'ItemList',
                    'numberOfItems' => $stats['count'],
                    'itemListElement' => $products->take(10)->values()->map(fn ($p, $i) => [
                        '@type' => 'ListItem', 'position' => $i + 1, 'url' => route('products.show', $p->slug),
                    ])->all(),
                ],
            ]);
        $pages->isIndexable($landing) && ! $request->hasAny(['sort', 'q']) ? $seo->index() : $seo->noindex();

        return view('storefront.landing', [
            'landing' => $landing,
            'products' => $products,
            'content' => $content,
            'stats' => $stats,
            'groups' => $pages->links($landing),
            'crumbs' => $this->crumbs($landing),
            'filterUrl' => route('products.index', array_filter([
                'make' => $landing->make?->slug, 'model' => $landing->model?->slug,
                'category' => $landing->category?->slug, 'brand' => $landing->brand?->slug,
            ])),
        ]);
    }

    /** Home › Parts › Honda › Civic › 2018 › Headlights */
    private function crumbs(Landing $l): array
    {
        $chain = [];
        for ($x = $l; $x; $x = $x->parent()) {
            array_unshift($chain, $x);
        }
        $crumbs = [['Home', route('home')], ['Shop', route('products.index')]];
        foreach ($chain as $x) {
            $crumbs[] = [match ($x->type) {
                'make' => $x->make->name,
                'model' => $x->model->name,
                'year' => (string) $x->year,
                'model_category', 'year_category', 'category' => $x->category->name,
                'brand' => $x->brand->name,
            }, $x->url()];
        }

        return $crumbs;
    }
}
