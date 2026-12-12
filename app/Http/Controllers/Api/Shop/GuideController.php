<?php

namespace App\Http\Controllers\Api\Shop;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Storefront\GuideController as WebGuides;
use App\Http\Resources\Shop\ShopPresenter;
use App\Models\Guide;
use App\Models\Product;
use App\Services\Seo\LandingPages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The app's Guides: the same published how-to articles as panmotive.com/guides, with their matching parts. */
class GuideController extends Controller
{
    private function card(Guide $g): array
    {
        return [
            'slug' => $g->slug,
            'title' => $g->title,
            'excerpt' => $g->excerpt,
            'cover' => $g->coverUrl(),
            'minutes' => $g->readingMinutes(),
            'published_at' => $g->published_at?->toDateString(),
        ];
    }

    public function index(Request $request): JsonResponse
    {
        $guides = Guide::published()->latest('published_at')->paginate(12, ['*'], 'page', (int) $request->input('page', 1));

        return response()->json([
            'guides' => $guides->getCollection()->map(fn (Guide $g) => $this->card($g))->values(),
            'meta' => ShopPresenter::page($guides),
        ]);
    }

    public function show(string $slug, LandingPages $pages): JsonResponse
    {
        $guide = Guide::published()->where('slug', $slug)->firstOrFail();
        [$body, $toc] = WebGuides::bodyWithToc((string) $guide->body);

        $parts = collect();
        $landing = $guide->parts_path ? $pages->fromPath($guide->parts_path) : null;
        if ($landing && $pages->count($landing) > 0) {
            $parts = $pages->query($landing)->with('brand', 'seller.sellerProfile', 'media')
                ->orderByDesc('products.quantity')->latest('products.id')->limit(10)->get();
            Product::primeForCards($parts);
        }

        return response()->json(['guide' => $this->card($guide) + [
            'body_html' => $body,
            'toc' => $toc,
            'url' => route('guides.show', $guide->slug),
            'parts' => (new ShopPresenter)->cards($parts),
            'related' => Guide::published()->whereKeyNot($guide->id)->latest('published_at')->limit(3)->get()->map(fn (Guide $g) => $this->card($g))->values(),
        ]]);
    }
}
