<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/** A homepage banner the admin manages. Several in one place play as a slider. */
class Banner extends Model
{
    /** Where on the homepage a banner can go. */
    public const PLACEMENTS = [
        'hero' => 'Top of homepage, right half (photo slider)',
        'below_categories' => 'Under "Shop by category"',
        'below_deals' => 'Under "Today\'s deals"',
        'below_listings' => 'Under "New listings"',
    ];

    public const STYLES = [
        'charcoal' => 'Charcoal',
        'red' => 'Performance Red',
        'light' => 'Light',
    ];

    protected $fillable = [
        'eyebrow', 'title', 'subtitle', 'button_label', 'button_url', 'second_label', 'second_url',
        'image_path', 'style', 'placement', 'sort_order', 'is_active', 'starts_at', 'ends_at', 'updated_by',
    ];

    protected $casts = ['is_active' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'sort_order' => 'integer'];

    /** Switched on, and inside its dates if it has any. */
    public function scopeLive(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    /** @return array<string, \Illuminate\Support\Collection<int, self>> live banners by placement, in order */
    public static function forHome(): array
    {
        return static::live()->orderBy('sort_order')->orderByDesc('id')->get()
            // While seller sign-ups are closed, a "Start selling" banner would only lead to "sign-ups are closed".
            ->reject(fn (self $b) => ! self::sellerSignupsOpen() && self::pointsToSellerSignup($b))
            // Same for a Plus banner while Plus is switched off.
            ->reject(fn (self $b) => ! \App\Services\Membership\MembershipService::enabled() && self::pointsToPlus($b))
            ->groupBy('placement')->all();
    }

    public static function sellerSignupsOpen(): bool
    {
        return (bool) config('marketplace.platform.seller_signups', true);
    }

    private static function pointsToPlus(self $b): bool
    {
        foreach ([$b->button_url, $b->second_url] as $url) {
            if ($url && preg_match('#^(https?://[^/]+)?/(plus|membership)(/|\?|$)#', (string) $url)) {
                return true;
            }
        }

        return false;
    }

    private static function pointsToSellerSignup(self $b): bool
    {
        foreach ([$b->button_url, $b->second_url] as $url) {
            if ($url && preg_match('#(^|//)sell\.[^/]+/onboarding|/seller/onboarding#', (string) $url)) {
                return true;
            }
        }

        return false;
    }

    public function imageUrl(): ?string
    {
        return $this->image_path ? Storage::disk('public')->url($this->image_path) : null;
    }

    /** off | scheduled | ended | live, for the admin list. */
    public function state(): string
    {
        return match (true) {
            ! $this->is_active => 'off',
            $this->starts_at && $this->starts_at->isFuture() => 'scheduled',
            $this->ends_at && ! $this->ends_at->isFuture() => 'ended',
            default => 'live',
        };
    }

    /** Transitions the hero photo slider can use (Admin → Content → Homepage). */
    public const HERO_EFFECTS = [
        'cut' => 'Forward cut wipe (brand angle)',
        'zoom' => 'Fade and zoom',
        'slide' => 'Slide with depth',
        'mix' => 'Mix all three',
    ];

    public function placementLabel(): string
    {
        return self::PLACEMENTS[$this->placement] ?? $this->placement;
    }
}
