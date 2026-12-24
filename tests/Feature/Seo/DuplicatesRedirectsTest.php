<?php

namespace Tests\Feature\Seo;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Guide;
use App\Models\NotFoundLog;
use App\Models\Product;
use App\Models\Redirect;
use App\Models\SellerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class DuplicatesRedirectsTest extends TestCase
{
    use RefreshDatabase;

    private string $site;

    private Category $cat;

    private Brand $brand;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->site = rtrim(config('app.url'), '/');
        $this->cat = Category::create(['name' => 'Side Skirts', 'slug' => 'dr-side-skirts', 'is_active' => true]);
        $this->brand = Brand::create(['name' => 'Yofer', 'slug' => 'yofer']);
    }

    private function seller(string $name): User
    {
        $u = User::factory()->create();
        SellerProfile::create(['user_id' => $u->id, 'business_name' => $name, 'business_type' => 'llc', 'status' => 'approved', 'slug' => Str::slug($name)]);

        return $u;
    }

    private function listing(User $seller, array $attrs): Product
    {
        $p = Product::create($attrs + [
            'seller_id' => $seller->id, 'category_id' => $this->cat->id, 'brand_id' => $this->brand->id,
            'title' => 'Yofer Accord Side Skirts', 'slug' => 'skirts-'.Str::random(6), 'quantity' => 2, 'status' => 'active', 'universal_fit' => true,
            'description' => '<p>Yofer side skirts for the Accord. '.str_repeat('Easy bolt-on install with the hardware included. ', 4).'</p>',
        ]);
        $p->addMedia(UploadedFile::fake()->image('s.jpg'))->toMediaCollection('images');

        return $p;
    }

    public function test_the_same_part_from_several_sellers_is_one_page_to_google_with_an_other_sellers_box(): void
    {
        $a = $this->listing($this->seller('Alpha Parts'), ['part_number' => 'YF-AC18-SS', 'price' => 300]);
        $b = $this->listing($this->seller('Bravo Motors'), ['part_number' => 'yf ac18ss', 'price' => 280]);   // same part, cheaper → main
        $solo = $this->listing($this->seller('Charlie Co'), ['part_number' => 'OTHER-999', 'price' => 100]);

        $this->get(route('products.show', $a->slug))->assertOk()
            ->assertSee('<link rel="canonical" href="'.route('products.show', $b->slug).'">', false)
            ->assertSee('Also sold by 1 other store')->assertSee('Bravo Motors')->assertSee('$280.00');
        $this->get(route('products.show', $b->slug))->assertOk()
            ->assertSee('<link rel="canonical" href="'.route('products.show', $b->slug).'">', false)
            ->assertSee('Alpha Parts');
        $this->get(route('products.show', $solo->slug))->assertOk()->assertDontSee('Also sold by');

        $sitemap = $this->get($this->site.'/sitemaps/products-1.xml')->getContent();
        $this->assertStringContainsString($b->slug, $sitemap);
        $this->assertStringNotContainsString($a->slug, $sitemap);   // the copy isn't offered separately
        $this->assertStringContainsString($solo->slug, $sitemap);
    }

    public function test_the_free_google_shopping_feed_lists_main_complete_listings_without_ad_fees(): void
    {
        $a = $this->listing($this->seller('Alpha Parts'), ['part_number' => 'YF-AC18-SS', 'price' => 300]);
        $b = $this->listing($this->seller('Bravo Motors'), ['part_number' => 'YF-AC18-SS', 'price' => 280, 'sale_price' => 250]);
        $soon = $this->listing($this->seller('Delta Co'), ['title' => 'COMING SOON | Civic Lip Kit', 'part_number' => 'D-1', 'price' => 90, 'quantity' => 0]);
        $thin = $this->listing($this->seller('Charlie Co'), ['part_number' => 'X-1', 'price' => 50, 'description' => '<p>Short.</p>']);

        $res = $this->get($this->site.'/feeds/google-shopping.xml')->assertOk();
        $xml = $res->getContent();
        $this->assertNotFalse(simplexml_load_string($xml));
        $this->assertStringContainsString('<g:id>PM-'.$b->id.'</g:id>', $xml);           // main listing of the group
        $this->assertStringNotContainsString('<g:id>PM-'.$a->id.'</g:id>', $xml);        // its copy is left out
        $this->assertStringNotContainsString('<g:id>PM-'.$thin->id.'</g:id>', $xml);     // fails the quality gate
        $this->assertStringNotContainsString('<g:id>PM-'.$soon->id.'</g:id>', $xml);     // not for sale yet
        $this->assertStringContainsString('<g:external_seller_id>panmotive-seller-'.$b->seller->sellerProfile->id.'</g:external_seller_id>', $xml);
        $this->assertStringContainsString('<g:sale_price>250.00 USD</g:sale_price>', $xml);
        $this->assertStringContainsString('<g:brand>Yofer</g:brand>', $xml);
        $this->assertStringContainsString('utm_medium=free_listings', $xml);
        $this->assertStringNotContainsString('oa=', $xml);                                // never an Offsite Ads (paid) link
        // The seller's own shipping price, as at checkout (the site adds no "free over $75" of its own).
        $this->assertMatchesRegularExpression('#<g:shipping><g:country>US</g:country><g:price>[1-9][0-9]*\.[0-9]{2} USD</g:price></g:shipping>#', $xml);
    }

    public function test_one_store_listing_a_part_twice_is_not_grouped(): void
    {
        $s = $this->seller('Alpha Parts');
        $a = $this->listing($s, ['part_number' => 'YF-AC18-SS', 'price' => 300]);
        $this->listing($s, ['part_number' => 'YF-AC18-SS', 'price' => 290]);

        $this->get(route('products.show', $a->slug))->assertSee('<link rel="canonical" href="'.route('products.show', $a->slug).'">', false)->assertDontSee('Also sold by');
    }

    public function test_redirects_forward_old_addresses_safely(): void
    {
        Redirect::point('/old-civic-page', '/parts/dr-side-skirts');
        $this->get($this->site.'/old-civic-page?utm_source=forum')->assertStatus(301)->assertRedirect($this->site.'/parts/dr-side-skirts?utm_source=forum');
        $this->assertSame(1, Redirect::first()->hits);

        // Chains are flattened: an older address goes straight to the final page.
        Redirect::point('/older-page', '/old-civic-page');
        $this->assertSame('/parts/dr-side-skirts', Redirect::where('from_path', '/older-page')->value('to_path'));
        // When a target itself moves, everything pointing at it follows.
        Redirect::point('/parts/dr-side-skirts', '/shop');
        $this->assertSame('/shop', Redirect::where('from_path', '/old-civic-page')->value('to_path'));

        foreach ([['/a-page', '/a-page'], ['/checkout', '/shop'], ['/', '/shop'], ['https://elsewhere.com/x', '/shop'], ['/x', 'https://elsewhere.com/y']] as [$from, $to]) {
            try {
                Redirect::point($from, $to);
                $this->fail("$from → $to should be refused");
            } catch (\Illuminate\Validation\ValidationException) {
                $this->assertTrue(true);
            }
        }
        Redirect::point('/loop-a', '/loop-b');
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        Redirect::point('/loop-b', '/loop-a');
    }

    public function test_the_www_address_forwards_to_the_one_shop_address(): void
    {
        config(['app.url' => 'https://shop.test']);

        $this->get('https://www.shop.test/shop?category=lighting')
            ->assertStatus(301)->assertRedirect('https://shop.test/shop?category=lighting');
        $this->get('https://shop.test/terms')->assertOk();
    }

    public function test_not_found_visits_are_counted_and_forwarded_from_admin(): void
    {
        $this->get($this->site.'/collections/accord-side-skirts')->assertNotFound();
        $this->get($this->site.'/collections/accord-side-skirts')->assertNotFound();
        $this->get($this->site.'/wp-login.php')->assertNotFound();
        $this->assertSame(2, NotFoundLog::where('path', '/collections/accord-side-skirts')->value('hits'));
        $this->assertFalse(NotFoundLog::where('path', '/wp-login.php')->exists());   // scanner noise

        $this->listing($this->seller('Alpha Parts'), ['part_number' => 'P-1', 'price' => 10]);
        $this->listing($this->seller('Bravo Motors'), ['part_number' => 'P-2', 'price' => 10]);
        $this->seed(\Database\Seeders\AdminPermissionSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $adminUrl = 'https://admin.'.config('app.domain');

        $this->actingAs($admin)->get($adminUrl.'/seo/redirects')->assertOk()
            ->assertSee('/collections/accord-side-skirts')->assertSee('/parts/dr-side-skirts');   // suggested home
        $this->actingAs($admin)->post($adminUrl.'/seo/redirects', ['from' => '/collections/accord-side-skirts', 'to' => '/parts/dr-side-skirts', 'source' => 'suggested'])
            ->assertSessionHas('success');
        $this->assertFalse(NotFoundLog::where('path', '/collections/accord-side-skirts')->exists());
        $this->get($this->site.'/collections/accord-side-skirts')->assertRedirect($this->site.'/parts/dr-side-skirts');

        $this->actingAs($admin)->post($adminUrl.'/seo/redirects', ['from' => '/checkout', 'to' => '/shop'])->assertSessionHasErrors('from');
    }

    public function test_renaming_a_live_guide_forwards_its_old_address(): void
    {
        $this->seed(\Database\Seeders\AdminPermissionSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $adminUrl = 'https://admin.'.config('app.domain');
        $guide = Guide::create(['title' => 'Side skirt guide', 'slug' => 'side-skirt-guide', 'body' => '<p>Hi</p>', 'status' => 'published', 'published_at' => now()->subDay()]);

        $this->actingAs($admin)->patch($adminUrl.'/seo/guides/'.$guide->id, ['title' => 'Side skirt guide', 'slug' => 'how-to-fit-side-skirts', 'body' => '<p>Hi</p>', 'status' => 'published'])
            ->assertSessionHas('success');
        $this->get($this->site.'/guides/side-skirt-guide')->assertStatus(301)->assertRedirect($this->site.'/guides/how-to-fit-side-skirts');
    }
}
