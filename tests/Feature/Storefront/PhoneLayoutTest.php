<?php

namespace Tests\Feature\Storefront;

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
}
