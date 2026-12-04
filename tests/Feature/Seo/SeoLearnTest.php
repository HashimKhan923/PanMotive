<?php

namespace Tests\Feature\Seo;

use App\Models\Category;
use App\Models\Guide;
use App\Models\Product;
use App\Models\SellerProfile;
use App\Models\SeoReport;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use App\Notifications\SeoMonthlyReportReady;
use App\Support\Seo\SeoSchool;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class SeoLearnTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private string $adminUrl;

    private string $site;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed(\Database\Seeders\AdminPermissionSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('super_admin');
        $this->adminUrl = 'https://admin.'.config('app.domain');
        $this->site = rtrim(config('app.url'), '/');

        $seller = User::factory()->create();
        SellerProfile::create(['user_id' => $seller->id, 'business_name' => 'Lamp Shop', 'business_type' => 'llc', 'status' => 'approved', 'slug' => 'lamp-shop']);
        $cat = Category::create(['name' => 'Tail Lights', 'slug' => 'gd-tail-lights', 'is_active' => true]);
        $make = VehicleMake::create(['name' => 'Toyoda', 'slug' => 'toyoda']);
        $model = VehicleModel::create(['vehicle_make_id' => $make->id, 'name' => 'Camri', 'slug' => 'camri']);
        $v = Vehicle::create(['vehicle_make_id' => $make->id, 'vehicle_model_id' => $model->id, 'year' => 2020]);
        foreach ([1, 2] as $i) {
            Product::create(['seller_id' => $seller->id, 'category_id' => $cat->id, 'title' => "Camri LED Tail Light $i", 'slug' => "gd-tail-$i-".Str::random(4), 'price' => 150, 'quantity' => 3, 'status' => 'active'])
                ->fitments()->attach($v->id);
        }
    }

    public function test_the_owner_writes_and_publishes_a_guide_that_shows_matching_parts(): void
    {
        $this->actingAs($this->admin)->get($this->adminUrl.'/seo/guides')->assertOk()->assertSee('Guide ideas for you')
            ->assertSee('How to choose tail lights for your Toyoda Camri');   // buying-guide idea from the biggest pages

        $body = '<h1>What to check</h1><p>Check the <strong>fitment</strong>.</p><script>alert(1)</script><h2>Step one</h2><p>Unplug.</p><h2>Step two</h2><p>Bolt on.</p><h2>Step three</h2><p>Test.</p>';
        $this->actingAs($this->admin)->post($this->adminUrl.'/seo/guides', [
            'title' => 'How to install Camri LED tail lights', 'focus_keyword' => 'camri led tail lights',
            'excerpt' => 'A simple step-by-step guide to fitting LED tail lights on the Toyoda Camri, with the parts that fit.',
            'body' => $body, 'parts_path' => '/parts/toyoda/camri/gd-tail-lights', 'status' => 'draft',
            'cover' => UploadedFile::fake()->image('cover.jpg', 1200, 630),
        ])->assertRedirect()->assertSessionHas('success');

        $guide = Guide::firstOrFail();
        $this->assertSame('how-to-install-camri-led-tail-lights', $guide->slug);
        $this->assertStringNotContainsString('<script', $guide->body);
        $this->assertStringContainsString('<h2>What to check</h2>', $guide->body);   // H1 from the editor becomes a sub-heading
        Storage::disk('public')->assertExists($guide->cover_path);

        // Drafts are not public; the admin preview works and stays out of Google.
        $this->get($this->site.'/guides/'.$guide->slug)->assertNotFound();
        $this->actingAs($this->admin)->get($this->adminUrl.'/seo/guides/'.$guide->id.'/preview')->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertSee('Camri LED Tail Light 1');

        $this->actingAs($this->admin)->patch($this->adminUrl.'/seo/guides/'.$guide->id, [
            'title' => $guide->title, 'slug' => $guide->slug, 'excerpt' => $guide->excerpt, 'focus_keyword' => $guide->focus_keyword,
            'body' => $guide->body, 'parts_path' => $guide->parts_path, 'status' => 'published',
        ])->assertSessionHas('success');
        $this->assertTrue($guide->fresh()->isPublished());

        $this->get($this->site.'/guides')->assertOk()->assertSee('How to install Camri LED tail lights');
        $this->get($this->site.'/guides/'.$guide->slug)->assertOk()
            ->assertSee('<h1', false)->assertSee('In this guide')
            ->assertSee('<h2 id="step-one">Step one</h2>', false)
            ->assertSee('"@type":"Article"', false)
            ->assertSee('content="index, follow', false)
            ->assertSee('Camri LED Tail Light 2')                   // matching parts under the guide
            ->assertDontSee('<script>alert(1)</script>', false);
        $this->assertStringContainsString('/guides/'.$guide->slug, $this->get($this->site.'/sitemaps/pages-1.xml')->getContent());
    }

    public function test_seo_school_lessons_and_progress(): void
    {
        $first = array_key_first(SeoSchool::lessons());
        $this->assertGreaterThanOrEqual(10, count(SeoSchool::lessons()));

        $this->actingAs($this->admin)->get($this->adminUrl.'/seo/school')->assertOk()->assertSee('0 of '.count(SeoSchool::lessons()).' lessons finished');
        $this->actingAs($this->admin)->get($this->adminUrl.'/seo/school/'.$first)->assertOk()->assertSee('Do this now');
        $this->actingAs($this->admin)->post($this->adminUrl.'/seo/school/'.$first)->assertRedirect();
        $this->actingAs($this->admin)->get($this->adminUrl.'/seo/school')->assertSee('1 of '.count(SeoSchool::lessons()).' lessons finished');
        $this->actingAs($this->admin)->get($this->adminUrl.'/seo/school/no-such-lesson')->assertNotFound();

        // Every lesson's "do this now" button points at a real screen.
        foreach (SeoSchool::lessons() as $l) {
            $this->assertTrue(\Illuminate\Support\Facades\Route::has($l['action'][1]), $l['action'][1]);
        }
    }

    public function test_monthly_report_is_built_saved_and_emailed_once(): void
    {
        Notification::fake();
        \App\Support\PlatformSettings::save(['seo.report_email' => 'owner@example.com'], null);

        $this->artisan('seo:monthly-report')->assertSuccessful();
        $report = SeoReport::firstOrFail();
        $this->assertSame(now()->subMonthNoOverflow()->format('Y-m'), $report->month);
        $this->assertNull($report->data['google']);                    // Google not connected
        $this->assertCount(3, $report->data['recommendations']);
        $this->assertStringContainsString('Connect Google Search Console', $report->data['recommendations'][0]);
        Notification::assertSentOnDemand(SeoMonthlyReportReady::class);

        $this->artisan('seo:monthly-report')->assertSuccessful();      // re-run: not emailed twice
        Notification::assertSentOnDemandTimes(SeoMonthlyReportReady::class, 1);

        $this->actingAs($this->admin)->get($this->adminUrl.'/seo/reports')->assertOk()->assertSee($report->data['month']);
        $this->actingAs($this->admin)->get($this->adminUrl.'/seo/reports/'.$report->month)->assertOk()->assertSee('Focus on next month');
        $this->actingAs($this->admin)->post($this->adminUrl.'/seo/reports', ['which' => 'current'])->assertRedirect();
        $this->assertSame(2, SeoReport::count());
    }
}
