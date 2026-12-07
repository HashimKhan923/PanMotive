<?php

namespace App\Services\Seo;

use App\Models\Product;
use App\Support\PlatformSettings;
use App\Support\Seo\Seo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * IndexNow: tells Bing (and through it ChatGPT search and Copilot), Yandex, Seznam and Naver the
 * moment a shop page appears, changes or disappears, instead of waiting for their robots to notice.
 *
 * Changed addresses are collected in a short waiting list and sent together every 10 minutes
 * (`seo:indexnow`), so a busy day of edits is a handful of requests. The key that proves the site is
 * ours is public by design and served at /{key}.txt.
 */
class IndexNow
{
    public const ENDPOINT = 'https://api.indexnow.org/indexnow';

    /**
     * Tried in order. Engines in IndexNow share every submission with each other, so when the main
     * address refuses (Bing can take a day or two to accept a brand-new key), Yandex passes it on.
     */
    public const ENDPOINTS = [self::ENDPOINT, 'https://yandex.com/indexnow'];

    public const LAST = 'seo.indexnow.last';

    public static function enabled(): bool
    {
        return (bool) config('seo.indexnow.enabled');
    }

    /** The site's IndexNow key, made once and kept in the platform settings. */
    public static function key(): string
    {
        $key = (string) config('seo.indexnow_key');
        if (! preg_match('/^[a-f0-9]{32}$/', $key)) {
            $key = bin2hex(random_bytes(16));
            PlatformSettings::save(['seo.indexnow_key' => $key], null);
        }

        return $key;
    }

    public static function queue(string $url): void
    {
        if (! self::enabled() || ! str_starts_with($url, Seo::siteUrl().'/')) {
            return;
        }
        try {
            DB::table('indexnow_queue')->insertOrIgnore(['url_hash' => sha1($url), 'url' => $url, 'created_at' => now()]);
        } catch (\Throwable) {
            // Telling search engines is a nice-to-have: never let it break saving a listing.
        }
    }

    /** A listing changed in a way search engines should see (resold copies point at their supplier, so they're skipped). */
    public static function queueProduct(Product $p): void
    {
        if ($p->source_product_id) {
            return;
        }
        self::queue(route('products.show', $p->slug));
        if ($p->wasChanged('slug') && ($old = $p->getOriginal('slug'))) {
            self::queue(route('products.show', $old));
        }
    }

    /** Send everything waiting. Returns how many addresses went out. */
    public function flush(): int
    {
        // While the shop is closed (maintenance mode) every page and the key file say "back soon":
        // keep the list and send it once the shop is open again.
        if (! self::enabled() || config('marketplace.platform.maintenance')) {
            return 0;
        }
        $rows = DB::table('indexnow_queue')->orderBy('id')->limit(10000)->get(['id', 'url']);
        DB::table('indexnow_queue')->whereIn('id', $rows->pluck('id'))->delete();
        // Same address sent within the last hour: skip (IndexNow asks not to repeat quickly).
        $urls = $rows->pluck('url')->reject(fn ($u) => Cache::has('seo.indexnow.sent.'.md5($u)))->values()->all();
        if (! $urls) {
            return 0;
        }

        $site = Seo::siteUrl();
        $key = self::key();
        $sent = 0;
        foreach (array_chunk($urls, 10000) as $chunk) {
            $ok = false;
            $status = 0;
            foreach (self::ENDPOINTS as $endpoint) {
                try {
                    $res = Http::timeout(30)->acceptJson()->post($endpoint, [
                        'host' => parse_url($site, PHP_URL_HOST),
                        'key' => $key,
                        'keyLocation' => $site.'/'.$key.'.txt',
                        'urlList' => $chunk,
                    ]);
                    $ok = $res->successful();
                    $status = $res->status();
                } catch (\Throwable) {
                    $ok = false;
                    $status = 0;
                }
                if ($ok) {
                    break;
                }
            }
            if (! $ok) {
                // Put them back for the next run when it may work later: busy (429/5xx), no answer, or
                // 403 "key not valid", which also happens while a brand-new key is still being checked.
                if ($status === 0 || $status === 403 || $status === 429 || $status >= 500) {
                    foreach ($chunk as $u) {
                        self::queue($u);
                    }
                }
                Cache::forever(self::LAST, ['at' => now()->toIso8601String(), 'count' => 0, 'status' => $status]);

                return $sent;
            }
            foreach ($chunk as $u) {
                Cache::put('seo.indexnow.sent.'.md5($u), true, now()->addHour());
            }
            $sent += count($chunk);
            Cache::forever(self::LAST, ['at' => now()->toIso8601String(), 'count' => count($chunk), 'status' => $status]);
        }

        return $sent;
    }

    public static function pendingCount(): int
    {
        return DB::table('indexnow_queue')->count();
    }
}
