<?php

namespace Tests\Feature\Performance;

use App\Models\Category;
use App\Models\Product;
use App\Models\SellerProfile;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Speed guard: a page with more product cards must not need more database queries.
 * (Each card used to fetch its own photos, options and "Fits …" line — 3–4 queries per card.)
 */
class PageQueryBudgetTest extends TestCase
{
    use RefreshDatabase;

    private Category $cat;

    private User $seller;

    private Vehicle $civic;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cat = Category::create(['name' => 'Speed Test Lamps', 'slug' => 'speed-test-lamps']);
        $this->seller = User::factory()->create();
        SellerProfile::create(['user_id' => $this->seller->id, 'business_name' => 'Parts Co', 'business_type' => 'llc', 'status' => 'approved', 'slug' => 'parts-co']);
        $mk = VehicleMake::firstOrCreate(['slug' => 'honda'], ['name' => 'Honda']);
        $md = VehicleModel::firstOrCreate(['vehicle_make_id' => $mk->id, 'slug' => 'civic'], ['name' => 'Civic']);
        $this->civic = Vehicle::create(['vehicle_make_id' => $mk->id, 'vehicle_model_id' => $md->id, 'year' => 2018]);
    }

    private function addProducts(int $n): void
    {
        for ($i = 0; $i < $n; $i++) {
            $p = Product::create([
                'seller_id' => $this->seller->id, 'category_id' => $this->cat->id,
                'title' => 'Headlight '.Str::random(6), 'slug' => 'headlight-'.Str::random(8),
                'price' => 100, 'quantity' => 5, 'status' => 'active',
            ]);
            $p->fitments()->attach($this->civic->id);
            if ($i % 2) {
                $p->variants()->create(['label' => 'Left', 'options' => ['Side' => 'Left'], 'quantity' => 2]);
            }
        }
    }

    private function queriesFor(string $url): int
    {
        Cache::flush();
        $this->get($url)->assertOk();   // warm caches the way a live site has them
        $n = 0;
        DB::listen(function () use (&$n) { $n++; });
        $this->get($url)->assertOk();

        return $n;
    }

    public function test_more_cards_do_not_mean_more_queries(): void
    {
        foreach (['/', '/shop', '/deals', '/@parts-co'] as $url) {
            $this->addProducts(4);
            $few = $this->queriesFor($url);
            $this->addProducts(8);
            $many = $this->queriesFor($url);

            $this->assertLessThanOrEqual($few + 2, $many, "{$url}: {$few} queries with fewer cards, {$many} with more — a card is querying on its own again.");
        }
    }

    public function test_cards_still_show_fitment_and_options(): void
    {
        $this->addProducts(2);
        $this->get('/shop')->assertOk()->assertSee('Fits Honda Civic')->assertSee('Options');
    }

    public function test_suspending_a_store_hides_its_listings_at_once_despite_the_cache(): void
    {
        $this->addProducts(1);
        $title = Product::first()->title;
        $this->get('/shop')->assertSee($title);

        $this->seller->sellerProfile->update(['status' => 'suspended']);
        $this->get('/shop')->assertDontSee($title);

        $this->seller->sellerProfile->update(['status' => 'approved']);
        $this->seller->update(['is_active' => false]);
        $this->get('/shop')->assertDontSee($title);
    }

    public function test_filter_counts_update_when_a_listing_changes(): void
    {
        $this->addProducts(2);
        $this->get('/shop')->assertOk();
        $c = \Livewire\Livewire::test(\App\Livewire\Storefront\ProductBrowse::class);
        $before = collect($c->viewData('categories'))->firstWhere('id', $this->cat->id)->listings_count;

        Product::first()->update(['status' => 'draft']);
        $c = \Livewire\Livewire::test(\App\Livewire\Storefront\ProductBrowse::class);
        $after = collect($c->viewData('categories'))->firstWhere('id', $this->cat->id)->listings_count;

        $this->assertSame($before - 1, $after);
    }
}
