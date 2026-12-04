<?php

namespace Tests\Feature\Seo;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\SellerProfile;
use App\Models\SeoPage;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class LandingPagesTest extends TestCase
{
    use RefreshDatabase;

    private string $site;

    private Category $headlights;

    private array $civic = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->site = rtrim(config('app.url'), '/');
        $seller = User::factory()->create();
        SellerProfile::create(['user_id' => $seller->id, 'business_name' => 'Lamp Shop', 'business_type' => 'llc', 'status' => 'approved', 'slug' => 'lamp-shop']);
        $lighting = Category::create(['name' => 'LP Lighting', 'slug' => 'lp-lighting', 'is_active' => true]);
        $this->headlights = Category::create(['name' => 'Headlights', 'slug' => 'lp-headlights', 'parent_id' => $lighting->id, 'is_active' => true]);
        $make = VehicleMake::create(['name' => 'Hondo', 'slug' => 'hondo']);
        $model = VehicleModel::create(['vehicle_make_id' => $make->id, 'name' => 'Civvy', 'slug' => 'civvy']);
        foreach ([2018, 2019] as $y) {
            $this->civic[$y] = Vehicle::create(['vehicle_make_id' => $make->id, 'vehicle_model_id' => $model->id, 'year' => $y]);
        }
        $brand = Brand::create(['name' => 'BrightCo', 'slug' => 'brightco']);

        // Three headlights for the 2018, one for the 2019.
        foreach ([2018, 2018, 2018, 2019] as $i => $y) {
            $p = Product::create([
                'seller_id' => $seller->id, 'category_id' => $this->headlights->id, 'brand_id' => $brand->id,
                'title' => "LED Headlight $i", 'slug' => "lp-led-$i-".Str::random(4), 'price' => 100 + $i, 'quantity' => 3, 'status' => 'active',
            ]);
            $p->fitments()->attach($this->civic[$y]->id);
        }
    }

    public function test_vehicle_pages_exist_for_real_listings_with_google_ready_text(): void
    {
        $this->get($this->site.'/parts/hondo')->assertOk()
            ->assertSee('Hondo Parts &amp; Accessories', false)
            ->assertSee($this->site.'/parts/hondo/civvy', false);

        $this->get($this->site.'/parts/hondo/civvy')->assertOk()
            ->assertSee($this->site.'/parts/hondo/civvy/2018', false)          // pick your year
            ->assertSee($this->site.'/parts/hondo/civvy/lp-headlights', false); // shop by part

        $this->get($this->site.'/parts/hondo/civvy/2018/lp-headlights')->assertOk()
            ->assertSee('<title>2018 Hondo Civvy Headlights | ', false)
            ->assertSee('<h1', false)->assertSee('2018 Hondo Civvy Headlights')
            ->assertSee('Shop 3 headlights for the 2018 Hondo Civvy', false)
            ->assertSee('<link rel="canonical" href="'.$this->site.'/parts/hondo/civvy/2018/lp-headlights">', false)
            ->assertSee('content="index, follow', false)
            ->assertSee('LED Headlight 0')->assertDontSee('LED Headlight 3')   // the 2019-only part is not on the 2018 page
            ->assertSee('"@type":"ItemList"', false);
    }

    public function test_thin_empty_and_unknown_pages_are_handled_safely(): void
    {
        // One listing: the page works but stays out of Google.
        $this->get($this->site.'/parts/hondo/civvy/2019')->assertOk()->assertSee('<meta name="robots" content="noindex, follow">', false);
        // No listings: forward to the next page up instead of an empty page.
        $this->get($this->site.'/parts/hondo/civvy/2017')->assertRedirect($this->site.'/parts/hondo/civvy');
        // Nonsense addresses are a normal "not found".
        $this->get($this->site.'/parts/no-such-make')->assertNotFound();
        $this->get($this->site.'/parts/hondo/no-such-model')->assertNotFound();
        $this->get($this->site.'/brands/no-such-brand')->assertNotFound();
    }

    public function test_category_and_brand_pages_and_the_sitemap(): void
    {
        $this->get($this->site.'/parts/lp-headlights')->assertOk()->assertSee('Headlights for Cars &amp; Trucks', false)
            ->assertSee($this->site.'/parts/hondo/civvy/lp-headlights', false);   // shop by vehicle
        $this->get($this->site.'/brands/brightco')->assertOk()->assertSee('BrightCo Parts &amp; Accessories', false);

        $index = $this->get($this->site.'/sitemap.xml')->assertOk()->getContent();
        $this->assertStringContainsString('/sitemaps/vehicles-1.xml', $index);
        $vehicles = $this->get($this->site.'/sitemaps/vehicles-1.xml')->assertOk()->getContent();
        $this->assertNotFalse(simplexml_load_string($vehicles));
        $this->assertStringContainsString($this->site.'/parts/hondo/civvy/2018/lp-headlights<', $vehicles);
        $this->assertStringNotContainsString('/parts/hondo/civvy/2019<', $vehicles);   // only one listing
    }

    public function test_the_owners_own_words_replace_the_automatic_text(): void
    {
        SeoPage::create(['path' => '/parts/hondo/civvy/2018', 'title' => 'Best 2018 Hondo Civvy Upgrades', 'intro' => "First paragraph.\n\nSecond <b>paragraph</b>."]);

        $this->get($this->site.'/parts/hondo/civvy/2018')->assertOk()
            ->assertSee('<title>Best 2018 Hondo Civvy Upgrades | ', false)
            ->assertSee('<p>First paragraph.</p>', false)
            ->assertSee('Second &lt;b&gt;paragraph&lt;/b&gt;.', false);   // plain text only, never raw HTML
    }

    public function test_a_removed_listing_forwards_to_the_same_part_for_the_same_vehicle(): void
    {
        $p = Product::where('title', 'LED Headlight 0')->first();
        $p->delete();

        $this->get(route('products.show', $p->slug))->assertRedirect($this->site.'/parts/hondo/civvy/2018/lp-headlights')->assertStatus(301);
    }

    public function test_the_owner_lists_edits_and_drafts_pages_in_admin(): void
    {
        $this->seed(\Database\Seeders\AdminPermissionSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $adminUrl = 'https://admin.'.config('app.domain');
        $path = '/parts/hondo/civvy/2018/lp-headlights';

        $this->actingAs($admin)->get($adminUrl.'/seo/pages')->assertOk()
            ->assertSee('2018 Hondo Civvy headlights')->assertSee($path);
        $this->actingAs($admin)->get($adminUrl.'/seo/pages/edit?path='.urlencode($path))->assertOk()
            ->assertSee('How it looks on Google')->assertSee('2018 Hondo Civvy Headlights');
        $this->actingAs($admin)->get($adminUrl.'/seo/pages/edit?path=/parts/nothing-here')->assertNotFound();

        $this->actingAs($admin)->post($adminUrl.'/seo/pages', ['path' => $path, 'title' => 'Headlights for the 2018 <b>Hondo</b> Civvy', 'intro' => 'Our own words.'])
            ->assertRedirect()->assertSessionHas('success');
        $own = SeoPage::where('path', $path)->first();
        $this->assertSame('Headlights for the 2018 Hondo Civvy', $own->title);   // tags stripped
        $this->get($this->site.$path)->assertSee('<title>Headlights for the 2018 Hondo Civvy | ', false)->assertSee('Our own words.');

        // Emptying every box goes back to the automatic text.
        $this->actingAs($admin)->post($adminUrl.'/seo/pages', ['path' => $path]);
        $this->assertNull(SeoPage::where('path', $path)->first());

        // AI draft: filled in, never saved by itself.
        $this->app->instance(\App\Services\AI\AiClient::class, new class extends \App\Services\AI\AiClient {
            public function isConfigured(): bool { return true; }
            public function completeJson(string $system, string $prompt, int $maxTokens = 1000): array
            {
                return ['title' => '2018 Hondo Civvy Headlights', 'description' => 'Bright headlights for the 2018 Hondo Civvy.', 'heading' => '2018 Hondo Civvy Headlights', 'intro' => 'Pick the right headlights.'];
            }
        });
        $this->actingAs($admin)->postJson($adminUrl.'/seo/pages/draft', ['path' => $path])->assertOk()->assertJsonPath('heading', '2018 Hondo Civvy Headlights');
        $this->assertNull(SeoPage::where('path', $path)->first());
    }

    public function test_product_pages_link_to_their_vehicle_page(): void
    {
        $p = Product::where('title', 'LED Headlight 0')->first();

        $this->get(route('products.show', $p->slug))->assertOk()
            ->assertSee('href="'.$this->site.'/parts/hondo/civvy/2018"', false);
    }
}
