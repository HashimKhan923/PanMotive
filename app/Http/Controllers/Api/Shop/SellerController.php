<?php

namespace App\Http\Controllers\Api\Shop;

use App\Http\Controllers\Controller;
use App\Http\Resources\Shop\ShopPresenter;
use App\Models\Product;
use App\Models\SellerProfile;
use App\Services\Search\CatalogSearch;
use App\Services\Shop\StorePage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** A seller's public store in the app: header, offers, featured parts, listings, follow. */
class SellerController extends Controller
{
    public function show(Request $request, SellerProfile $sellerProfile): JsonResponse
    {
        abort_unless($sellerProfile->status === 'approved', 404);

        return response()->json(['store' => StorePage::header($sellerProfile, $request->user())]);
    }

    public function products(Request $request, SellerProfile $sellerProfile): JsonResponse
    {
        abort_unless($sellerProfile->status === 'approved', 404);
        $request->validate(['q' => 'nullable|string|max:120', 'sort' => 'nullable|in:,newest,price_asc,price_desc,rating', 'page' => 'nullable|integer|min:1']);

        $products = Product::listed()->where('seller_id', $sellerProfile->user_id)
            ->with('seller.sellerProfile', 'media')->withCount('activeVariants')
            ->when($request->filled('q'), fn ($q) => app(CatalogSearch::class)->apply($q, (string) $request->q))
            ->when($request->sort === 'price_asc', fn ($q) => $q->orderByLivePrice('asc'))
            ->when($request->sort === 'price_desc', fn ($q) => $q->orderByLivePrice('desc'))
            ->when($request->sort === 'rating', fn ($q) => $q->orderByDesc('avg_rating'))
            ->when(! in_array($request->sort, ['price_asc', 'price_desc', 'rating'], true), fn ($q) => $q->latest())
            ->paginate(24, ['*'], 'page', (int) $request->input('page', 1));

        return response()->json([
            'products' => (new ShopPresenter)->cards($products->getCollection()),
            'meta' => ShopPresenter::page($products),
        ]);
    }

    public function follow(Request $request, SellerProfile $sellerProfile): JsonResponse
    {
        abort_unless($sellerProfile->status === 'approved', 404);
        [$following, $followers] = StorePage::toggleFollow($request->user(), $sellerProfile);

        return response()->json(['following' => $following, 'followers' => $followers]);
    }
}
