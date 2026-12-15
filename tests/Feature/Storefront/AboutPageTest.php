<?php

namespace Tests\Feature\Storefront;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** /about explains Panmotive in plain words and is linked from the footer, the phone menu and the sitemap. */
class AboutPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_about_page_explains_panmotive_and_is_indexable(): void
    {
        $res = $this->get('/about')->assertOk()
            ->assertSee('About Panmotive')
            ->assertSee('We hold your payment until the part is delivered.')
            ->assertSee('Fit Guarantee')
            ->assertSee(route('seller.onboarding.start'))
            ->assertSee(route('help'));

        $this->assertStringNotContainsString('noindex', (string) $res->headers->get('X-Robots-Tag'));
    }

    public function test_about_is_linked_from_footer_phone_menu_and_sitemap(): void
    {
        $this->get(route('phone.account'))->assertSee(route('about'))->assertSee('About Panmotive');
        $this->get(route('terms'))->assertSee('>About</a>', false);
        $this->get('/sitemaps/pages-1.xml')->assertOk()->assertSee(route('about'));
    }
}
