<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class SellerProfile extends Model
{
    protected $fillable = [
        'user_id', 'business_name', 'slug', 'business_type', 'ein_encrypted',
        'stripe_account_id', 'stripe_onboarding_complete', 'status', 'tier', 'tier_evaluated_at',
        'kyc_status', 'commission_rate_override', 'rating', 'rating_count',
        'shipping_settings', 'bio', 'return_policy', 'vacation_mode',
        'vacation_message', 'logo_path', 'handling_fee', 'free_shipping_threshold',
        'ad_credit', 'email_brand', 'social_settings', 'bio_views', 'banner_path', 'announcement', 'announcement_until', 'featured_product_ids',
        'referral_bonus_pct', 'referral_bonus_until', 'theme', 'loyalty', 'offsite_ads_opt_out',
        'ship_from', 'return_window_days', 'return_shipping', 'vacation_until', 'vacation_pause_sales',
        'supply_enabled', 'supply_margin_pct', 'supply_auto_approve', 'supply_note', 'setup_step',
    ];

    protected $casts = [
        'ein_encrypted' => 'encrypted',
        'shipping_settings' => 'array',
        'stripe_onboarding_complete' => 'boolean',
        'supply_enabled' => 'boolean',
        'supply_auto_approve' => 'boolean',
        'supply_margin_pct' => 'decimal:2',
        'vacation_mode' => 'boolean',
        'commission_rate_override' => 'decimal:2',
        'rating' => 'decimal:2',
        'handling_fee' => 'decimal:2',
        'free_shipping_threshold' => 'decimal:2',
        'tier_evaluated_at' => 'datetime',
        'ad_credit' => 'decimal:2',
        'announcement_until' => 'datetime',
        'announcement_notified_at' => 'datetime',
        'featured_product_ids' => 'array',
        'email_brand' => 'array',
        'social_settings' => 'array',
        'referral_bonus_pct' => 'decimal:2',
        'referral_bonus_until' => 'datetime',
        'theme' => 'array',
        'loyalty' => 'array',
        'offsite_ads_opt_out' => 'boolean',
        'ship_from' => 'array',
        'return_window_days' => 'integer',
        'vacation_until' => 'datetime',
        'vacation_pause_sales' => 'boolean',
    ];

    /** A made-up payout account from the demo data (acct_demo_…): no real bank behind it. */
    public function hasDemoPayoutAccount(): bool
    {
        return str_starts_with((string) $this->stripe_account_id, 'acct_demo');
    }

    /** Store-wide handling time in business days (upper end of the chosen range). */
    public function handlingDays(): int
    {
        return match ($this->shipping_settings['processing_days'] ?? '1-2') {
            '3-5' => 5,
            '5-7' => 7,
            default => 2,
        };
    }

    /** A complete ship-from address — needed before buying carrier labels. */
    public function hasShipFrom(): bool
    {
        $a = $this->ship_from ?? [];

        return filled($a['line1'] ?? null) && filled($a['city'] ?? null) && filled($a['state'] ?? null) && filled($a['postal_code'] ?? null);
    }

    /**
     * "Usually replies within 2 hours" for buyers, from the seller's real 30-day first-response
     * average (the same number they see in their inbox). Cached — it's on every product page.
     */
    public function responseLabel(): ?string
    {
        $hours = cache()->remember("seller.{$this->user_id}.response_hours", 3600,
            fn () => app(\App\Services\MessagingService::class)->responseStats($this->user_id)['avg_first_response_hours'] ?? -1);

        return match (true) {
            $hours === null || $hours < 0 => null,
            $hours < 1 => 'Usually replies within an hour',
            $hours <= 24 => 'Usually replies within '.(int) ceil($hours).' '.\Illuminate\Support\Str::plural('hour', (int) ceil($hours)),
            default => 'Usually replies within '.(int) ceil($hours / 24).' days',
        };
    }

    /** Away and not taking new orders. */
    public function salesPaused(): bool
    {
        return $this->isOnVacation() && $this->vacation_pause_sales;
    }

    protected static function booted(): void
    {
        static::saving(function (SellerProfile $profile) {
            if (blank($profile->slug) && filled($profile->business_name)) {
                $profile->slug = static::uniqueSlug($profile->business_name, $profile->id);

                return;
            }
            // The web address follows the store name ("Hirev Sports" -> /sellers/hirev-sports).
            if ($profile->exists && $profile->isDirty('business_name') && filled($profile->business_name)
                && ! static::slugFitsName((string) $profile->slug, $profile->business_name)) {
                $profile->slug = static::uniqueSlug($profile->business_name, $profile->id);
            }
        });

        // Keep the old address so old links forward here (and no other store can take it).
        static::saved(function (SellerProfile $profile) {
            $old = $profile->getOriginal('slug');
            if ($profile->wasChanged('slug') && filled($old) && $old !== $profile->slug) {
                SellerSlugRedirect::updateOrCreate(['old_slug' => $old], ['seller_profile_id' => $profile->id]);
                // Renamed back to an earlier name: that address is live again, not a redirect.
                SellerSlugRedirect::where('old_slug', $profile->slug)->where('seller_profile_id', $profile->id)->delete();
            }
        });
    }

    /** True when the address already matches the name, allowing the "-2" a clash adds. */
    public static function slugFitsName(string $slug, string $name): bool
    {
        $base = Str::slug($name) ?: 'store';

        return $slug === $base || (bool) preg_match('/^'.preg_quote($base, '/').'-\d+$/', $slug);
    }

    /**
     * Find a store by its address; an old address forwards (301) to the current one on page
     * visits, and simply resolves for forms and the app so nothing breaks mid-action.
     */
    public function resolveRouteBinding($value, $field = null)
    {
        $field ??= $this->getRouteKeyName();
        if ($found = $this->where($field, $value)->first()) {
            return $found;
        }
        if ($field !== 'slug' || ! ($profile = static::forOldSlug((string) $value))) {
            return null;
        }

        $request = request();
        if ($request->isMethod('GET') && ! $request->expectsJson() && ! $request->is('api/*')) {
            $path = preg_replace('#(^|/)'.preg_quote((string) $value, '#').'(?=/|$)#', '$1'.$profile->slug, $request->path(), 1);
            $query = $request->getQueryString();
            throw new \Illuminate\Http\Exceptions\HttpResponseException(
                redirect()->to($request->getSchemeAndHttpHost().'/'.ltrim($path, '/').($query ? '?'.$query : ''), 301)
            );
        }

        return $profile;
    }

    public static function forOldSlug(string $slug): ?self
    {
        return SellerSlugRedirect::where('old_slug', $slug)->first()?->sellerProfile;
    }

    public static function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'store';
        $slug = $base;
        $i = 2;

        while (static::where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()
            // Another store's old address still forwards to it, so it isn't free.
            || SellerSlugRedirect::where('old_slug', $slug)->when($ignoreId, fn ($q) => $q->where('seller_profile_id', '!=', $ignoreId))->exists()) {
            $slug = "{$base}-{$i}";
            $i++;
        }

        return $slug;
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function commissionRate(): float
    {
        if ($this->commission_rate_override !== null) {
            return (float) $this->commission_rate_override;
        }

        $tierRate = config("marketplace.seller_tiers.{$this->tier}.commission_rate");
        $rate = $tierRate !== null
            ? (float) $tierRate
            : (float) config('marketplace.default_commission_rate');

        // Active seller-referral bonus stacks on top as a discount.
        if ($this->referral_bonus_pct !== null && $this->referral_bonus_until?->isFuture()) {
            $rate = max(0, $rate - (float) $this->referral_bonus_pct);
        }

        return round($rate, 2);
    }

    public function hasReferralBonus(): bool
    {
        return $this->referral_bonus_pct !== null && $this->referral_bonus_until?->isFuture();
    }

    public function tierConfig(): array
    {
        return config("marketplace.seller_tiers.{$this->tier}")
            ?? config('marketplace.seller_tiers.standard');
    }

    public function tierLabel(): string
    {
        return $this->tierConfig()['label'] ?? 'Standard';
    }

    public function hasBadge(): bool
    {
        return in_array($this->tier, ['rising', 'top_rated', 'powerseller'], true);
    }

    /** Vacation on, and (if an end date was set) not past it yet. */
    public function isOnVacation(): bool
    {
        return (bool) $this->vacation_mode && (! $this->vacation_until || $this->vacation_until->isFuture());
    }

    public function activeAnnouncement(): ?string
    {
        if (blank($this->announcement)) {
            return null;
        }

        return (! $this->announcement_until || $this->announcement_until->isFuture())
            ? $this->announcement
            : null;
    }

    public function followerCount(): int
    {
        return $this->user->storeFollowers()->count();
    }

    public function themeAccent(): string
    {
        return $this->theme['accent'] ?? '#E51B2B';
    }

    public function loyaltyEnabled(): bool
    {
        return (bool) ($this->loyalty['enabled'] ?? false);
    }

    public function pointsPerDollar(): int
    {
        return (int) ($this->loyalty['points_per_dollar'] ?? 5);
    }

    /** Public address of the store logo, or null when the seller hasn't added one. */
    public function logoUrl(): ?string
    {
        return $this->logo_path ? \Illuminate\Support\Facades\Storage::disk('public')->url($this->logo_path) : null;
    }
}
