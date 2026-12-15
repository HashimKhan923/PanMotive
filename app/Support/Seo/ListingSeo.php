<?php

namespace App\Support\Seo;

use App\Models\Product;
use Illuminate\Support\Str;

/**
 * Listing SEO on a marketplace: sellers give facts, Panmotive writes what Google sees.
 *
 *  - title() / description(): built the same way for every seller from the listing's facts
 *    (cleaned title, vehicles it fits, brand, part number, condition, price, shipping).
 *  - issues(): the quality gate. A listing with any issue still sells on Panmotive but is kept out
 *    of Google (noindex + left out of the sitemap) until the seller fixes it, so Google only ever
 *    sees strong pages — which raises its trust in the whole site.
 *  - warnings(): things worth improving that don't block.
 */
class ListingSeo
{
    public const MIN_DESCRIPTION = 120;

    /** Shouting and sales words that add nothing for a search engine. Whole words/phrases only. */
    private const PROMO = [
        'free shipping', 'fast shipping', 'fast ship', 'ships fast', 'hot sale', 'big sale', 'on sale', 'clearance',
        'best seller', 'best price', 'lowest price', 'cheapest', 'cheap', 'new arrival', 'brand new!', 'top quality',
        'high quality', 'best quality', '100% brand new', '100% new', 'wow', 'l@@k', 'look!!', 'must have', 'limited stock',
    ];

    /** Short words kept in capitals when a shouted title is calmed down. */
    private const KEEP_UPPER = ['LED', 'HID', 'DRL', 'OEM', 'ABS', 'AC', 'A/C', 'BMW', 'GMC', 'USA', 'US', 'EV', 'SUV', 'RV', 'ATV', 'UTV', 'OBD', 'OBD2', 'ECU', 'TPMS', 'CV', 'TRD', 'JDM', 'RGB', 'USB', 'GPS', 'VW', 'II', 'III', 'IV', 'V6', 'V8', 'GT', 'SI', 'RS', 'SS', 'LS', 'SE', 'SR', 'XLE', 'TRX', 'AMG', 'HRS'];

    // ---------------------------------------------------------------- what Google sees

    public static function title(Product $p): string
    {
        if (filled($p->meta_title)) {
            return Str::limit(self::cleanTitle($p->meta_title), 70, '');
        }

        $core = self::cleanTitle((string) $p->title);
        $fits = self::fitsLabel($p);

        // A title that never names the vehicle misses "2018 civic headlights" searches.
        if ($fits && ! self::mentionsMake($core, $p) && mb_strlen($fits.' '.$core) <= 70) {
            $core = $fits.' '.$core;
        }
        $brand = self::publicBrand($p);
        if ($brand && stripos($core, $brand) === false && mb_strlen($core.' – '.$brand) <= 65) {
            $core .= ' – '.$brand;
        }
        if (filled($p->part_number) && stripos(self::bare($core), self::bare($p->part_number)) === false && mb_strlen($core.' '.$p->part_number) <= 62) {
            $core .= ' '.$p->part_number;
        }

        return $core;
    }

    public static function description(Product $p): string
    {
        if (filled($p->meta_description)) {
            return Str::limit(trim(strip_tags($p->meta_description)), 160, '…');
        }

        $parts = [];
        if ($fits = self::fitsLabel($p, 3)) {
            $parts[] = 'Fits '.$fits.'.';
        }
        if ($sentence = self::bestSentence($p)) {
            $parts[] = $sentence;
        }

        $facts = [$p->conditionLabel(), '$'.number_format($p->effectivePrice(), 2)];
        $policy = app(\App\Services\Shipping\ShippingEstimateService::class)->policyForProduct($p->shippedProduct());
        if ($policy?->method() === 'free') {
            $facts[] = 'Free shipping';
        }
        $facts[] = 'Fit Guarantee';

        $desc = trim(preg_replace('/\.\.+/', '.', implode(' ', $parts).' '.implode(' · ', $facts)));

        return Str::limit($desc, 160, '…');
    }

    /** Alt text for listing photos: what it is and what it fits (helps Google Images). */
    public static function imageAlt(Product $p, int $n = 1): string
    {
        $alt = self::cleanTitle((string) $p->title);
        if (($fits = self::fitsLabel($p)) && ! self::mentionsMake($alt, $p)) {
            $alt .= ' for '.$fits;
        }

        return $n > 1 ? $alt.' – photo '.$n : $alt;
    }

    // ---------------------------------------------------------------- the quality gate

    /** @return array<string, string> blocking problems (key => what to fix, in the seller's words) */
    public static function issues(Product $p): array
    {
        $issues = [];
        if (self::photoCount($p) < 1) {
            $issues['photo'] = 'Add at least one photo.';
        }
        if (mb_strlen(self::plainText($p->description)) < self::MIN_DESCRIPTION) {
            $issues['description'] = 'Write a description of at least '.self::MIN_DESCRIPTION.' characters (what it is, what\'s in the box, how it fits).';
        }
        if (! $p->category_id) {
            $issues['category'] = 'Choose a category.';
        }
        if (! self::hasFitmentOrUniversal($p)) {
            $issues['fitment'] = 'Add the vehicles it fits, or tick "Fits all vehicles (universal)".';
        }

        return $issues;
    }

    public static function isReady(Product $p): bool
    {
        return self::issues($p) === [];
    }

    /** @return array<string, string> worth improving, not blocking */
    public static function warnings(Product $p): array
    {
        $w = [];
        $title = (string) $p->title;
        if (self::isShouting($title)) {
            $w['caps'] = 'Title is in CAPITALS — write it normally (we calm it down for Google, but shoppers see it).';
        }
        if (self::hasPromo($title)) {
            $w['promo'] = 'Title has sales words (like "free shipping" or "best price"). Use the part\'s name, fitment and brand instead.';
        }
        if (mb_strlen($title) < 25) {
            $w['short'] = 'Title is very short. Include the part, the vehicles it fits and the brand.';
        }
        if (mb_strlen($title) > 150) {
            $w['long'] = 'Title is very long. Keep it under 150 characters.';
        }
        if (! $p->brand_id) {
            $w['brand'] = 'Choose a brand.';
        }
        if (blank($p->part_number) && blank($p->oem_number)) {
            $w['part_number'] = 'Add a part number or OEM number — many shoppers search by number.';
        }
        if (self::photoCount($p) > 0 && self::photoCount($p) < 3) {
            $w['photos'] = 'Add more photos (3 or more do best).';
        }

        return $w;
    }

    public static function isUniversal(Product $p): bool
    {
        if ($p->universal_fit || preg_match('/\buniversal\b/i', (string) $p->title)) {
            return true;
        }
        $root = $p->category?->parent?->slug ?? $p->category?->slug;

        return in_array($root, (array) config('seo.fitment_optional_roots', []), true);
    }

    public static function hasFitmentOrUniversal(Product $p): bool
    {
        $fits = $p->relationLoaded('fitments') ? $p->fitments->count() : (int) ($p->fitments_count ?? $p->fitments()->count());

        return $fits > 0 || self::isUniversal($p);
    }

    /**
     * Live listings that fail the gate, with why: [product_id => ['seller_id' => …, 'issues' => [key, …]]].
     * Kept for a few minutes per catalogue version (any listing change refreshes it).
     *
     * @return array<int, array{seller_id: int, issues: list<string>}>
     */
    public static function hidden(?int $sellerId = null): array
    {
        $key = 'seo.hidden.'.($sellerId ?? 'all').'.v'.Product::catalogVersion();

        return \Illuminate\Support\Facades\Cache::remember($key, 600, function () use ($sellerId) {
            $out = [];
            Product::listed()->original()->reorder()
                ->when($sellerId, fn ($q) => $q->where('products.seller_id', $sellerId))
                ->with('category.parent')
                // select() first: called after withCount() it would drop the counts (then every listing's photos load one by one).
                ->select(['products.id', 'products.seller_id', 'products.title', 'products.description', 'products.category_id', 'products.universal_fit', 'products.source_product_id'])
                ->withCount(['fitments', 'media as photos_count' => fn ($q) => $q->where('collection_name', 'images')])
                ->chunkById(1000, function ($rows) use (&$out) {
                    foreach ($rows as $p) {
                        if ($issues = self::issues($p)) {
                            $out[$p->id] = ['seller_id' => (int) $p->seller_id, 'issues' => array_keys($issues)];
                        }
                    }
                }, 'products.id', 'id');

            return $out;
        });
    }

    /** Plain names for issue keys (admin report). */
    public const ISSUE_LABELS = [
        'photo' => 'No photo',
        'description' => 'Description too short',
        'category' => 'No category',
        'fitment' => 'No fitment (and not universal)',
    ];

    // ---------------------------------------------------------------- helpers

    /**
     * The brand Google may see. Imported listings often carry a supplier's or contact's name in the
     * brand field ("JEFF", "LISA"); showing that as the brand would hurt. So the brand only counts
     * when the listing itself backs it up — it appears in the title or the description — or when it is
     * the seller's own store name (a house brand).
     */
    public static function publicBrand(Product $p): ?string
    {
        $name = trim((string) $p->brand?->name);
        if (mb_strlen($name) < 2) {
            return null;
        }
        $haystack = $p->title.' '.self::plainText($p->description);
        $squash = fn (?string $s) => preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower((string) $s));
        // The seller's own store name is their house brand ("HiRev Sports" sold by Hirev Sports).
        $houseBrand = $squash($name) === $squash($p->seller?->sellerProfile?->business_name);

        return $houseBrand || preg_match('/(?<![\p{L}\p{N}])'.preg_quote($name, '/').'(?![\p{L}\p{N}])/iu', $haystack)
            ? (mb_strlen($name) > 4 && $name === mb_strtoupper($name) ? Str::title(mb_strtolower($name)) : $name)
            : null;
    }

    /**
     * One useful sentence from the description for Google's snippet: skips shouting, legal small print
     * ("as-is", "no returns") and a sentence that just repeats the title; cut on a word, not mid-word.
     */
    private static function bestSentence(Product $p): ?string
    {
        $text = self::plainText($p->description);
        if ($text === '') {
            return null;
        }
        $title = mb_strtolower(self::cleanTitle((string) $p->title));
        $sentences = preg_split('/(?<=[.!?])\s+/u', $text) ?: [$text];

        foreach ($sentences as $s) {
            $s = trim($s);
            $lower = mb_strtolower($s);
            if (mb_strlen($s) < 30 || self::isShouting($s) || preg_match('/\b(as[- ]is|no returns?|no warranty|all sales (are )?final)\b/i', $s)
                || str_starts_with($lower, mb_substr($title, 0, 25))) {
                continue;
            }

            return self::cutOnWord($s, 100);
        }

        return null;
    }

    private static function cutOnWord(string $s, int $max): string
    {
        $s = rtrim($s);
        if (mb_strlen($s) <= $max) {
            return preg_match('/[.!?]$/u', $s) ? $s : $s.'.';
        }
        $cut = mb_substr($s, 0, $max);
        $cut = preg_replace('/\s+\S*$/u', '', $cut) ?: $cut;

        return rtrim($cut, " ,;:-–—").'…';
    }

    /** "2016–2018 Honda Civic", "Honda Civic & Accord", "Honda, Toyota +2 more" — or null. */
    public static function fitsLabel(Product $p, int $maxModels = 2): ?string
    {
        $vehicles = $p->relationLoaded('fitments') ? $p->fitments : $p->fitments()->with('make', 'model')->get();
        if ($vehicles->isEmpty()) {
            return null;
        }
        $vehicles->loadMissing('make', 'model');

        $byMake = $vehicles->groupBy(fn ($v) => $v->make?->name)->filter(fn ($g, $make) => $make !== '');
        if ($byMake->count() === 1) {
            $make = $byMake->keys()->first();
            $models = $byMake->first()->pluck('model.name')->filter()->unique()->values();
            $years = $byMake->first()->pluck('year')->filter()->unique()->sort()->values();
            $span = $years->isEmpty() ? '' : ($years->first() === $years->last() ? $years->first() : $years->first().'–'.$years->last()).' ';

            if ($models->count() === 1) {
                return trim($span.$make.' '.$models->first());
            }
            if ($models->count() <= $maxModels) {
                return $make.' '.$models->implode(' & ');
            }

            return $make.' '.$models->take($maxModels)->implode(', ').' +'.($models->count() - $maxModels).' more';
        }

        $makes = $byMake->keys();

        return $makes->take(2)->implode(', ').($makes->count() > 2 ? ' +'.($makes->count() - 2).' more' : '');
    }

    public static function cleanTitle(string $title): string
    {
        $t = html_entity_decode(strip_tags($title), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $t = preg_replace('/[^\p{L}\p{N}\s\-–—\/&\'".,+#()°:x×]/u', ' ', $t) ?? $t;   // emoji, stars, arrows…
        foreach (self::PROMO as $phrase) {
            $t = preg_replace('/(?<![\p{L}\p{N}])'.preg_quote($phrase, '/').'(?![\p{L}\p{N}])/iu', ' ', $t) ?? $t;
        }
        $t = preg_replace('/([!?.,])\1+/', '$1', $t) ?? $t;
        $t = preg_replace('/\b(\w+)(\s+\1\b)+/iu', '$1', $t) ?? $t;                // "LED LED LED" → "LED"
        if (self::isShouting($t)) {
            $t = collect(preg_split('/(\s+)/u', mb_strtolower($t), -1, PREG_SPLIT_DELIM_CAPTURE))
                ->map(function ($w) {
                    $up = mb_strtoupper($w);

                    return in_array($up, self::KEEP_UPPER, true) || preg_match('/\d/', $w) ? $up : Str::ucfirst($w);
                })->implode('');
        }
        $t = trim(preg_replace('/\s+/u', ' ', $t) ?? $t, " -–—|,.:");

        return $t !== '' ? $t : trim(strip_tags($title));
    }

    public static function isShouting(string $t): bool
    {
        $letters = preg_match_all('/\p{L}/u', $t);
        $upper = preg_match_all('/\p{Lu}/u', $t);

        return $letters >= 12 && $upper / max(1, $letters) > 0.7;
    }

    public static function hasPromo(string $t): bool
    {
        foreach (self::PROMO as $phrase) {
            if (preg_match('/(?<![\p{L}\p{N}])'.preg_quote($phrase, '/').'(?![\p{L}\p{N}])/iu', $t)) {
                return true;
            }
        }

        return (bool) preg_match('/!!|\?\?/', $t);
    }

    public static function plainText(?string $html): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
    }

    private static function photoCount(Product $p): int
    {
        if (isset($p->photos_count)) {
            return (int) $p->photos_count;
        }

        return $p->shippedProduct()->getMedia('images')->count();
    }

    private static function mentionsMake(string $text, Product $p): bool
    {
        $vehicles = $p->relationLoaded('fitments') ? $p->fitments : $p->fitments()->with('make')->get();

        return $vehicles->pluck('make.name')->filter()->unique()->contains(fn ($m) => stripos($text, $m) !== false);
    }

    private static function bare(string $s): string
    {
        return strtolower(preg_replace('/[^a-z0-9]/i', '', $s) ?? $s);
    }
}
