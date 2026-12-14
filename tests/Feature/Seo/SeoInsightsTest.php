<?php

namespace Tests\Feature\Seo;

use App\Models\SeoHealthRun;
use App\Models\User;
use App\Services\Seo\SearchConsole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SeoInsightsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private string $adminUrl;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(\Database\Seeders\AdminPermissionSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('super_admin');
        $this->adminUrl = 'https://admin.'.config('app.domain');
    }

    private function robotKey(): string
    {
        // A throwaway key made only for these tests; it opens nothing anywhere.
        $pem = file_get_contents(base_path('tests/Fixtures/test-only-robot-key.pem'));

        return json_encode([
            'type' => 'service_account', 'project_id' => 'panmotive-seo', 'private_key_id' => 'abc123',
            'private_key' => $pem, 'client_email' => 'panmotive-seo@panmotive-seo.iam.gserviceaccount.com',
            'token_uri' => 'https://oauth2.googleapis.com/token',
        ]);
    }

    /** A pretend Google: token, one property, search numbers by dimension, sitemaps. */
    private function fakeGoogle(int $queryStatus = 200): void
    {
        Http::fake(function (Request $r) use ($queryStatus) {
            $url = $r->url();

            return match (true) {
                str_contains($url, 'oauth2.googleapis.com') => Http::response(['access_token' => 'tok', 'expires_in' => 3600]),
                str_ends_with($url, '/webmasters/v3/sites') => Http::response(['siteEntry' => [['siteUrl' => 'sc-domain:panmotive.com', 'permissionLevel' => 'siteFullUser']]]),
                str_contains($url, '/searchAnalytics/query') && $queryStatus !== 200 => Http::response(['error' => ['message' => 'User does not have sufficient permission for site']], $queryStatus),
                // A search paired with a date or page: the old hack's gambling spam, on the last day.
                str_contains($url, '/searchAnalytics/query') && count($r['dimensions'] ?? []) === 2 => Http::response(['rows' => [
                    ['keys' => [$r['dimensions'][0] === 'date' ? $r['endDate'] : 'https://panmotive.com/', 'sultanplay77'], 'clicks' => 8, 'impressions' => 343, 'ctr' => 0.02, 'position' => 6.7],
                ]]),
                str_contains($url, '/searchAnalytics/query') => Http::response(['rows' => match ($r['dimensions'][0] ?? null) {
                    'date' => [['keys' => [$r['endDate']], 'clicks' => 12, 'impressions' => 400, 'ctr' => 0.03, 'position' => 9.5]],
                    'query' => [
                        ['keys' => ['led tail lights civic'], 'clicks' => 9, 'impressions' => 150, 'ctr' => 0.06, 'position' => 4.2],
                        ['keys' => ['camry side skirts'], 'clicks' => 1, 'impressions' => 90, 'ctr' => 0.011, 'position' => 12.3],
                        ['keys' => ['sultanplay77'], 'clicks' => 8, 'impressions' => 343, 'ctr' => 0.02, 'position' => 6.7],
                        ['keys' => ['Sultan Play 77 link'], 'clicks' => 0, 'impressions' => 13, 'ctr' => 0, 'position' => 7.3],
                    ],
                    'page' => [['keys' => ['https://panmotive.com/products/civic-tails'], 'clicks' => 9, 'impressions' => 150, 'ctr' => 0.06, 'position' => 4.2]],
                    default => [],
                }]),
                str_contains($url, '/sitemaps') && $r->method() === 'PUT' => Http::response('', 204),
                str_contains($url, '/sitemaps') => Http::response(['sitemap' => []]),
                default => Http::response('', 404),
            };
        });
    }

    public function test_the_owner_connects_search_console_and_sees_google_numbers(): void
    {
        $this->fakeGoogle();

        $this->actingAs($this->admin)->get($this->adminUrl.'/seo/dashboard')->assertOk()->assertSee('Connect Google Search Console');

        // The page sends the key base64-encoded (Cloudflare blocks a raw private key in a request).
        $this->actingAs($this->admin)->post($this->adminUrl.'/seo/google/key', [
            'key_b64' => base64_encode($this->robotKey()),
        ])->assertRedirect()->assertSessionHas('success');

        // Stored encrypted, the only property was picked, and the wizard step is ticked.
        $stored = Storage::disk('local')->get(SearchConsole::KEY_PATH);
        $this->assertStringNotContainsString('PRIVATE KEY', $stored);
        $this->assertSame('sc-domain:panmotive.com', config('seo.gsc_property'));
        $this->assertTrue((bool) config('seo.wizard.gsc_verified'));

        $this->actingAs($this->admin)->get($this->adminUrl.'/seo/dashboard')->assertOk()
            ->assertSee('Clicks from Google')
            ->assertSee('led tail lights civic')
            ->assertSee('camry side skirts')        // position 12 → "almost on page 1"
            ->assertSee('Send sitemap to Google')
            ->assertDontSee('PRIVATE KEY')
            ->assertDontSee('sultanplay77')->assertDontSee('Sultan Play 77');   // the old hack's gambling searches are hidden

        // …and taken out of the totals: 400 views and 12 clicks that day, 343 and 8 of them spam.
        $report = app(SearchConsole::class)->report(28);
        $this->assertSame(57, $report['totals']['impressions']);
        $this->assertSame(4, $report['totals']['clicks']);
        $this->assertSame(['led tail lights civic', 'camry side skirts'], array_column($report['allQueries'], 'key'));

        $this->actingAs($this->admin)->post($this->adminUrl.'/seo/google/sitemap')->assertSessionHas('success');
        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && str_contains($r->url(), '/sitemaps/') && $r->body() === '');   // Google rejects "[]"
        $this->assertTrue((bool) config('seo.wizard.sitemap_submitted'));

        $this->actingAs($this->admin)->delete($this->adminUrl.'/seo/google')->assertSessionHas('success');
        $this->assertFalse(Storage::disk('local')->exists(SearchConsole::KEY_PATH));
    }

    public function test_a_wrong_file_and_google_errors_are_explained_in_plain_english(): void
    {
        $this->actingAs($this->admin)->post($this->adminUrl.'/seo/google/key', [
            'key_file' => UploadedFile::fake()->createWithContent('robot.json', '{"type":"authorized_user"}'),
        ])->assertSessionHasErrors('key_file');
        $this->assertFalse(Storage::disk('local')->exists(SearchConsole::KEY_PATH));

        $this->fakeGoogle(queryStatus: 403);
        $this->actingAs($this->admin)->post($this->adminUrl.'/seo/google/key', [
            'key_file' => UploadedFile::fake()->createWithContent('robot.json', $this->robotKey()),
        ]);
        $this->actingAs($this->admin)->get($this->adminUrl.'/seo/dashboard')->assertOk()
            ->assertSee('The robot is not allowed into this property yet');
    }

    /** A tiny pretend website for the Site Health check. */
    private function fakeSite(): void
    {
        $site = rtrim(config('app.url'), '/');
        $page = fn (string $title, string $desc, string $links = '') => Http::response(
            '<html><head><title>'.$title.'</title>'.($desc ? '<meta name="description" content="'.$desc.'">' : '').'</head><body><h1>'.$title.'</h1>'.$links.'<img src="/a.png"></body></html>',
            200, ['Content-Type' => 'text/html; charset=UTF-8']);
        $good = 'Bright plug-and-play LED tail lights for the 2018 Honda Civic, both sides included, ready to ship.';

        Http::fake(function (Request $r) use ($site, $page, $good) {
            $path = substr($r->url(), strlen($site)) ?: '/';

            return match ($path) {
                '/robots.txt' => Http::response("User-agent: *\nDisallow: /cart\n"),
                '/sitemap.xml' => Http::response('<sitemapindex><sitemap><loc>'.$site.'/sitemaps/pages-1.xml</loc></sitemap></sitemapindex>'),
                '/sitemaps/pages-1.xml' => Http::response('<urlset><url><loc>'.$site.'/</loc></url><url><loc>'.$site.'/products/civic-tails</loc></url><url><loc>'.$site.'/products/sold-and-gone</loc></url></urlset>'),
                '/', '' => $page('Panmotive auto parts marketplace', $good, '<a href="/products/civic-tails">Tails</a> <a href="/products/no-such-part">Old link</a> <a href="/cart">Cart</a> <a href="https://elsewhere.com/x">Out</a>'),
                '/products/civic-tails' => $page('2018 Honda Civic LED Tail Lights | Panmotive', $good, '<a href="/">Home</a>'),
                '/shop', '/deals' => $page('Shop all parts at Panmotive today', ''),
                default => Http::response('Not found', 404),
            };
        });
    }

    public function test_site_health_finds_broken_links_and_missing_descriptions(): void
    {
        config(['seo.health.pause_ms' => 0, 'seo.health.resolve_ip' => null]);
        $this->fakeSite();

        $this->artisan('seo:health')->assertSuccessful();

        $run = SeoHealthRun::latest('id')->first();
        $this->assertSame('done', $run->status);
        $keys = collect($run->issues)->pluck('key');
        foreach (['broken_links', 'sitemap_hidden', 'missing_description', 'img_alt', 'gsc_not_connected', 'setup_incomplete'] as $k) {
            $this->assertTrue($keys->contains($k), "expected issue $k, got ".$keys->implode(','));
        }
        $this->assertFalse($keys->contains('robots_blocked'));
        $broken = collect($run->issues)->firstWhere('key', 'broken_links');
        $this->assertStringContainsString('/products/no-such-part', $broken['items'][0]['url']);
        $this->assertLessThan(100, $run->score);

        $this->actingAs($this->admin)->get($this->adminUrl.'/seo/health')->assertOk()
            ->assertSee('Links to pages that do not exist')->assertSee('/products/no-such-part');
        $this->actingAs($this->admin)->get($this->adminUrl.'/seo/dashboard')->assertOk()->assertSee('Site health');
    }

    public function test_a_shop_closed_for_maintenance_is_reported_as_closed_not_as_crashing_pages(): void
    {
        config(['seo.health.pause_ms' => 0, 'seo.health.resolve_ip' => null, 'marketplace.platform.maintenance' => true]);
        Http::fake(['*' => Http::response('Back soon', 503)]);

        $this->artisan('seo:health')->assertSuccessful();

        $keys = collect(SeoHealthRun::latest('id')->first()->issues)->pluck('key');
        $this->assertTrue($keys->contains('maintenance'));
        $this->assertFalse($keys->contains('server_errors'));
        Http::assertNothingSent();   // no point opening pages that all say "back soon"
    }

    public function test_run_now_queues_one_check_that_the_scheduler_picks_up(): void
    {
        config(['seo.health.pause_ms' => 0, 'seo.health.resolve_ip' => null]);
        $this->fakeSite();

        $this->actingAs($this->admin)->post($this->adminUrl.'/seo/health')->assertRedirect();
        $this->actingAs($this->admin)->post($this->adminUrl.'/seo/health')->assertSessionHas('success', 'A check is already running.');
        $this->assertSame(1, SeoHealthRun::where('status', 'queued')->count());
        $this->actingAs($this->admin)->get($this->adminUrl.'/seo/health')->assertOk()->assertSee('Checking…');

        $this->artisan('seo:health --pending')->assertSuccessful();
        $this->assertSame('done', SeoHealthRun::first()->status);
    }
}
