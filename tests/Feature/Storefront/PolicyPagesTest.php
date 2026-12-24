<?php

namespace Tests\Feature\Storefront;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Returns & shipping and Contact: what Google Merchant Center (and buyers) look for before trusting a shop. */
class PolicyPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_and_shipping_states_the_rules_checkout_really_uses(): void
    {
        $res = $this->get('/returns-and-shipping')->assertOk()
            ->assertSee('at least 30 days after delivery')
            ->assertSee('Up to 1 lb')->assertSee('$4.99')
            ->assertSee('Over 20 to 50 lb')->assertSee('Over 50 lb')->assertSee('$49.99')
            ->assertSee('Each seller sets their own shipping price')->assertDontSee('$75 or more')
            ->assertSee('United States only');
        $this->assertStringNotContainsString('noindex', (string) $res->headers->get('X-Robots-Tag'));
    }

    public function test_contact_page_gives_working_ways_to_reach_us(): void
    {
        $res = $this->get('/contact')->assertOk()
            ->assertSee('mailto:'.\App\Support\MailSettings::supportEmail(), false)
            ->assertSee(route('help'))->assertSee(route('returns-shipping'));
        $this->assertStringNotContainsString('noindex', (string) $res->headers->get('X-Robots-Tag'));
    }

    public function test_both_are_linked_from_footer_phone_menu_and_sitemap(): void
    {
        foreach (['returns-shipping', 'contact'] as $page) {
            $this->get(route('terms'))->assertSee('href="'.route($page).'"', false);
            $this->get(route('phone.account'))->assertSee(route($page));
            $this->get('/sitemaps/pages-1.xml')->assertOk()->assertSee(route($page));
        }
    }
}
