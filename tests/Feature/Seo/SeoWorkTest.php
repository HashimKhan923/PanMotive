<?php

namespace Tests\Feature\Seo;

use App\Models\Category;
use App\Models\Product;
use App\Models\SearchLog;
use App\Models\SellerProfile;
use App\Models\SeoKeywordRank;
use App\Models\SeoTask;
use App\Models\SeoTrackedKeyword;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use App\Services\Seo\KeywordInsights;
use App\Services\Seo\SearchConsole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class SeoWorkTest extends TestCase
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

        // Two headlights that fit a 2018 Hondo Civvy → vehicle pages exist.
        $seller = User::factory()->create();
        SellerProfile::create(['user_id' => $seller->id, 'business_name' => 'Lamp Shop', 'business_type' => 'llc', 'status' => 'approved', 'slug' => 'lamp-shop']);
        $cat = Category::create(['name' => 'Headlights', 'slug' => 'kw-headlights', 'is_active' => true]);
        $make = VehicleMake::create(['name' => 'Hondo', 'slug' => 'hondo']);
        $model = VehicleModel::create(['vehicle_make_id' => $make->id, 'name' => 'Civvy', 'slug' => 'civvy']);
        $v = Vehicle::create(['vehicle_make_id' => $make->id, 'vehicle_model_id' => $model->id, 'year' => 2018]);
        foreach ([1, 2] as $i) {
            Product::create(['seller_id' => $seller->id, 'category_id' => $cat->id, 'title' => "LED Headlight $i", 'slug' => "kw-led-$i-".Str::random(4), 'price' => 99, 'quantity' => 3, 'status' => 'active'])
                ->fitments()->attach($v->id);
        }
    }

    public function test_shop_searches_are_recorded_without_keystroke_noise_or_bots(): void
    {
        $this->withHeader('User-Agent', 'Mozilla/5.0')->get(rtrim(config('app.url'), '/').'/shop?q=Tundra+Tonneau+Cover')->assertOk();
        $this->assertDatabaseHas('search_logs', ['query' => 'tundra tonneau cover', 'results' => 0]);

        $this->withHeader('User-Agent', 'Googlebot/2.1')->get(rtrim(config('app.url'), '/').'/shop?q=bot+search')->assertOk();
        $this->assertDatabaseMissing('search_logs', ['query' => 'bot search']);

        // Live typing in one visit becomes one search; opening a result counts as a click.
        request()->headers->set('User-Agent', 'Mozilla/5.0');
        session()->start();
        SearchLog::query()->delete();
        SearchLog::record('hea', 0);
        SearchLog::record('headl', 2);
        SearchLog::record('Headlights', 2);
        SearchLog::record('Headlights', 2);   // paging the same search adds nothing
        $this->assertSame(1, SearchLog::count());
        $this->assertSame('headlights', SearchLog::first()->query);
        SearchLog::recordClick(Product::first()->id);
        $this->assertSame(Product::first()->id, SearchLog::first()->clicked_product_id);
    }

    public function test_keywords_page_shows_searches_and_the_page_that_should_win(): void
    {
        $this->assertSame('/parts/hondo/civvy/kw-headlights', app(KeywordInsights::class)->bestPage('civvy headlights')['path']);
        $this->assertSame('/parts/hondo/civvy/2018/kw-headlights', app(KeywordInsights::class)->bestPage('2018 hondo civvy headlight')['path']);
        $this->assertNull(app(KeywordInsights::class)->bestPage('garden hose'));

        foreach (range(1, 4) as $i) {
            SearchLog::create(['query' => 'tundra tonneau cover', 'results' => 0]);
        }
        SearchLog::create(['query' => 'civvy headlights', 'results' => 2]);

        $this->actingAs($this->admin)->get($this->adminUrl.'/seo/keywords')->assertOk()
            ->assertSee('Searched but found nothing')
            ->assertSee('tundra tonneau cover')
            ->assertSee('Hondo Civvy headlights')     // best page for "civvy headlights"
            ->assertSee('Connect Google to see these');
    }

    public function test_weekly_todo_picks_useful_jobs_and_remembers_what_is_done(): void
    {
        foreach (range(1, 5) as $i) {
            SearchLog::create(['query' => 'tundra tonneau cover', 'results' => 0]);
        }

        $this->actingAs($this->admin)->get($this->adminUrl.'/seo/todo')->assertOk()
            ->assertSee('Verify Panmotive in Google Search Console')
            ->assertSee('5 shoppers searched “tundra tonneau cover” and found nothing', false)
            ->assertSee('Write your own words for');

        $tasks = SeoTask::all();
        $this->assertLessThanOrEqual(5, $tasks->count());
        $first = $tasks->sortByDesc('priority')->first();
        $this->assertSame('setup', $first->kind);

        $this->actingAs($this->admin)->post($this->adminUrl.'/seo/todo/'.$first->id)->assertSessionHas('success');
        $this->assertNotNull($first->fresh()->done_at);

        // New jobs keep the finished one; the same week is never picked twice.
        $this->actingAs($this->admin)->post($this->adminUrl.'/seo/todo-refresh')->assertSessionHas('success');
        $this->assertNotNull(SeoTask::find($first->id)?->done_at);
        $this->actingAs($this->admin)->get($this->adminUrl.'/seo/dashboard')->assertOk()->assertSee("This week's to-do");
    }

    public function test_rank_tracker_reads_daily_positions_from_search_console(): void
    {
        app(SearchConsole::class)->saveKey(SearchConsole::parseKey(json_encode([
            'type' => 'service_account', 'private_key_id' => 'k1', 'client_email' => 'robot@p.iam.gserviceaccount.com',
            'private_key' => file_get_contents(base_path('tests/Fixtures/test-only-robot-key.pem')),
        ])));
        \App\Support\PlatformSettings::save(['seo.gsc_property' => 'sc-domain:panmotive.com'], null);

        Http::fake(function (Request $r) {
            if (str_contains($r->url(), 'oauth2.googleapis.com')) {
                return Http::response(['access_token' => 'tok']);
            }
            if (str_contains($r->url(), '/searchAnalytics/query') && isset($r['dimensionFilterGroups'])) {
                $kw = $r['dimensionFilterGroups'][0]['filters'][0]['expression'];

                return Http::response(['rows' => [
                    ['keys' => [now()->subDays(10)->toDateString()], 'clicks' => 1, 'impressions' => 40, 'ctr' => 0.02, 'position' => 14.0],
                    ['keys' => [now()->subDays(3)->toDateString()], 'clicks' => 3, 'impressions' => 60, 'ctr' => 0.05, 'position' => $kw === 'civvy headlights' ? 8.4 : 30],
                ]]);
            }

            return Http::response(['rows' => []]);
        });

        $this->actingAs($this->admin)->post($this->adminUrl.'/seo/ranks', ['keyword' => '  Civvy   Headlights '])->assertRedirect()->assertSessionHas('success');
        $kw = SeoTrackedKeyword::where('keyword', 'civvy headlights')->firstOrFail();
        $this->assertSame(30, $kw->ranks()->count());   // the last month, filled straight away
        $this->assertEquals(8.4, $kw->ranks()->whereNotNull('position')->orderByDesc('date')->value('position'));

        $this->actingAs($this->admin)->get($this->adminUrl.'/seo/ranks')->assertOk()
            ->assertSee('civvy headlights')->assertSee('8.4')->assertSee('Reached page 1');

        $this->artisan('seo:daily')->assertSuccessful();

        $this->actingAs($this->admin)->delete($this->adminUrl.'/seo/ranks/'.$kw->id)->assertSessionHas('success');
        $this->assertSame(0, SeoKeywordRank::count());
    }
}
