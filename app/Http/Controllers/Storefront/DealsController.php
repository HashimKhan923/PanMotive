<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Product;

class DealsController extends Controller
{
    public function index()
    {
        $deals = Product::onDeal()->listed()->original()
            ->with('brand', 'seller.sellerProfile')
            ->orderByRaw('CASE WHEN deal_ends_at IS NULL THEN 1 ELSE 0 END, deal_ends_at ASC')
            ->orderByRaw('(price - sale_price) / price DESC')
            ->paginate(24);

        $dealOfDay = Product::onDeal()->listed()->original()
            ->orderByRaw('(price - sale_price) / price DESC')->first();

        Product::primeForCards($deals);

        // Phones get the app's Deals screen, built from the same card data as the app's API.
        $deals->loadMissing('media')->loadCount('activeVariants');
        $present = new \App\Http\Resources\Shop\ShopPresenter;
        $cards = $present->cards($deals->getCollection());
        $dotdCard = $dealOfDay ? $present->prime([$dealOfDay])->card($dealOfDay) : null;

        return view('storefront.deals.index', compact('deals', 'dealOfDay', 'cards', 'dotdCard'));
    }
}
