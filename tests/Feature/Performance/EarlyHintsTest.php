<?php

namespace Tests\Feature\Performance;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EarlyHintsTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_announce_their_css_and_js_so_cloudflare_can_send_early_hints(): void
    {
        if (! is_file(public_path('build/manifest.json'))) {
            $this->markTestSkipped('No built assets in this checkout.');
        }
        $link = (string) $this->get('/')->assertOk()->headers->get('Link');
        $this->assertStringContainsString('rel="preload"', $link);
        $this->assertMatchesRegularExpression('#/build/assets/app-[^>]+\.css>#', $link);
    }
}
