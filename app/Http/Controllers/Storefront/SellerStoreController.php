<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Resources\Shop\ShopPresenter;
use App\Models\Product;
use App\Models\SellerProfile;
use App\Services\Search\CatalogSearch;
use App\Services\Shop\StorePage;
use Illuminate\Http\Request;

class SellerStoreController extends Controller
{
    public function show(Request $request, SellerProfile $sellerProfile)
    {
        abort_unless($sellerProfile->status === 'approved', 404);

        $sellerId = $sellerProfile->user_id;

        // Own listings and Supply Network resold ones, while they're buyable.
        $products = Product::listed()->where('seller_id', $sellerId)
            ->with('brand', 'source')
            ->when($request->filled('q'), fn ($q) => app(CatalogSearch::class)->apply($q, (string) $request->q))
            ->when($request->sort === 'price_asc', fn ($q) => $q->orderByLivePrice('asc'))
            ->when($request->sort === 'price_desc', fn ($q) => $q->orderByLivePrice('desc'))
            ->when($request->sort === 'rating', fn ($q) => $q->orderByDesc('avg_rating'))
            ->when(! $request->filled('sort'), fn ($q) => $q->latest())
            ->paginate(24)
            ->withQueryString();

        $stats = [
            'listings' => Product::listed()->where('seller_id', $sellerId)->count(),
            'since' => $sellerProfile->created_at,
        ];

        $featured = collect($sellerProfile->featured_product_ids ?? [])->isNotEmpty()
            ? Product::listed()->whereIn('id', $sellerProfile->featured_product_ids)->where('seller_id', $sellerId)
                ->with('brand')->get()
                ->sortBy(fn ($p) => array_search($p->id, array_map('intval', $sellerProfile->featured_product_ids)))->values()
            : collect();

        $offers = \App\Models\Coupon::where('seller_id', $sellerId)
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            // Never advertise one-person codes (accepted offers, customer thank-yous) or used-up ones.
            ->whereNull('user_id')
            ->whereRaw('code NOT LIKE ?', ['OFFER-%'])
            ->where(fn ($q) => $q->whereNull('usage_limit')->orWhereColumn('times_used', '<', 'usage_limit'))
            ->latest()->take(3)->get();

        $affiliateProgram = \App\Models\AffiliateProgram::where('seller_id', $sellerId)
            ->where('is_active', true)
            ->first();

        $loyaltyAccount = auth()->check() && $sellerProfile->loyaltyEnabled()
            ? \App\Models\StoreLoyaltyAccount::where('user_id', auth()->id())->where('seller_id', $sellerId)->first()
            : null;

        Product::primeForCards(collect($products->items())->merge($featured));

        // Phones: the app's store screen from the same data the app gets.
        $products->getCollection()->loadMissing('seller.sellerProfile', 'media')->loadCount('activeVariants');
        $phone = StorePage::header($sellerProfile, $request->user());
        $phoneCards = (new ShopPresenter)->cards($products->getCollection());

        return view('storefront.seller-store', compact(
            'sellerProfile', 'products', 'stats', 'featured', 'offers', 'affiliateProgram', 'loyaltyAccount', 'phone', 'phoneCards'
        ));
    }

    /** Phone store page: follow / unfollow without a page load. */
    public function follow(Request $request, SellerProfile $sellerProfile)
    {
        abort_unless($sellerProfile->status === 'approved', 404);
        [$following, $followers] = StorePage::toggleFollow($request->user(), $sellerProfile);

        return response()->json(['following' => $following, 'followers' => $followers]);
    }
}
