<?php

namespace App\Services\Shop;

use App\Http\Resources\Shop\ShopPresenter;
use App\Models\AffiliateProgram;
use App\Models\Coupon;
use App\Models\Product;
use App\Models\SellerProfile;
use App\Models\StoreLoyaltyAccount;
use App\Models\User;

/**
 * A seller's public store as the app shows it (header, offers, featured parts, follow). Shared by the
 * app API (/api/shop/v1/stores/{slug}) and the website's phone store page, so both always match.
 */
class StorePage
{
    /** @return array<string, mixed> */
    public static function header(SellerProfile $sellerProfile, ?User $user): array
    {
        $sellerId = $sellerProfile->user_id;
        $present = new ShopPresenter;

        $featured = collect($sellerProfile->featured_product_ids ?? [])->isNotEmpty()
            ? Product::listed()->whereIn('id', $sellerProfile->featured_product_ids)->where('seller_id', $sellerId)
                ->with('seller.sellerProfile', 'media')->withCount('activeVariants')->get()
                ->sortBy(fn ($p) => array_search($p->id, array_map('intval', $sellerProfile->featured_product_ids)))->values()
            : collect();

        $offers = Coupon::where('seller_id', $sellerId)->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->whereNull('user_id') // never one-person codes
            ->whereRaw('code NOT LIKE ?', ['OFFER-%'])
            ->where(fn ($q) => $q->whereNull('usage_limit')->orWhereColumn('times_used', '<', 'usage_limit'))
            ->latest()->take(3)->get();

        $loyalty = $sellerProfile->loyaltyEnabled() ? ($sellerProfile->loyalty ?? []) : null;
        $account = $loyalty && $user
            ? StoreLoyaltyAccount::where('user_id', $user->id)->where('seller_id', $sellerId)->first()
            : null;
        $affiliate = AffiliateProgram::where('seller_id', $sellerId)->where('is_active', true)->first();

        return $present->seller($sellerProfile, full: true) + [
            'id' => $sellerId,
            'listings' => Product::listed()->where('seller_id', $sellerId)->count(),
            'followers' => self::followers($sellerProfile),
            'following' => $user ? $user->followedSellers()->where('seller_id', $sellerId)->exists() : false,
            'offers' => $offers->map(fn ($c) => [
                'code' => $c->code, 'type' => $c->type, 'value' => (float) $c->value,
                'min_order' => $c->min_order_total ? (float) $c->min_order_total : null,
                'expires_at' => $c->expires_at?->toIso8601String(),
            ])->values(),
            'featured' => $present->cards($featured),
            'loyalty' => $loyalty ? [
                'points_per_dollar' => $sellerProfile->pointsPerDollar(),
                'redeem_cents_per_point' => (int) ($loyalty['redeem_cents_per_point'] ?? 1),
                'min_redeem' => (int) ($loyalty['min_redeem'] ?? 0),
                'points' => $account ? (int) $account->points : null,
            ] : null,
            'affiliate' => $affiliate ? ['commission_pct' => (float) $affiliate->commission_pct, 'cookie_days' => (int) $affiliate->cookie_days] : null,
            'share_url' => route('sellers.show', $sellerProfile),
        ];
    }

    /** Follow or unfollow. Returns [following, followers]. */
    public static function toggleFollow(User $user, SellerProfile $sellerProfile): array
    {
        abort_if($user->id === $sellerProfile->user_id, 422, 'You can\'t follow your own store.');

        $following = $user->followedSellers()->where('seller_id', $sellerProfile->user_id)->exists();
        $following
            ? $user->followedSellers()->detach($sellerProfile->user_id)
            : $user->followedSellers()->syncWithoutDetaching([$sellerProfile->user_id]);

        return [! $following, self::followers($sellerProfile)];
    }

    private static function followers(SellerProfile $sellerProfile): int
    {
        return User::whereHas('followedSellers', fn ($q) => $q->where('seller_id', $sellerProfile->user_id))->count();
    }
}
