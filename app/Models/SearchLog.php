<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * One search typed into Panmotive's own search box (Admin → SEO → Keywords). Only the words, the
 * number of results and whether a result was opened are kept — never who searched.
 */
class SearchLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['query', 'results', 'clicked_product_id'];

    public static function normalise(string $q): string
    {
        return Str::limit(trim(preg_replace('/\s+/u', ' ', mb_strtolower(strip_tags($q)))), 120, '');
    }

    /**
     * Record a search. While someone types in the shop's live search box ("hea", "headl",
     * "headlights") the growing words update one row instead of adding a row per keystroke, and
     * paging or filtering the same search adds nothing.
     */
    public static function record(string $q, int $results): void
    {
        $q = self::normalise($q);
        $agent = strtolower((string) request()->userAgent());
        if (mb_strlen($q) < 2 || $agent === '' || preg_match('/bot|crawl|spider|slurp|preview|monitor|curl|wget|python|headless/', $agent)) {
            return;
        }

        $key = 'search-log:'.sha1((string) session()->getId());
        $last = Cache::get($key);
        $typing = $last && now()->timestamp - $last['at'] < 90;

        if ($typing && $last['q'] === $q) {
            return;
        }
        if ($typing && (str_starts_with($q, $last['q']) || str_starts_with($last['q'], $q))) {
            self::whereKey($last['id'])->whereNull('clicked_product_id')->update(['query' => $q, 'results' => $results]);
            $id = $last['id'];
        } else {
            $id = self::create(['query' => $q, 'results' => $results])->id;
        }
        Cache::put($key, ['id' => $id, 'q' => $q, 'at' => now()->timestamp], now()->addMinutes(30));
    }

    /** The shopper opened a product soon after searching: that search found something useful. */
    public static function recordClick(int $productId): void
    {
        if (! session()->isStarted()) {
            return;
        }
        $last = Cache::get('search-log:'.sha1((string) session()->getId()));
        if ($last && now()->timestamp - $last['at'] < 1800) {
            self::whereKey($last['id'])->whereNull('clicked_product_id')->update(['clicked_product_id' => $productId]);
        }
    }
}
