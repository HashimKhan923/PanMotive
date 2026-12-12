<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Services\GarageService;
use App\Support\Seo\Seo;

/**
 * The phone layout's Search and Account tabs: the same screens as the app's (mobile/src/app/(tabs)).
 * Larger screens already have these in the header, so there they go to the usual pages.
 */
class PhoneController extends Controller
{
    public function search(GarageService $garage)
    {
        if (request()->filled('q')) {
            return redirect()->route('products.index', ['q' => request('q')]);
        }
        Seo::page()->noindex();

        return view('storefront.phone.search', [
            'categories' => Category::shopRoots(),
            'vehicle' => $garage->current(),
        ]);
    }

    public function account(GarageService $garage)
    {
        Seo::page()->noindex();
        $user = auth()->user();

        return view('storefront.phone.account', [
            'user' => $user,
            'unread' => $user?->unreadBuyerMessageCount() ?? 0,
            'vehicle' => $garage->current(),
            'compare' => app(\App\Support\Compare::class)->count(),
        ]);
    }
}
