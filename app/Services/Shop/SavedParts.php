<?php

namespace App\Services\Shop;

use App\Http\Resources\Shop\ShopPresenter;
use App\Models\Product;
use App\Services\Cart\WishlistService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Saved parts with "dropped since you saved it". Shared by the app API and the website's phone page. */
class SavedParts
{
    public static function cards(WishlistService $wishlist): Collection
    {
        $list = $wishlist->current();
        $products = $list->products()->listed()->with('seller.sellerProfile', 'media')->withCount('activeVariants')
            ->orderByPivot('created_at', 'desc')->get();
        $addedAt = DB::table('wishlist_items')->where('wishlist_id', $list->id)->pluck('price_at_add', 'product_id');

        $present = new ShopPresenter;
        $present->prime($products);

        return $products->map(function (Product $p) use ($present, $addedAt) {
            $card = $present->card($p);
            $then = isset($addedAt[$p->id]) ? (float) $addedAt[$p->id] : null;
            $card['saved'] = true;
            $card['price_when_saved'] = $then;
            $card['dropped_by'] = $then && $card['effective_price'] < $then ? round($then - $card['effective_price'], 2) : null;

            return $card;
        })->values();
    }
}
