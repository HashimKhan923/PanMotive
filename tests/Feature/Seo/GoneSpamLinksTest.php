<?php

namespace Tests\Feature\Seo;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Links the old hacked server showed Google (before the 2026-12-11 rebuild) now answer "410 Gone". */
class GoneSpamLinksTest extends TestCase
{
    use RefreshDatabase;

    public function test_old_spam_links_are_gone_and_real_pages_are_not(): void
    {
        foreach (['/?go=mpo303', '/?go=ratu303&x=1', '/?a=1&go=angka-keluar', '/?sitemap.xml', '/parts?go=slot'] as $url) {
            $this->get($url)->assertStatus(410)->assertHeader('X-Robots-Tag', 'noindex')->assertSee('This page is gone.');
        }
        $this->get('/sitemap.xml')->assertOk();
        $this->get('/robots.txt')->assertOk();
        $this->get('/?utm_source=google')->assertOk();
        $this->get('/?gopher=1')->assertOk();
    }
}
