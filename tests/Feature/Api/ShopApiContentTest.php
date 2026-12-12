<?php

namespace Tests\Feature\Api;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Guide;
use App\Models\Product;
use App\Models\SellerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** App parity with the website: buying guides and the shop's brand filter. */
class ShopApiContentTest extends TestCase
{
    use RefreshDatabase;

    private function app_(): self
    {
        return $this->withHeaders(['Accept' => 'application/json', 'X-Device-Id' => 'content-test-device']);
    }

    private function product(array $extra = []): Product
    {
        $seller = User::factory()->create();
        SellerProfile::create(['user_id' => $seller->id, 'business_name' => 'Store '.Str::random(4), 'business_type' => 'llc', 'status' => 'approved', 'slug' => 's-'.Str::random(8)]);

        return Product::create(array_merge([
            'seller_id' => $seller->id,
            'category_id' => Category::firstOrCreate(['slug' => 'other-parts'], ['name' => 'Other Parts'])->id,
            'title' => 'Headlight '.Str::random(4), 'slug' => 'p-'.Str::random(10),
            'price' => 100, 'quantity' => 5, 'status' => 'active', 'condition' => 'new',
        ], $extra))->fresh();
    }

    public function test_guides_list_and_article_match_the_website(): void
    {
        Guide::create(['title' => 'How to choose brake pads', 'slug' => 'choose-brake-pads', 'excerpt' => 'Ceramic or semi-metallic?',
            'body' => '<p>Intro</p><h2>Ceramic pads</h2><p>Quiet.</p><script>alert(1)</script>', 'status' => 'published', 'published_at' => now()->subDay()]);
        Guide::create(['title' => 'Draft guide', 'slug' => 'draft-guide', 'body' => '<p>x</p>', 'status' => 'draft']);

        $this->app_()->getJson('/api/shop/v1/guides')->assertOk()->assertJsonCount(1, 'guides')->assertJsonPath('guides.0.slug', 'choose-brake-pads');
        $g = $this->app_()->getJson('/api/shop/v1/guides/choose-brake-pads')->assertOk()
            ->assertJsonPath('guide.toc.0.text', 'Ceramic pads')->json('guide');
        $this->assertStringNotContainsString('<script', $g['body_html']);
        $this->app_()->getJson('/api/shop/v1/guides/draft-guide')->assertNotFound();
    }

    public function test_shop_filters_by_brand_like_the_website(): void
    {
        $brand = Brand::create(['name' => 'Morimoto', 'slug' => 'morimoto']);
        $hit = $this->product(['brand_id' => $brand->id]);
        $this->product();

        $r = $this->app_()->getJson('/api/shop/v1/products?brand=morimoto')->assertOk();
        $this->assertSame([$hit->id], collect($r->json('products'))->pluck('id')->all());
        $r->assertJsonPath('facets.selected_brand.name', 'Morimoto')->assertJsonPath('facets.brands.0.slug', 'morimoto');
    }
}
