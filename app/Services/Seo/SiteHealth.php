<?php

namespace App\Services\Seo;

use App\Http\Controllers\Seo\RobotsController;
use App\Http\Controllers\SitemapController;
use App\Models\Product;
use App\Support\Seo\ListingSeo;
use App\Support\Seo\Seo;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Site Health: a weekly check-up of the shop the way Google sees it. It reads robots.txt and the
 * sitemap, opens the main pages plus a sample of listings, checks titles, descriptions, headings,
 * picture descriptions, speed and every internal link it finds, then turns what it found into a
 * plain-English to-do list with a score. It only ever reads pages — it never changes anything.
 */
class SiteHealth
{
    public const SEVERITY = ['critical' => 'Fix now', 'warning' => 'Should fix', 'notice' => 'Good to know'];

    private const PENALTY = ['critical' => 15, 'warning' => 6, 'notice' => 2];

    /**
     * Every problem the check can report: how serious, a plain title, why it matters, how to fix it,
     * and (optionally) the admin screen that fixes it.
     */
    public const ISSUES = [
        'maintenance' => ['critical', 'The shop is closed for maintenance', 'Maintenance mode is on, so shoppers and Google see a "back soon" page instead of the shop. That is fine for a short while; after a few days Google starts dropping pages from its results.', 'When you are ready, turn off "Maintenance mode" in Admin → Settings → Site switches. The full check runs again on Monday, or click "Run check now".', 'admin.settings.index'],
        'robots_blocked' => ['critical', 'robots.txt blocks Google', 'robots.txt tells search engines to stay out of the whole shop, so nothing can appear on Google.', 'This should never happen on the live shop. Tell your developer straight away.'],
        'sitemap_broken' => ['critical', 'The sitemap does not open', 'The sitemap is the list of pages you hand to Google. If it fails, Google finds new listings much more slowly.', 'Open the sitemap link below. If it shows an error, tell your developer.'],
        'server_errors' => ['critical', 'Pages that crash', 'These pages show an error instead of the page. Google drops pages that keep failing.', 'Send this list to your developer; the error log has the details.'],
        'unreachable' => ['critical', 'Pages that did not answer', 'These pages took more than 25 seconds or did not answer at all.', 'Open them yourself. If they are slow or fail, tell your developer.'],
        'broken_links' => ['critical', 'Links to pages that do not exist', 'A link on your site leads to "page not found". Shoppers hit a dead end and Google wastes its visits.', 'Fix or remove the link on the page shown under "Found on". A listing removed in the last few days is normal and clears on its own.'],
        'sitemap_hidden' => ['warning', 'In the sitemap but not showable', 'The sitemap tells Google about these pages, but the page is missing, moves somewhere else, or asks Google not to show it. Google trusts a sitemap less when it lists pages like this.', 'Usually it fixes itself within a day as the sitemap refreshes. If the same pages are still here next week, tell your developer.'],
        'missing_title' => ['warning', 'Pages without a title', 'The title is the blue headline in Google. Without one Google makes up its own.', 'Tell your developer which pages are missing a title.'],
        'missing_description' => ['warning', 'Pages without a description', 'The description is the grey text under the headline in Google. A good one gets more clicks.', 'For your own pages, write one in Content → Pages. For other pages, tell your developer.'],
        'duplicate_titles' => ['warning', 'Pages with the same title', 'When pages share a title Google cannot tell them apart and may show only one of them.', 'Give each page a title that says what is different about it.'],
        'duplicate_listing_titles' => ['warning', 'Listings with the same Google title', 'These listings end up with the same headline on Google, so they compete with each other.', 'Ask the sellers to add what makes each one different, like the part number, the side (left/right), the colour or the version.'],
        'slow_pages' => ['warning', 'Slow pages', 'Pages that take more than 1.5 seconds to build. Google ranks fast pages higher and shoppers leave slow ones.', 'Tell your developer which pages are slow. A one-off slow page can just be a busy moment.'],
        'listings_held' => ['warning', 'Listings not offered to Google yet', 'These live listings are missing a photo, a real description, a category or their fitment, so they are kept away from Google until they are complete.', 'Open SEO → Listings and remind the stores with the most listings waiting.', 'admin.seo.listings'],
        'setup_incomplete' => ['warning', 'Google setup is not finished', 'Google has not been told about the shop and its sitemap yet, so new pages are found slowly.', 'Finish the steps on the SEO → Setup page.', 'admin.seo.index'],
        'gsc_not_connected' => ['notice', 'Google numbers are not connected', 'Without the Search Console connection you cannot see clicks, searches and rankings here.', 'Follow the steps on the SEO → Dashboard page.', 'admin.seo.dashboard'],
        'title_length' => ['notice', 'Titles that are too long or too short', 'Google cuts titles after about 60 characters, and very short ones say too little.', 'Aim for 30–65 characters (not counting " | Panmotive") that say exactly what the page is. Listing titles are shortened for Google automatically; very long ones come from the seller\'s title.'],
        'description_length' => ['notice', 'Descriptions that are too long or too short', 'Google shows about 155 characters; very short descriptions waste the space.', 'Aim for 70–160 characters.'],
        'headings' => ['notice', 'Pages without exactly one main heading', 'Each page should have one main heading (H1) that says what it is about.', 'Tell your developer which pages are affected.'],
        'img_alt' => ['notice', 'Pictures without a description', 'Google Images and screen readers rely on a short description of each picture.', 'Listing photos get one automatically. For banners and pages, add the description where you upload the picture.'],
        'redirect_links' => ['notice', 'Links that take a detour', 'These links go to an old address that forwards to a new one. It works, but it is slower for shoppers and Google.', 'Update the link to point at the final address.'],
    ];

    private array $found = [];

    private array $pages = [];       // url => status of every page opened

    private array $linkedFrom = [];  // internal link => first page it was seen on

    private array $titles = [];      // title => [urls]

    private int $linksChecked = 0;

    private string $host = '';

    private string $origin = '';     // https://panmotive.com

    public function __construct(private SitemapController $sitemap, private SearchConsole $console) {}

    /** @return array{score: int, pages: int, links: int, issues: list<array>} */
    public function run(): array
    {
        $site = Seo::siteUrl();
        $this->host = (string) parse_url($site, PHP_URL_HOST);
        $this->origin = (parse_url($site, PHP_URL_SCHEME) ?: 'https').'://'.$this->host.(($port = parse_url($site, PHP_URL_PORT)) ? ':'.$port : '');

        // A closed shop answers "back soon" (503) everywhere: say that, instead of reporting every page as broken.
        if (config('marketplace.platform.maintenance')) {
            $this->add('maintenance', $site, 'Shoppers and Google see the "back soon" page');
            $this->checkSetup();

            return $this->result();
        }

        $this->checkRobots($site);
        $inSitemap = $this->checkSitemap($site);

        // The main pages, every category/brand/store/page in the sitemap, then a random sample of listings.
        $products = collect($inSitemap)->filter(fn ($u) => str_contains($u, '/products/'))->shuffle();
        $targets = collect([$site, route('products.index'), route('deals.index')])
            ->merge(collect($inSitemap)->reject(fn ($u) => str_contains($u, '/products/')))
            ->merge($products)
            ->map(fn ($u) => $this->norm($u))->unique()->take((int) config('seo.health.max_pages', 200));
        $sitemapSet = array_flip(array_map(fn ($u) => $this->norm($u), $inSitemap));

        foreach ($targets as $url) {
            $this->inspect($url, isset($sitemapSet[$url]));
        }

        // Every internal link found on those pages that wasn't opened yet: does it open?
        foreach ($this->linkedFrom as $url => $from) {
            if (isset($this->pages[$url])) {
                $this->judgeLink($url, $from, $this->pages[$url]);

                continue;
            }
            if ($this->linksChecked >= (int) config('seo.health.max_links', 300)) {
                break;
            }
            $this->linksChecked++;
            $res = $this->fetch($url);
            $this->pages[$url] = $res['status'] ?? 0;
            $this->judgeLink($url, $from, $this->pages[$url]);
        }

        foreach ($this->titles as $title => $urls) {
            if (count($urls) > 1) {
                $this->add('duplicate_titles', $urls[0], '"'.Str::limit($title, 80).'" is also used by '.(count($urls) - 1).' other page(s): '.implode(', ', array_map(fn ($u) => $this->path($u), array_slice($urls, 1, 3))));
            }
        }

        $this->checkListings();
        $this->checkSetup();

        return $this->result();
    }

    // ---------------------------------------------------------------- checks

    private function checkRobots(string $site): void
    {
        $res = $this->fetch($site.'/robots.txt');
        if ($res && $res['status'] === 200 && self::blocksEveryone($res['body'])) {
            $this->add('robots_blocked', $site.'/robots.txt', 'Tells every robot "Disallow: /"');
        }
    }

    /** True when the rules for all robots (User-agent: *) shut out the whole site. Rules for single bots don't count. */
    public static function blocksEveryone(string $robots): bool
    {
        $agents = [];
        $inRules = false;
        foreach (preg_split('/\R/', $robots) as $line) {
            $line = trim(preg_replace('/#.*$/', '', $line));
            if (preg_match('/^user-agent:\s*(.+)$/i', $line, $m)) {
                $agents = $inRules ? [] : $agents;
                $inRules = false;
                $agents[] = trim($m[1]);
            } elseif (preg_match('/^(dis)?allow:/i', $line)) {
                $inRules = true;
                if (in_array('*', $agents, true) && preg_match('/^disallow:\s*\/\s*$/i', $line)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return list<string> every address listed in the sitemap */
    private function checkSitemap(string $site): array
    {
        $index = $this->fetch($site.'/sitemap.xml');
        if (! $index || $index['status'] !== 200 || ! str_contains($index['body'], '<sitemapindex')) {
            $this->add('sitemap_broken', $site.'/sitemap.xml', $index ? 'Answered with '.$index['status'] : 'Did not answer');

            return [];
        }

        $urls = [];
        foreach ($this->locs($index['body']) as $part) {
            $res = $this->fetch($part);
            if (! $res || $res['status'] !== 200 || ! str_contains($res['body'], '<urlset')) {
                $this->add('sitemap_broken', $part, $res ? 'Answered with '.$res['status'] : 'Did not answer');

                continue;
            }
            array_push($urls, ...$this->locs($res['body']));
        }

        return $urls;
    }

    private function inspect(string $url, bool $inSitemap): void
    {
        $res = $this->fetch($url);
        $this->pages[$url] = $res['status'] ?? 0;

        if (! $res) {
            $this->add('unreachable', $url, 'No answer within 25 seconds');

            return;
        }
        $status = $res['status'];
        if ($status >= 500) {
            $this->add('server_errors', $url, 'Error '.$status);
        }
        if ($inSitemap && $status !== 200) {
            $this->add('sitemap_hidden', $url, match (true) {
                $status >= 300 && $status < 400 => 'Forwards to '.$this->path((string) $res['location']),
                $status === 404 || $status === 410 => 'Page not found',
                default => 'Answers with '.$status,
            });
        }
        if ($status !== 200 || ! str_contains($res['type'], 'html')) {
            return;
        }

        if ($res['ms'] > (int) config('seo.health.slow_ms', 1500)) {
            $this->add('slow_pages', $url, number_format($res['ms'] / 1000, 1).' seconds');
        }

        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$res['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $x = new \DOMXPath($dom);

        $title = trim(preg_replace('/\s+/u', ' ', (string) $x->evaluate('string(//head/title)')));
        $desc = trim((string) $x->evaluate('string(//meta[@name="description"]/@content)'));
        $canonical = trim((string) $x->evaluate('string(//link[@rel="canonical"]/@href)'));
        $robots = strtolower((string) $x->evaluate('string(//meta[@name="robots"]/@content)').' '.$res['robots']);
        $hidden = str_contains($robots, 'noindex');

        if ($inSitemap && $hidden) {
            $this->add('sitemap_hidden', $url, 'Asks Google not to show it (noindex)');
        } elseif ($inSitemap && $canonical !== '' && $this->norm($canonical) !== $url) {
            $this->add('sitemap_hidden', $url, 'Points Google at '.$this->path($canonical).' instead');
        }

        if (! $hidden) {
            if ($title === '') {
                $this->add('missing_title', $url);
            } else {
                $this->titles[$title][] = $url;
                // Google may cut the " | Panmotive" ending, so only the words before it count.
                $len = mb_strlen(preg_replace('/\s*[|–-]\s*Panmotive$/iu', '', $title));
                if ($len > 70 || $len < 10) {
                    $this->add('title_length', $url, $len.' characters: "'.Str::limit($title, 90).'"');
                }
            }
            if ($desc === '') {
                $this->add('missing_description', $url);
            } elseif (($len = mb_strlen($desc)) > 170 || $len < 50) {
                $this->add('description_length', $url, $len.' characters');
            }
            $h1 = $x->query('//h1')->length;
            if ($h1 !== 1) {
                $this->add('headings', $url, $h1 === 0 ? 'No main heading' : $h1.' main headings');
            }
        }

        $noAlt = 0;
        foreach ($x->query('//img') as $img) {
            if (! $img->hasAttribute('alt') && ! str_contains((string) $img->getAttribute('aria-hidden'), 'true')) {
                $noAlt++;
            }
        }
        if ($noAlt > 0) {
            $this->add('img_alt', $url, $noAlt.' picture(s)');
        }

        foreach ($x->query('//a[@href]') as $a) {
            if ($link = $this->internal((string) $a->getAttribute('href'), $url)) {
                $this->linkedFrom[$link] ??= $url;
            }
        }
    }

    private function judgeLink(string $url, string $from, int $status): void
    {
        match (true) {
            $status === 404 || $status === 410 => $this->add('broken_links', $url, 'Found on '.$this->path($from)),
            $status >= 300 && $status < 400 => $this->add('redirect_links', $url, 'Found on '.$this->path($from)),
            $status >= 500 && ! isset($this->found['server_errors'][$url]) => $this->add('server_errors', $url, 'Error '.$status.' (linked from '.$this->path($from).')'),
            $status === 0 && ! isset($this->found['unreachable'][$url]) => $this->add('unreachable', $url, 'Linked from '.$this->path($from)),
            default => null,
        };
    }

    private function checkListings(): void
    {
        $hidden = ListingSeo::hidden();
        if ($hidden) {
            $this->add('listings_held', route('admin.seo.listings'), count($hidden).' listing(s) waiting for the seller');
        }

        // Same Google headline on several complete listings.
        $byTitle = [];
        Product::listed()->original()->whereNotIn('id', array_keys($hidden))
            ->with(['fitments.make', 'fitments.model', 'brand', 'category.parent', 'seller.sellerProfile'])
            ->chunkById(500, function ($chunk) use (&$byTitle) {
                foreach ($chunk as $p) {
                    $byTitle[mb_strtolower(ListingSeo::title($p))][] = $p->slug;
                }
            });
        foreach ($byTitle as $title => $slugs) {
            if (count($slugs) > 1) {
                $this->add('duplicate_listing_titles', route('products.show', $slugs[0]), count($slugs).' listings are titled "'.Str::limit(Str::title($title), 80).'"');
            }
        }
    }

    private function checkSetup(): void
    {
        $verified = filled(config('seo.google_verification')) || (bool) config('seo.wizard.gsc_verified');
        if (! $verified || ! config('seo.wizard.sitemap_submitted')) {
            $this->add('setup_incomplete', route('admin.seo.index'), ! $verified ? 'Google Search Console is not verified' : 'The sitemap has not been sent to Google');
        }
        if (! $this->console->connected()) {
            $this->add('gsc_not_connected', route('admin.seo.dashboard'));
        }
    }

    // ---------------------------------------------------------------- result

    private function add(string $key, string $url, string $detail = ''): void
    {
        $this->found[$key][$url] ??= $detail;
    }

    private function result(): array
    {
        $order = array_flip(array_keys(self::SEVERITY));
        $issues = collect($this->found)->map(function ($items, $key) {
            [$severity, $title, $why, $fix] = self::ISSUES[$key];

            return [
                'key' => $key, 'severity' => $severity, 'title' => $title, 'why' => $why, 'fix' => $fix,
                'route' => self::ISSUES[$key][4] ?? null,
                'count' => count($items),
                'items' => collect($items)->take(50)->map(fn ($detail, $url) => ['url' => $url, 'detail' => $detail])->values()->all(),
            ];
        })->sortBy(fn ($i) => [$order[$i['severity']], -$i['count']])->values();

        $score = 100 - $issues->sum(fn ($i) => self::PENALTY[$i['severity']]);

        return [
            'score' => max(0, min(100, $score)),
            'pages' => count($this->pages) - $this->linksChecked,
            'links' => $this->linksChecked,
            'issues' => $issues->all(),
        ];
    }

    // ---------------------------------------------------------------- plumbing

    /** @return array{status: int, ms: int, body: string, type: string, robots: string, location: ?string}|null */
    private function fetch(string $url): ?array
    {
        usleep(max(0, (int) config('seo.health.pause_ms', 100)) * 1000);

        $options = ['allow_redirects' => false];
        if ($ip = config('seo.health.resolve_ip')) {
            $host = (string) parse_url($url, PHP_URL_HOST);
            $options['curl'] = [CURLOPT_RESOLVE => ["{$host}:443:{$ip}", "{$host}:80:{$ip}"]];
            $options['verify'] = false;   // the origin certificate is Cloudflare's, not a public one
        }

        $start = microtime(true);
        try {
            $res = Http::withOptions($options)->withUserAgent('PanmotiveSiteHealth/1.0')->timeout(25)->get($url);
        } catch (\Throwable) {
            return null;
        }

        return [
            'status' => $res->status(),
            'ms' => (int) round((microtime(true) - $start) * 1000),
            'body' => (string) $res->body(),
            'type' => strtolower((string) $res->header('Content-Type')),
            'robots' => (string) $res->header('X-Robots-Tag'),
            'location' => $res->header('Location') ?: null,
        ];
    }

    /** @return list<string> */
    private function locs(string $xml): array
    {
        preg_match_all('#<loc>\s*([^<]+?)\s*</loc>#i', $xml, $m);

        return array_map(fn ($u) => html_entity_decode($u, ENT_QUOTES | ENT_XML1), $m[1]);
    }

    /** An internal shop page worth checking, or null (other sites, accounts, carts, filtered lists…). */
    private function internal(string $href, string $base): ?string
    {
        $href = trim($href);
        if ($href === '' || str_starts_with($href, '#') || preg_match('#^(mailto|tel|javascript|data):#i', $href)) {
            return null;
        }
        if (str_starts_with($href, '//')) {
            $href = (parse_url($this->origin, PHP_URL_SCHEME)).':'.$href;
        } elseif (str_starts_with($href, '/')) {
            $href = $this->origin.$href;
        } elseif (! preg_match('#^https?://#i', $href)) {
            return null;
        }
        $p = parse_url($href);
        if (($p['host'] ?? '') !== $this->host || isset($p['query'])) {
            return null;
        }
        $path = $p['path'] ?? '/';
        foreach (RobotsController::BLOCKED as $blocked) {
            if (! str_contains($blocked, '*') && str_starts_with(rtrim($path, '/').'/', rtrim($blocked, '/').'/')) {
                return null;
            }
        }
        if (preg_match('#^/(login|register|logout|forgot-password|sell|seller|admin)\b#', $path)) {
            return null;
        }

        return $this->norm($this->origin.$path);
    }

    private function norm(string $url): string
    {
        $url = preg_replace('/#.*$/', '', trim($url));

        return rtrim($url, '/');
    }

    private function path(string $url): string
    {
        $p = parse_url($url);

        return ($p['path'] ?? '/').(isset($p['query']) ? '?'.$p['query'] : '');
    }
}
