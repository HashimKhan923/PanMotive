<?php

namespace App\Services\Seo;

use Firebase\JWT\JWT;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Reads Panmotive's numbers from Google Search Console with a "robot" (Google Cloud service account).
 *
 * The owner uploads the robot's key file once in Admin → SEO; it is stored encrypted with the app key on
 * the private disk and never shown again. Google's numbers are cached for a few hours, so the dashboard
 * is fast and stays far inside Google's free limits.
 */
class SearchConsole
{
    public const KEY_PATH = 'seo/search-console-key.enc';

    private const API = 'https://www.googleapis.com/webmasters/v3';

    // Read numbers + send the sitemap. Nothing else on the account can be touched.
    private const SCOPE = 'https://www.googleapis.com/auth/webmasters';

    /** Google's numbers arrive 2–3 days late; ranges end here so the last days aren't falsely empty. */
    public const LAG_DAYS = 2;

    public const RANGES = [7 => '7 days', 28 => '28 days', 90 => '3 months'];

    // ---------------------------------------------------------------- the robot's key

    /** @return array{client_email: string, private_key: string, token_uri?: string, project_id?: string}|null */
    public function key(): ?array
    {
        try {
            $raw = Storage::disk('local')->get(self::KEY_PATH);

            return $raw ? json_decode(Crypt::decryptString($raw), true) : null;
        } catch (\Throwable) {
            return null;   // missing, or the app key changed
        }
    }

    public function hasKey(): bool
    {
        return $this->key() !== null;
    }

    public function robotEmail(): ?string
    {
        return $this->key()['client_email'] ?? null;
    }

    public function property(): string
    {
        return (string) config('seo.gsc_property');
    }

    public function connected(): bool
    {
        return $this->hasKey() && $this->property() !== '';
    }

    /**
     * Checks an uploaded key file and keeps only what is needed.
     *
     * @throws SearchConsoleException with a plain-English reason
     */
    public static function parseKey(string $json): array
    {
        $data = json_decode($json, true);
        if (! is_array($data)) {
            throw new SearchConsoleException('That file is not a Google key file. Download the JSON key of the robot (service account) and upload that.');
        }
        if (($data['type'] ?? '') !== 'service_account' || empty($data['client_email']) || empty($data['private_key'])) {
            throw new SearchConsoleException('This is not a robot (service account) key. In Google Cloud open IAM & Admin → Service Accounts → your robot → Keys → Add key → JSON.');
        }
        if (! str_ends_with((string) $data['client_email'], '.gserviceaccount.com') || ! openssl_pkey_get_private((string) $data['private_key'])) {
            throw new SearchConsoleException('The key file looks damaged. Create a new JSON key for the robot and upload it again.');
        }

        return array_intersect_key($data, array_flip(['client_email', 'private_key', 'token_uri', 'project_id', 'private_key_id']));
    }

    public function saveKey(array $key): void
    {
        Storage::disk('local')->put(self::KEY_PATH, Crypt::encryptString(json_encode($key)));
        $this->clearCache();
    }

    public function forget(): void
    {
        Storage::disk('local')->delete(self::KEY_PATH);
        $this->clearCache();
    }

    public function clearCache(): void
    {
        Cache::forget($this->tokenKey());
        Cache::put('seo.gsc.generation', (int) Cache::get('seo.gsc.generation', 0) + 1);
    }

    // ---------------------------------------------------------------- Google calls

    /** Sites the robot was added to (unverified ones are useless and left out). */
    public function sites(): array
    {
        $entries = $this->call('get', '/sites')->json('siteEntry') ?? [];

        return collect($entries)->reject(fn ($s) => ($s['permissionLevel'] ?? '') === 'siteUnverifiedUser')
            ->pluck('siteUrl')->sort()->values()->all();
    }

    /** @return list<array{keys?: list<string>, clicks: float, impressions: float, ctr: float, position: float}> */
    public function query(Carbon $from, Carbon $to, array $dimensions = [], int $rows = 1000, ?string $exactQuery = null, bool $withSpam = false): array
    {
        $result = $this->call('post', $this->siteBase().'/searchAnalytics/query', array_filter([
            'startDate' => $from->toDateString(),
            'endDate' => $to->toDateString(),
            'dimensions' => $dimensions,
            'rowLimit' => $rows,
            'dataState' => 'final',
            'dimensionFilterGroups' => $exactQuery !== null
                ? [['filters' => [['dimension' => 'query', 'operator' => 'equals', 'expression' => $exactQuery]]]]
                : null,
        ], fn ($v) => $v !== null))->json('rows') ?? [];

        // Rows that name a search never include the old hack's gambling-spam searches (config seo.spam_queries).
        $at = array_search('query', $dimensions, true);
        if ($withSpam || $at === false) {
            return $result;
        }

        return array_values(array_filter($result, fn ($r) => ! self::isSpam((string) ($r['keys'][$at] ?? ''))));
    }

    public function sitemaps(): array
    {
        return $this->call('get', $this->siteBase().'/sitemaps')->json('sitemap') ?? [];
    }

    public function submitSitemap(string $url): void
    {
        $this->call('put', $this->siteBase().'/sitemaps/'.rawurlencode($url));
        $this->clearCache();
    }

    // ---------------------------------------------------------------- the dashboard

    /** Everything the SEO dashboard shows for a range, cached for six hours. */
    public function report(int $days): array
    {
        $days = array_key_exists($days, self::RANGES) ? $days : 28;
        $key = 'seo.gsc.report.'.md5($this->property()).'.'.$days.'.'.Cache::get('seo.gsc.generation', 0).'.'.now()->toDateString();

        return Cache::remember($key, now()->addHours(6), fn () => $this->build($days));
    }

    private function build(int $days): array
    {
        $to = now()->subDays(self::LAG_DAYS)->startOfDay();
        $from = $to->copy()->subDays($days - 1);
        $prevTo = $from->copy()->subDay();
        $prevFrom = $prevTo->copy()->subDays($days - 1);

        $byDate = fn (array $rows) => collect($rows)->keyBy(fn ($r) => $r['keys'][0]);
        // Spam searches (config seo.spam_queries) are taken out of every number on the dashboard.
        $now = $this->withoutSpam($byDate($this->query($from, $to, ['date'])), $from, $to, 'date');
        $before = $this->withoutSpam($byDate($this->query($prevFrom, $prevTo, ['date'])), $prevFrom, $prevTo, 'date');

        $labels = $clicks = $previous = $impressions = [];
        for ($i = 0; $i < $days; $i++) {
            $d = $from->copy()->addDays($i)->toDateString();
            $p = $prevFrom->copy()->addDays($i)->toDateString();
            $labels[] = Carbon::parse($d)->format('M j');
            $clicks[] = (int) ($now[$d]['clicks'] ?? 0);
            $impressions[] = (int) ($now[$d]['impressions'] ?? 0);
            $previous[] = (int) ($before[$p]['clicks'] ?? 0);
        }

        $queries = array_values(array_filter($this->query($from, $to, ['query']), fn ($r) => ! self::isSpam($r['keys'][0])));
        $prevQueries = collect($this->query($prevFrom, $prevTo, ['query']))->reject(fn ($r) => self::isSpam($r['keys'][0]))->keyBy(fn ($r) => $r['keys'][0]);
        $pages = $this->withoutSpam(collect($this->query($from, $to, ['page']))->keyBy(fn ($r) => $r['keys'][0]), $from, $to, 'page')
            ->filter(fn ($r) => $r['impressions'] > 0)->values()->all();
        $prevPages = $this->withoutSpam(collect($this->query($prevFrom, $prevTo, ['page']))->keyBy(fn ($r) => $r['keys'][0]), $prevFrom, $prevTo, 'page');

        $q = collect($queries)->map(fn ($r) => $this->row($r, $prevQueries[$r['keys'][0]] ?? null));
        $pg = collect($pages)->map(fn ($r) => $this->row($r, $prevPages[$r['keys'][0]] ?? null) + ['path' => $this->path($r['keys'][0])]);
        $minSeen = $days <= 7 ? 3 : 10;

        return [
            'from' => $from->toDateString(), 'to' => $to->toDateString(), 'days' => $days,
            'totals' => $this->totals($now), 'previous' => $this->totals($before),
            'chart' => ['labels' => $labels, 'clicks' => $clicks, 'previous' => $previous, 'impressions' => $impressions],
            'queries' => $q->sortByDesc(fn ($r) => [$r['clicks'], $r['impressions']])->take(15)->values()->all(),
            'pages' => $pg->sortByDesc(fn ($r) => [$r['clicks'], $r['impressions']])->take(15)->values()->all(),
            // Seen often, ranked 8–20: a small push puts these on page 1.
            'almost' => $q->filter(fn ($r) => $r['position'] >= 8 && $r['position'] <= 20 && $r['impressions'] >= $minSeen)
                ->sortByDesc('impressions')->take(15)->values()->all(),
            // On page 1 and seen a lot, but rarely clicked: the title/description needs to sell better.
            'lowClicks' => $q->filter(fn ($r) => $r['position'] <= 10 && $r['impressions'] >= $minSeen * 5 && $r['ctr'] < 0.02)
                ->sortByDesc('impressions')->take(10)->values()->all(),
            'losing' => $pg->filter(fn ($r) => $r['prevClicks'] >= 3 && $r['clicks'] < $r['prevClicks'] * 0.7)
                ->sortBy(fn ($r) => $r['clicks'] - $r['prevClicks'])->take(10)->values()->all(),
            // The 300 most-seen searches, for Keywords and the Rank Tracker suggestions.
            'allQueries' => $q->sortByDesc('impressions')->take(300)->values()->all(),
            'queryCount' => count($queries),
            'pageCount' => count($pages),
            'fetchedAt' => now()->toIso8601String(),
        ];
    }

    /** A gambling-spam search left over from the hacked server (config seo.spam_queries). */
    public static function isSpam(string $query): bool
    {
        $q = mb_strtolower($query);
        foreach ((array) config('seo.spam_queries', []) as $word) {
            if ($word !== '' && str_contains($q, mb_strtolower($word))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Rows keyed by date or page, with the spam searches' clicks and views taken out (the average
     * position is re-weighted without them). Google can't filter "everything but", so the spam is
     * fetched per date/page + search and subtracted.
     */
    private function withoutSpam(Collection $rows, Carbon $from, Carbon $to, string $dimension): Collection
    {
        if (empty(config('seo.spam_queries')) || $rows->isEmpty()) {
            return $rows;
        }
        $spam = [];
        foreach ($this->query($from, $to, [$dimension, 'query'], 25000, null, true) as $r) {
            if (self::isSpam($r['keys'][1] ?? '')) {
                $k = $r['keys'][0];
                $spam[$k]['clicks'] = ($spam[$k]['clicks'] ?? 0) + $r['clicks'];
                $spam[$k]['impressions'] = ($spam[$k]['impressions'] ?? 0) + $r['impressions'];
                $spam[$k]['weight'] = ($spam[$k]['weight'] ?? 0) + $r['position'] * $r['impressions'];
            }
        }

        return $rows->map(function ($r, $k) use ($spam) {
            if (! isset($spam[$k])) {
                return $r;
            }
            $impressions = max(0, $r['impressions'] - $spam[$k]['impressions']);
            $clicks = max(0, $r['clicks'] - $spam[$k]['clicks']);
            $weight = $r['position'] * $r['impressions'] - $spam[$k]['weight'];

            return array_merge($r, [
                'clicks' => $clicks,
                'impressions' => $impressions,
                'ctr' => $impressions ? $clicks / $impressions : 0.0,
                'position' => $impressions && $weight > 0 ? $weight / $impressions : 0.0,
            ]);
        });
    }

    private function row(array $r, ?array $prev): array
    {
        return [
            'key' => $r['keys'][0],
            'clicks' => (int) $r['clicks'],
            'impressions' => (int) $r['impressions'],
            'ctr' => (float) $r['ctr'],
            'position' => round((float) $r['position'], 1),
            'prevClicks' => (int) ($prev['clicks'] ?? 0),
            'prevPosition' => $prev ? round((float) $prev['position'], 1) : null,
        ];
    }

    /** Sums of a by-date result; the average position is weighted by how often each day was seen. */
    private function totals(Collection $rows): array
    {
        $clicks = (int) $rows->sum('clicks');
        $impressions = (int) $rows->sum('impressions');

        return [
            'clicks' => $clicks,
            'impressions' => $impressions,
            'ctr' => $impressions ? $clicks / $impressions : 0.0,
            'position' => $impressions ? round($rows->sum(fn ($r) => $r['position'] * $r['impressions']) / $impressions, 1) : null,
        ];
    }

    private function path(string $url): string
    {
        $p = parse_url($url);

        return ($p['path'] ?? '/').(isset($p['query']) ? '?'.$p['query'] : '');
    }

    // ---------------------------------------------------------------- plumbing

    private function siteBase(): string
    {
        if ($this->property() === '') {
            throw new SearchConsoleException('Pick which Search Console property to use first.');
        }

        return '/sites/'.rawurlencode($this->property());
    }

    private function tokenKey(): string
    {
        return 'seo.gsc.token.'.md5((string) ($this->key()['private_key_id'] ?? $this->robotEmail()));
    }

    private function token(): string
    {
        $key = $this->key() ?? throw new SearchConsoleException('Search Console is not connected yet.');

        return Cache::remember($this->tokenKey(), now()->addMinutes(50), function () use ($key) {
            $uri = $key['token_uri'] ?? 'https://oauth2.googleapis.com/token';
            $jwt = JWT::encode([
                'iss' => $key['client_email'], 'scope' => self::SCOPE, 'aud' => $uri,
                'iat' => time() - 30, 'exp' => time() + 3500,
            ], $key['private_key'], 'RS256');

            $res = Http::asForm()->timeout(20)->post($uri, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $jwt,
            ]);
            if (! $res->successful() || ! $res->json('access_token')) {
                throw new SearchConsoleException('Google did not accept the robot key ('.($res->json('error_description') ?? $res->json('error') ?? 'HTTP '.$res->status()).'). Make sure the robot still exists and upload a fresh key.');
            }

            return $res->json('access_token');
        });
    }

    private function call(string $method, string $path, array $body = []): Response
    {
        try {
            $http = Http::withToken($this->token())->acceptJson()->timeout(30)->retry(2, 500, throw: false);
            // Google refuses an empty JSON body ("[]") on calls that take none, like sending the sitemap (PUT).
            $res = $method === 'get' || $body === []
                ? $http->send(strtoupper($method), self::API.$path)
                : $http->{$method}(self::API.$path, $body);
        } catch (\Illuminate\Http\Client\ConnectionException) {
            throw new SearchConsoleException('Could not reach Google just now. Try again in a minute.');
        }

        if ($res->successful()) {
            return $res;
        }
        $why = (string) $res->json('error.message');

        throw new SearchConsoleException(match (true) {
            $res->status() === 403 && (str_contains($why, 'has not been used') || str_contains($why, 'disabled')) => 'The Search Console API is switched off in your Google Cloud project. Open APIs & Services → Library → "Google Search Console API" → Enable, wait 2 minutes and try again.',
            $res->status() === 403 => 'The robot is not allowed into this property yet. In Search Console open Settings → Users and permissions → Add user, paste the robot email and choose "Full".',
            $res->status() === 404 => 'Google does not know this property. Pick it again from the list.',
            $res->status() === 429 => 'Google asked us to slow down. The numbers will load again in a few minutes.',
            default => 'Google answered with an error'.($why !== '' ? ': '.$why : ' (HTTP '.$res->status().')').'.',
        });
    }
}
