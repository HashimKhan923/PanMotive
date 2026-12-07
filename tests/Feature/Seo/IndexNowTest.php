<?php

namespace Tests\Feature\Seo;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\Seo\IndexNow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class IndexNowTest extends TestCase
{
    use RefreshDatabase;

    private string $site;

    protected function setUp(): void
    {
        parent::setUp();
        config(['seo.indexnow.enabled' => true]);
        $this->site = rtrim(config('app.url'), '/');
    }

    private function product(array $attrs = []): Product
    {
        return Product::create($attrs + [
            'seller_id' => User::factory()->create()->id,
            'category_id' => Category::create(['name' => 'C', 'slug' => 'c-'.uniqid()])->id,
            'title' => 'Brake Pads', 'slug' => 'pads-'.uniqid(), 'price' => 50, 'quantity' => 3, 'status' => 'active',
        ]);
    }

    public function test_changed_listings_are_sent_in_one_batch_with_a_key_file_that_proves_the_site(): void
    {
        Http::fake(['api.indexnow.org/*' => Http::response('', 202)]);

        $live = $this->product();
        $this->product(['status' => 'draft']);                 // a draft isn't news for search engines
        $quiet = $this->product();
        \Illuminate\Support\Facades\DB::table('indexnow_queue')->delete();
        $quiet->update(['views_count' => 10]);                  // invisible change: nothing queued
        $live->update(['price' => 45]);                          // price change: queued
        $this->assertSame(1, IndexNow::pendingCount());

        $this->artisan('seo:indexnow')->assertSuccessful();

        Http::assertSent(fn (Request $r) => $r->url() === IndexNow::ENDPOINT
            && $r['host'] === parse_url($this->site, PHP_URL_HOST)
            && $r['urlList'] === [route('products.show', $live->slug)]
            && $r['keyLocation'] === $this->site.'/'.IndexNow::key().'.txt');
        $this->assertSame(0, IndexNow::pendingCount());
        $this->assertSame(202, Cache::get(IndexNow::LAST)['status']);

        // The key file answers with the key; any other 32-letter name is a normal "not found".
        $this->get($this->site.'/'.IndexNow::key().'.txt')->assertOk()->assertSeeText(IndexNow::key());
        $this->get($this->site.'/'.str_repeat('a', 32).'.txt')->assertNotFound();

        // Sent within the hour: not repeated.
        $live->update(['price' => 44]);
        $this->artisan('seo:indexnow');
        Http::assertSentCount(1);
    }

    public function test_out_of_stock_and_removed_listings_are_reported_and_failures_retry(): void
    {
        $p = $this->product();
        \Illuminate\Support\Facades\DB::table('indexnow_queue')->delete();
        $p->update(['quantity' => 2]);                           // still in stock: not news
        $this->assertSame(0, IndexNow::pendingCount());
        $p->update(['quantity' => 0]);                           // sold out: news
        $this->assertSame(1, IndexNow::pendingCount());

        Http::fake(['*' => Http::response('', 503)]);                     // every engine busy
        $this->artisan('seo:indexnow');
        $this->assertSame(1, IndexNow::pendingCount());          // Bing was busy: kept for the next run

        \Illuminate\Support\Facades\DB::table('indexnow_queue')->delete();
        $p->delete();
        $this->assertSame(1, IndexNow::pendingCount());
    }

    public function test_when_the_main_address_refuses_a_new_key_another_engine_takes_the_batch(): void
    {
        Http::fake([
            'api.indexnow.org/*' => Http::response(['errorCode' => 'UserForbiddedToAccessSite'], 403),
            'yandex.com/*' => Http::response(['success' => true], 202),
        ]);
        $p = $this->product();

        $this->artisan('seo:indexnow')->assertSuccessful();

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'yandex.com/indexnow') && $r['urlList'] === [route('products.show', $p->slug)]);
        $this->assertSame(0, IndexNow::pendingCount());
        $this->assertSame(202, Cache::get(IndexNow::LAST)['status']);
    }

    public function test_changes_wait_while_the_shop_is_closed_and_go_out_when_it_opens(): void
    {
        Http::fake(['*' => Http::response('', 200)]);
        config(['marketplace.platform.maintenance' => true]);
        $this->product();

        $this->artisan('seo:indexnow');
        Http::assertNothingSent();
        $this->assertSame(1, IndexNow::pendingCount());

        config(['marketplace.platform.maintenance' => false]);
        $this->artisan('seo:indexnow');
        Http::assertSentCount(1);
        $this->assertSame(0, IndexNow::pendingCount());
    }

    public function test_nothing_is_queued_or_sent_when_switched_off(): void
    {
        config(['seo.indexnow.enabled' => false]);
        Http::fake();
        $this->product();
        $this->artisan('seo:indexnow');
        $this->assertSame(0, IndexNow::pendingCount());
        Http::assertNothingSent();
    }
}
