<?php

namespace Tests\Feature\Security;

use App\Models\Category;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use App\Services\Integrations\WebhookUrlGuard;
use App\Support\Security\SafeHttp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function product(array $attrs = []): Product
    {
        return Product::create($attrs + [
            'seller_id' => User::factory()->create()->id,
            'category_id' => Category::create(['name' => 'C', 'slug' => 'c-'.Str::random(5)])->id,
            'title' => 'Part', 'slug' => 'part-'.Str::random(6), 'price' => 50, 'quantity' => 3, 'status' => 'active',
        ]);
    }

    public function test_a_script_in_a_product_title_cannot_break_out_of_the_structured_data(): void
    {
        $p = $this->product(['title' => 'Lights</script><script>alert(1)</script>']);

        $html = $this->get(route('products.show', $p->slug))->assertOk()->getContent();
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $all);
        $m = [1 => collect($all[1])->first(fn ($b) => str_contains($b, '"Product"'))];
        $this->assertNotEmpty($m[1]);
        $this->assertStringNotContainsString('<script>alert(1)', $m[1]);
        $this->assertStringNotContainsString('</script>', $m[1]);   // can't close the script tag
        $this->assertStringNotContainsString('<', (string) json_decode($m[1], true)['name']);   // tags never reach Google's data
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
    }

    public function test_photo_downloads_never_reach_private_addresses(): void
    {
        Http::fake(['*' => Http::response('img', 200)]);

        WebhookUrlGuard::$resolver = fn () => ['127.0.0.1'];
        try {
            SafeHttp::get('http://internal.example/keys');
            $this->fail('A private address was fetched');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('private', $e->getMessage());
        }
        foreach (['http://169.254.169.254/latest/meta-data', 'http://10.0.0.5/x', 'ftp://example.com/x.jpg', 'http://localhost/x'] as $bad) {
            WebhookUrlGuard::$resolver = fn () => ['8.8.8.8'];
            $this->assertNotNull(WebhookUrlGuard::problem($bad, allowHttp: true), $bad);
        }
        WebhookUrlGuard::$resolver = fn () => ['93.184.215.14'];
        $this->assertSame('img', SafeHttp::get('http://cdn.example.com/a.jpg')->body());   // public http is fine
        Http::assertSentCount(1);
    }

    public function test_every_page_gets_the_security_headers(): void
    {
        $r = $this->get('/')->assertOk();
        $csp = (string) $r->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString("base-uri 'self'", $csp);
        $this->assertStringContainsString('frame-ancestors', $csp);
        $this->assertStringContainsString('microphone=()', (string) $r->headers->get('Permissions-Policy'));
        $this->assertSame('nosniff', $r->headers->get('X-Content-Type-Options'));
    }

    public function test_the_real_visitor_ip_comes_from_cloudflare_only(): void
    {
        \Illuminate\Support\Facades\Route::get('/_ip-probe', fn () => request()->ip());

        // Through Cloudflare: the visitor's address.
        $this->withServerVariables(['REMOTE_ADDR' => '172.70.1.1'])->withHeaders(['X-Forwarded-For' => '203.0.113.7'])
            ->get('/_ip-probe')->assertSee('203.0.113.7');
        // Someone hitting the server directly with a forged header: ignored.
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.9'])->withHeaders(['X-Forwarded-For' => '1.2.3.4'])
            ->get('/_ip-probe')->assertSee('198.51.100.9')->assertDontSee('1.2.3.4');
    }

    public function test_forgot_password_does_not_reveal_who_has_an_account(): void
    {
        Notification::fake();
        User::factory()->create(['email' => 'real@example.com']);

        $msg = 'If that email has a Panmotive account, we have sent a link to reset the password.';
        Volt::test('pages.auth.forgot-password')->set('email', 'real@example.com')->call('sendPasswordResetLink')->assertHasNoErrors()->assertSee($msg);
        Volt::test('pages.auth.forgot-password')->set('email', 'nobody@example.com')->call('sendPasswordResetLink')->assertHasNoErrors()->assertSee($msg);
    }

    public function test_app_tokens_expire(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('app');
        $token->accessToken->forceFill(['created_at' => now()->subDays(91)])->save();

        $this->withHeaders(['Authorization' => 'Bearer '.$token->plainTextToken, 'Accept' => 'application/json'])
            ->getJson('/api/shop/v1/me')->assertStatus(401);
    }

    public function test_helpful_votes_count_once_per_person_even_after_clearing_cookies(): void
    {
        $p = $this->product();
        $review = Review::create(['product_id' => $p->id, 'user_id' => User::factory()->create()->id, 'rating' => 5, 'body' => 'Great', 'status' => 'published']);

        Livewire::test(\App\Livewire\Storefront\ProductReviews::class, ['product' => $p])->call('markHelpful', $review->id);
        session()->flush();   // a "new browser"
        Livewire::test(\App\Livewire\Storefront\ProductReviews::class, ['product' => $p])->call('markHelpful', $review->id);

        $this->assertSame(1, (int) $review->fresh()->helpful_count);
    }
}
