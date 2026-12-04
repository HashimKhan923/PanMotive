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
use App\Notifications\AccountNotice;
use App\Support\Seo\ListingSeo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class ListingSeoTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private Category $cat;

    private Vehicle $civic;

    private const DESC = '<p>Plug-and-play LED headlight assembly with sequential turn signal. Includes both sides, wiring harness and mounting hardware. Made by BrightCo, DOT approved.</p>';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seller = User::factory()->create();
        SellerProfile::create(['user_id' => $this->seller->id, 'business_name' => 'Lamp Shop', 'business_type' => 'llc', 'status' => 'approved', 'slug' => 'lamp-shop']);
        $root = Category::firstOrCreate(['slug' => 'lighting'], ['name' => 'Lighting', 'is_active' => true]);
        $this->cat = Category::create(['name' => 'LS Headlights', 'slug' => 'ls-headlights', 'parent_id' => $root->id, 'is_active' => true]);
        $mk = VehicleMake::firstOrCreate(['slug' => 'honda'], ['name' => 'Honda']);
        $md = VehicleModel::firstOrCreate(['vehicle_make_id' => $mk->id, 'slug' => 'civic'], ['name' => 'Civic']);
        $this->civic = Vehicle::create(['vehicle_make_id' => $mk->id, 'vehicle_model_id' => $md->id, 'year' => 2018]);
    }

    private function listing(array $attrs = [], bool $photo = true, bool $fits = true): Product
    {
        $p = Product::create($attrs + [
            'seller_id' => $this->seller->id, 'category_id' => $this->cat->id,
            'brand_id' => Brand::firstOrCreate(['slug' => 'brightco'], ['name' => 'BrightCo'])->id,
            'title' => 'LED Headlights', 'slug' => 'led-'.Str::random(6), 'part_number' => 'BC-100',
            'description' => self::DESC, 'price' => 199, 'quantity' => 3, 'status' => 'active',
        ]);
        if ($photo) {
            $p->addMedia(UploadedFile::fake()->image('a.jpg', 400, 400))->toMediaCollection('images');
        }
        if ($fits) {
            $p->fitments()->attach($this->civic->id);
        }

        return $p->fresh();
    }

    public function test_google_gets_a_clean_title_and_description_built_from_the_facts(): void
    {
        $p = $this->listing(['title' => 'LED HEADLIGHTS SEQUENTIAL!!! FREE SHIPPING BEST PRICE']);

        $title = ListingSeo::title($p);
        $this->assertSame('2018 Honda Civic LED Headlights Sequential – BrightCo BC-100', $title);
        $this->assertStringNotContainsStringIgnoringCase('free shipping', $title);

        $desc = ListingSeo::description($p);
        $this->assertStringStartsWith('Fits 2018 Honda Civic. Plug-and-play LED headlight assembly', $desc);
        $this->assertStringContainsString('New · $199.00', $desc);
        $this->assertLessThanOrEqual(160, mb_strlen($desc));

        $html = $this->get(route('products.show', $p->slug))->assertOk()->getContent();
        $this->assertStringContainsString('<title>2018 Honda Civic LED Headlights Sequential – BrightCo BC-100 | Panmotive</title>', $html);
        $this->assertStringContainsString('alt="LED Headlights Sequential for 2018 Honda Civic"', $html);
        $this->assertStringContainsString('content="index, follow', $html);
    }

    public function test_a_brand_field_the_listing_never_mentions_is_not_shown_to_google(): void
    {
        // Imports often put a supplier's contact name in the brand field.
        $p = $this->listing(['brand_id' => Brand::create(['name' => 'JEFF', 'slug' => 'jeff'])->id]);

        $this->assertNull(ListingSeo::publicBrand($p));
        $this->assertStringNotContainsString('JEFF', ListingSeo::title($p));
        $this->assertArrayNotHasKey('brand', \App\Support\Seo\ProductSchema::for($p->load('fitments.make', 'fitments.model')));
    }

    public function test_the_sellers_own_store_name_counts_as_a_house_brand(): void
    {
        $p = $this->listing(['brand_id' => Brand::create(['name' => 'LAMP SHOP', 'slug' => 'lamp-shop-brand'])->id]);

        $this->assertSame('Lamp Shop', ListingSeo::publicBrand($p));
    }

    public function test_an_open_box_listing_is_labelled_and_told_to_google_as_used(): void
    {
        $p = $this->listing(['condition' => 'open_box']);

        $this->assertSame('Open box', $p->conditionLabel());
        $this->assertStringContainsString('Open box', ListingSeo::description($p));
        $this->assertSame('https://schema.org/UsedCondition', \App\Support\Seo\ProductSchema::for($p->load('fitments.make', 'fitments.model'))['offers']['itemCondition']);
        $this->get(config('app.url').'/shop?condition=open_box')->assertOk()->assertSee('Open box');
        $this->assertTrue(Product::mentionsOpenBox('HRS Camry Tail Lights - OPEN BOX'));
        $this->assertFalse(Product::mentionsOpenBox('Opened boxes of bulbs'));
    }

    public function test_shouting_and_small_print_never_become_the_google_snippet(): void
    {
        $p = $this->listing(['description' => '<p>AS-IS NO WARRANTY - NO RETURNS. Bright sequential LED tail lights that plug straight into the factory harness with no cutting needed at all.</p>']);
        $desc = ListingSeo::description($p);

        $this->assertStringNotContainsString('AS-IS', $desc);
        $this->assertStringContainsString('Bright sequential LED tail lights that plug straight into the factory harness', $desc);
        $this->assertDoesNotMatchRegularExpression('/\s\S{1,2}\.\s/', $desc);   // never cut mid-word
    }

    public function test_a_seller_written_title_that_already_names_things_is_left_alone(): void
    {
        $p = $this->listing(['title' => '2018 Honda Civic LED Headlights BrightCo BC-100']);
        $this->assertSame('2018 Honda Civic LED Headlights BrightCo BC-100', ListingSeo::title($p));
    }

    public function test_incomplete_listings_still_sell_but_stay_out_of_google(): void
    {
        $noPhoto = $this->listing(['slug' => 'no-photo-lamp'], photo: false);
        $short = $this->listing(['slug' => 'short-lamp', 'description' => 'Bright.']);
        $noFit = $this->listing(['slug' => 'no-fit-lamp'], fits: false);
        $universal = $this->listing(['slug' => 'universal-lamp', 'universal_fit' => true], fits: false);
        $good = $this->listing(['slug' => 'good-lamp']);

        $this->assertSame(['photo'], array_keys(ListingSeo::issues($noPhoto)));
        $this->assertSame(['description'], array_keys(ListingSeo::issues($short)));
        $this->assertSame(['fitment'], array_keys(ListingSeo::issues($noFit)));
        $this->assertSame([], ListingSeo::issues($universal));

        $this->get(route('products.show', 'short-lamp'))->assertOk()->assertSee('<meta name="robots" content="noindex, follow">', false);
        $this->get(route('products.show', 'good-lamp'))->assertOk()->assertSee('content="index, follow', false);

        $sitemap = $this->get('/sitemaps/products-1.xml')->assertOk()->getContent();
        foreach (['good-lamp', 'universal-lamp'] as $in) {
            $this->assertStringContainsString($in, $sitemap);
        }
        foreach (['no-photo-lamp', 'short-lamp', 'no-fit-lamp'] as $out) {
            $this->assertStringNotContainsString($out, $sitemap);
        }

        $this->assertEqualsCanonicalizing([$noPhoto->id, $short->id, $noFit->id], array_keys(ListingSeo::hidden($this->seller->id)));
    }

    public function test_wheels_tools_and_titles_saying_universal_need_no_fitment(): void
    {
        $wheels = Category::firstOrCreate(['slug' => 'wheels-tires'], ['name' => 'Wheels & Tires', 'is_active' => true]);
        $rims = Category::create(['name' => 'LS Wheels', 'slug' => 'ls-wheels', 'parent_id' => $wheels->id, 'is_active' => true]);

        $this->assertSame([], ListingSeo::issues($this->listing(['category_id' => $rims->id, 'title' => 'Forged Wheels 18x9.5'], fits: false)));
        $this->assertSame([], ListingSeo::issues($this->listing(['title' => 'Sun Visor Extender - Universal'], fits: false)));
    }

    public function test_sellers_see_what_to_fix_and_can_mark_a_part_universal(): void
    {
        $p = $this->listing(['slug' => 'no-fit-lamp'], fits: false);
        $this->actingAs($this->seller);

        Livewire::test(\App\Livewire\Seller\ProductList::class)
            ->assertSee("isn't shown on Google yet")->assertSee('Not on Google')
            ->set('google', 'hidden')->assertSee($p->title);

        Livewire::test(\App\Livewire\Seller\ProductForm::class, ['product' => $p])
            ->assertSee('Not on Google yet')->assertSee('Add the vehicles it fits')
            ->set('universal_fit', true)->call('submit');

        $this->assertTrue($p->fresh()->universal_fit);
        $this->assertSame([], ListingSeo::hidden($this->seller->id));
    }

    public function test_the_owner_sees_the_report_and_can_remind_a_store_once_a_week(): void
    {
        Notification::fake();
        $this->listing(['title' => 'BEST PRICE LED HEADLIGHTS FREE SHIPPING!!!'], photo: false);
        $this->seed(\Database\Seeders\AdminPermissionSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $adminUrl = 'https://admin.'.config('app.domain');

        $this->actingAs($admin)->get($adminUrl.'/seo/listings')->assertOk()
            ->assertSee('Waiting for the seller')->assertSee('No photo')->assertSee('Lamp Shop')
            ->assertSee('Titles worth a look')->assertSee('>LED Headlights<', false);

        $profile = $this->seller->sellerProfile;
        $this->actingAs($admin)->post($adminUrl."/seo/listings/{$profile->slug}/remind")->assertRedirect()->assertSessionHas('success');
        Notification::assertSentTo($this->seller, AccountNotice::class, fn ($n) => str_contains($n->subject, "aren't on Google"));

        $this->actingAs($admin)->post($adminUrl."/seo/listings/{$profile->slug}/remind")->assertSessionHas('error');
        Notification::assertSentToTimes($this->seller, AccountNotice::class, 1);
    }
}
