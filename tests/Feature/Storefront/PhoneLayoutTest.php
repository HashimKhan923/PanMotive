<?php

namespace Tests\Feature\Storefront;

use App\Models\Category;
use App\Models\Product;
use App\Models\StockAlert;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The phone layout copies the app: Home, Search and Account tab screens plus the floating tab bar. */
class PhoneLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_renders_the_app_home_and_tab_bar(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('pa-heroblock', false)
            ->assertSee('pa-tabbar', false)
            ->assertSee('Shop by category');
    }

    public function test_search_tab_lists_categories_and_redirects_queries(): void
    {
        $this->get('/search')->assertOk()->assertSee('Shop by category')->assertSee('Find by VIN');
        $this->get('/search?q=brake')->assertRedirect(route('products.index', ['q' => 'brake']));
    }

    public function test_account_tab_for_guests_and_members(): void
    {
        $this->get('/account')->assertOk()->assertSee('Sign in for the full Panmotive');

        $user = User::factory()->create(['name' => 'Rae Buyer']);
        $this->actingAs($user)->get('/account')->assertOk()->assertSee('Rae Buyer')->assertSee('Sign out');
    }

    public function test_inner_pages_get_the_back_bar_not_the_tab_bar(): void
    {
        $this->get(route('track.form'))->assertOk()->assertSee('pa-backbar', false)->assertDontSee('pa-tabbar-wrap', false);
    }
    private function product(array $overrides = []): Product
    {
        $category = Category::firstOrCreate(['slug' => 'brakes'], ['name' => 'Brakes', 'is_active' => true]);

        return Product::create(array_merge([
            'seller_id' => User::factory()->create()->id,
            'category_id' => $category->id,
            'title' => 'Phone Test Rotor',
            'slug' => 'phone-test-rotor-'.uniqid(),
            'price' => 100,
            'quantity' => 10,
            'status' => 'active',
        ], $overrides));
    }

    public function test_deals_and_shop_render_the_app_grid(): void
    {
        $this->product(['sale_price' => 80, 'title' => 'Deal Rotor']);

        $this->get('/deals')->assertOk()->assertSee('LIVE DEALS')->assertSee('data-pa-grid', false)->assertSee('Deal Rotor');
        $this->get('/shop?category=brakes')->assertOk()->assertSee('data-pa-grid', false)->assertSee('Filters')->assertSee('Deal Rotor');
    }

    public function test_cart_renders_the_app_cart(): void
    {
        $p = $this->product(['title' => 'Cart Rotor']);
        $this->postJson('/cart/add', ['product_id' => $p->id, 'quantity' => 2])->assertOk()->assertJson(['count' => 2]);

        $this->get('/cart')->assertOk()->assertSee('Estimated total')->assertSee('Save for later')->assertSee('Cart Rotor');
    }

    public function test_product_page_renders_the_app_screen_and_stock_alert_toggles(): void
    {
        $p = $this->product(['title' => 'Sold Out Rotor', 'quantity' => 0]);

        $this->get(route('products.show', $p->slug))->assertOk()->assertSee('pa-buybar', false)->assertSee('Does it fit your vehicle?');

        $this->postJson("/products/{$p->id}/stock-alert")->assertUnauthorized();
        $user = User::factory()->create();
        $this->actingAs($user)->postJson("/products/{$p->id}/stock-alert")->assertOk()->assertJson(['stock_alert' => true]);
        $this->assertTrue(StockAlert::where('user_id', $user->id)->where('product_id', $p->id)->exists());
        $this->actingAs($user)->postJson("/products/{$p->id}/stock-alert")->assertOk()->assertJson(['stock_alert' => false]);
    }
}
