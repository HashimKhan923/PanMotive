<?php

namespace Tests\Feature\Seo;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\SellerProfile;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SeoFoundationTest extends TestCase
{
    use RefreshDatabase;

    private Category $parent;

    private Category $cat;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Facades\Storage::fake('public');
        $this->parent = Category::create(['name' => 'SEO Lighting', 'slug' => 'seo-lighting', 'is_active' => true]);
        $this->cat = Category::create(['name' => 'SEO Headlights', 'slug' => 'seo-headlights', 'parent_id' => $this->parent->id, 'is_active' => true]);
        $this->seller = User::factory()->create();
        SellerProfile::create(['user_id' => $this->seller->id, 'business_name' => 'Lamp Shop', 'business_type' => 'llc', 'status' => 'approved', 'slug' => 'lamp-shop']);
    }

    private function product(array $attrs = []): Product
    {
        $brand = Brand::firstOrCreate(['slug' => 'brightco'], ['name' => 'BrightCo']);

        $p = Product::create($attrs + [
            'seller_id' => $this->seller->id, 'category_id' => $this->cat->id, 'brand_id' => $brand->id,
            'title' => 'LED Headlight Pair', 'slug' => 'led-headlight-'.Str::random(5), 'part_number' => 'BC-100',
            'description' => '<p>Bright <strong>LED</strong> headlights by BrightCo. '.str_repeat('Plug and play, both sides included. ', 4).'</p>', 'condition' => 'new',
            'price' => 199, 'quantity' => 4, 'status' => 'active', 'universal_fit' => true,
        ]);
        // A complete listing (photo, description, fitment/universal) passes the Google quality gate.
        $p->addMedia(\Illuminate\Http\UploadedFile::fake()->image('p.jpg'))->toMediaCollection('images');

        return $p;
    }

    /** @return list<array<string, mixed>> */
    private function schemas(string $html): array
    {
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);

        return array_map(fn ($j) => json_decode($j, true), $m[1]);
    }

    private function schema(string $html, string $type): ?array
    {
        return collect($this->schemas($html))->firstWhere('@type', $type);
    }

    public function test_a_listing_page_tells_google_everything_it_needs(): void
    {
        $mk = VehicleMake::firstOrCreate(['slug' => 'honda'], ['name' => 'Honda']);
        $md = VehicleModel::firstOrCreate(['vehicle_make_id' => $mk->id, 'slug' => 'civic'], ['name' => 'Civic']);
        $p = $this->product();
        foreach ([2016, 2017, 2018] as $y) {
            $p->fitments()->attach(Vehicle::create(['vehicle_make_id' => $mk->id, 'vehicle_model_id' => $md->id, 'year' => $y])->id);
        }
        $url = route('products.show', $p->slug);

        $r = $this->get($url)->assertOk();
        $html = $r->getContent();
        $r->assertSee('<link rel="canonical" href="'.$url.'">', false)
            ->assertSee('<meta name="robots" content="index, follow', false)
            ->assertSee('<meta property="og:type" content="product">', false)
            ->assertSee('<meta property="og:title" content="2016–2018 Honda Civic LED Headlight Pair – BrightCo BC-100', false);
        $this->assertNull($r->headers->get('X-Robots-Tag'));

        $product = $this->schema($html, 'Product');
        $this->assertSame('LED Headlight Pair', $product['name']);
        $this->assertSame('BrightCo', $product['brand']['name']);
        $this->assertSame('BC-100', $product['mpn']);
        $this->assertSame('199.00', $product['offers']['price']);
        $this->assertSame('https://schema.org/InStock', $product['offers']['availability']);
        $this->assertSame('https://schema.org/NewCondition', $product['offers']['itemCondition']);
        $this->assertSame('MerchantReturnPolicy', $product['offers']['hasMerchantReturnPolicy']['@type']);
        $this->assertSame('2016–2018 Honda Civic', $product['isAccessoryOrSparePartFor'][0]['name']);
        $this->assertStringNotContainsString('<strong>', $product['description']);

        $crumbs = collect($this->schema($html, 'BreadcrumbList')['itemListElement'])->pluck('name')->all();
        $this->assertSame(['Home', 'Shop', 'SEO Lighting', 'SEO Headlights', 'LED Headlight Pair'], $crumbs);
        $this->assertSame(1, substr_count($html, 'rel="canonical"'));
    }

    public function test_shop_variations_point_google_at_the_clean_page(): void
    {
        $this->product();

        $site = rtrim(config('app.url'), '/');
        // A plain category list points Google at the category's own page.
        $this->get('/shop?category=seo-headlights')->assertOk()
            ->assertSee('<link rel="canonical" href="'.$site.'/parts/seo-headlights">', false)
            ->assertSee('content="index, follow', false)
            ->assertSee('SEO Headlights Parts for Your Vehicle', false);

        foreach (['/shop?category=seo-headlights&sort=price_asc', '/shop?q=led', '/shop?category=seo-headlights&brand=brightco', '/shop?condition=new'] as $u) {
            $this->get($u)->assertOk()->assertSee('<meta name="robots" content="noindex, follow">', false);
        }
        $this->get('/shop?category=seo-headlights&sort=price_asc')
            ->assertSee('<link rel="canonical" href="'.route('products.index', ['category' => 'seo-headlights']).'">', false);
        $this->get('/shop?brand=brightco')->assertSee('<link rel="canonical" href="'.$site.'/brands/brightco">', false)->assertSee('BrightCo Parts &amp; Accessories', false);
    }

    public function test_private_pages_and_the_portals_stay_out_of_google(): void
    {
        $this->get('/cart')->assertHeader('X-Robots-Tag', 'noindex, follow');
        $this->get('/login')->assertHeader('X-Robots-Tag', 'noindex, follow');

        $sell = 'https://sell.'.config('app.domain');
        $this->get($sell.'/robots.txt')->assertOk()->assertSee('Disallow: /'."\n", false)->assertDontSee('Sitemap:');
        $this->get($sell.'/login')->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $robots = $this->get(rtrim(config('app.url'), '/').'/robots.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')->getContent();
        $this->assertStringContainsString('Disallow: /cart', $robots);
        $this->assertStringContainsString('Disallow: /checkout', $robots);
        $this->assertStringContainsString('Sitemap: '.rtrim(config('app.url'), '/').'/sitemap.xml', $robots);
        $this->assertFalse(\App\Services\Seo\SiteHealth::blocksEveryone($robots));   // the shop itself is open
        $this->assertStringContainsString("User-agent: GPTBot\n", $robots);              // AI training robots stay out
        $this->assertTrue(\App\Services\Seo\SiteHealth::blocksEveryone("User-agent: *\nDisallow: /\n"));
        $this->assertFalse(\App\Services\Seo\SiteHealth::blocksEveryone("User-agent: GPTBot\nDisallow: /\n\nUser-agent: *\nAllow: /\n"));
    }

    public function test_the_sitemap_lists_only_pages_worth_finding(): void
    {
        $p = $this->product(['slug' => 'live-lamp']);
        $this->product(['slug' => 'live-lamp-2']);   // pages are offered to Google from 2 listings
        $this->product(['slug' => 'draft-lamp', 'status' => 'draft']);
        Category::create(['name' => 'Empty Cat', 'slug' => 'seo-empty-cat', 'is_active' => true]);

        $index = $this->get('/sitemap.xml')->assertOk()->getContent();
        foreach (['pages', 'categories', 'brands', 'sellers', 'vehicles', 'products'] as $t) {
            $this->assertStringContainsString("/sitemaps/{$t}-1.xml", $index);
        }
        $this->assertNotFalse(simplexml_load_string($index));

        $products = $this->get('/sitemaps/products-1.xml')->assertOk()->getContent();
        $this->assertStringContainsString(route('products.show', 'live-lamp'), $products);
        $this->assertStringNotContainsString('draft-lamp', $products);
        $this->assertNotFalse(simplexml_load_string($products));

        $cats = $this->get('/sitemaps/categories-1.xml')->assertOk()->getContent();
        $this->assertStringContainsString('/parts/seo-headlights', $cats);
        $this->assertStringContainsString('/parts/seo-lighting', $cats);   // parent of a category with listings
        $this->assertStringNotContainsString('seo-empty-cat', $cats);

        $this->get('/sitemaps/sellers-1.xml')->assertSee(route('sellers.show', 'lamp-shop'), false);
        $this->get('/sitemaps/brands-1.xml')->assertSee('/brands/brightco', false);
        $this->get('/sitemaps/products-9.xml')->assertNotFound();
    }

    public function test_a_removed_listing_sends_visitors_and_google_to_its_category(): void
    {
        $paused = $this->product(['status' => 'draft']);
        $gone = $this->product();
        $gone->delete();
        $this->product();   // the category still has a live listing, so it has its own page
        $target = rtrim(config('app.url'), '/').'/parts/seo-headlights';

        $this->get(route('products.show', $paused->slug))->assertRedirect($target)->assertStatus(302);
        $this->get(route('products.show', $gone->slug))->assertRedirect($target)->assertStatus(301);
    }

    public function test_home_page_says_who_panmotive_is(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertSame('Panmotive', $this->schema($html, 'Organization')['name']);
        $this->assertStringContainsString('/shop?q={search_term_string}', $this->schema($html, 'WebSite')['potentialAction']['target']['urlTemplate']);
    }

    public function test_the_owner_can_finish_seo_setup_from_admin(): void
    {
        $this->seed(\Database\Seeders\AdminPermissionSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $adminUrl = 'https://admin.'.config('app.domain');

        $this->actingAs($admin)->get($adminUrl.'/seo')->assertOk()
            ->assertSee('Connect Google Search Console')->assertSee('Sitemap is ready');

        $this->actingAs($admin)->post($adminUrl.'/seo', [
            'section' => 'google',
            'google_verification' => '<meta name="google-site-verification" content="AbC-123_xyz" />',
            'gsc_verified' => '1',
        ])->assertRedirect();

        $this->assertSame('AbC-123_xyz', config('seo.google_verification'));
        \Illuminate\Support\Facades\Cache::flush();
        $shop = rtrim(config('app.url'), '/').'/';
        $this->get($shop)->assertSee('<meta name="google-site-verification" content="AbC-123_xyz">', false);

        $this->actingAs($admin)->post($adminUrl.'/seo', ['section' => 'business', 'org_name' => 'Panmotive Inc', 'support_email' => 'help@example.com'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('Panmotive Inc', $this->schema($this->get($shop)->getContent(), 'Organization')['name']);
    }
}
