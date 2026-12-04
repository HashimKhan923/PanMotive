<?php

namespace Tests\Feature\Security;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class CodeHardeningDecemberTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_description_that_skipped_cleaning_is_still_made_safe_on_the_product_page(): void
    {
        $p = Product::create([
            'seller_id' => User::factory()->create()->id,
            'category_id' => Category::create(['name' => 'C', 'slug' => 'c-'.Str::random(5)])->id,
            'title' => 'Part', 'slug' => 'part-'.Str::random(6), 'price' => 50, 'quantity' => 3, 'status' => 'active',
        ]);
        // Written straight to the database, bypassing every save-time cleaner.
        $p->forceFill(['description' => '<p>Good <strong>part</strong></p><img src=x onerror="alert(1)"><a href="javascript:alert(2)">x</a><script>alert(3)</script>'])->saveQuietly();

        $html = $this->get(route('products.show', $p->slug))->assertOk()->getContent();
        $this->assertStringContainsString('<strong>part</strong>', $html);
        $this->assertStringNotContainsString('onerror="alert(1)"', $html);
        $this->assertStringNotContainsString('javascript:alert(2)', $html);
        $this->assertStringNotContainsString('<script>alert(3)</script>', $html);
    }

    public function test_the_description_editor_never_prints_stored_html_raw(): void
    {
        $html = $this->blade('<x-ui.rich-editor wire-model="description" :value="$v" />', ['v' => '<img src=x onerror=alert(1)>'])->__toString();
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('value="&lt;img src=x onerror=alert(1)&gt;"', $html);
    }

    public function test_a_seller_cannot_swap_the_customer_on_the_customer_page(): void
    {
        $component = new \App\Livewire\Seller\CustomerProfile();
        $prop = new \ReflectionProperty($component, 'buyerId');
        $this->assertNotEmpty($prop->getAttributes(\Livewire\Attributes\Locked::class));

        foreach ([[\App\Livewire\Seller\CampaignDesigner::class, 'campaignId'], [\App\Livewire\Seller\CampaignReport::class, 'campaignId'], [\App\Livewire\Storefront\FollowStore::class, 'sellerId']] as [$class, $name]) {
            $this->assertNotEmpty((new \ReflectionProperty($class, $name))->getAttributes(\Livewire\Attributes\Locked::class), "$class::$name");
        }
    }

    public function test_new_passwords_need_letters_and_numbers(): void
    {
        $v = validator(['p' => 'password'], ['p' => \Illuminate\Validation\Rules\Password::defaults()]);
        $this->assertTrue($v->fails());
        $v = validator(['p' => 'gearbox42'], ['p' => \Illuminate\Validation\Rules\Password::defaults()]);
        $this->assertFalse($v->fails());
    }

    public function test_https_only_header_in_production(): void
    {
        $this->app['env'] = 'production';
        $r = $this->get('https://'.parse_url(config('app.url'), PHP_URL_HOST).'/');
        $this->assertStringContainsString('max-age=', (string) $r->headers->get('Strict-Transport-Security'));
    }
}
