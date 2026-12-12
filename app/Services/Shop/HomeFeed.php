<?php

namespace App\Services\Shop;

use App\Http\Resources\Shop\ShopPresenter;
use App\Models\Banner;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\GarageService;

/**
 * The home page's product sections, shared by the app (/api/shop/v1/home) and the website's phone
 * layout, so a phone shows exactly the same parts in the same order in both places.
 */
class HomeFeed
{
    public const PER_SECTION = 10;

    public function __construct(private GarageService $garage) {}

    /**
     * @return array{vehicle: ?array, categories: \Illuminate\Support\Collection, banners: array,
     *               deals: array, for_vehicle: array, from_followed: array, new: array}
     */
    public function build(?User $user): array
    {
        $vehicle = $this->garage->current();
        $present = new ShopPresenter;

        $base = fn () => Product::listed()->with('seller.sellerProfile', 'media')->withCount('activeVariants');
        $new = $base()->original()->latest()->take(self::PER_SECTION)->get();
        $deals = $base()->onDeal()->original()->orderByRaw('(price - sale_price) / price DESC')->take(self::PER_SECTION)->get();
        $forVehicle = $vehicle
            ? $base()->original()->whereHas('fitments', fn ($q) => $q->where('vehicles.id', $vehicle['id']))->latest()->take(self::PER_SECTION)->get()
            : collect();
        $fromFollowed = $user
            ? $base()->whereIn('seller_id', $user->followedSellers()->pluck('users.id'))->latest()->take(self::PER_SECTION)->get()
            : collect();

        $present->prime($new->concat($deals)->concat($forVehicle)->concat($fromFollowed));
        $cards = fn ($list) => $list->map(fn ($p) => $present->card($p))->values()->all();

        return [
            'vehicle' => $vehicle,
            'categories' => Category::shopRoots()->take(12),
            'banners' => Banner::forHome(),
            'deals' => $cards($deals),
            'for_vehicle' => $cards($forVehicle),
            'from_followed' => $cards($fromFollowed),
            'new' => $cards($new),
        ];
    }

    /** The admin's announcement, if one is running: ends at the exact time the admin set, like the website's bar. */
    public static function announcement(): ?array
    {
        $text = trim((string) config('marketplace.platform.announcement'));
        $until = config('marketplace.platform.announcement_until');
        if ($text === '' || ($until && ! now()->lt(\Illuminate\Support\Carbon::parse($until)))) {
            return null;
        }

        return ['text' => $text, 'tone' => config('marketplace.platform.announcement_tone', 'accent'), 'link' => config('marketplace.platform.announcement_link') ?: null];
    }
}
