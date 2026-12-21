<?php

namespace Tests\Feature\Seller;

use App\Jobs\FetchProductImages;
use App\Models\Product;
use App\Models\SellerProfile;
use App\Models\ShopifyConnection;
use App\Models\User;
use App\Services\Shopify\ShopifyProductSync;
use Database\Seeders\CategorySeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Connect Shopify → import → keep in step through signed webhooks. Shopify itself is faked. */
class ShopifySyncTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'shpss_test_secret';

    private const SHOP = 'turbo-parts.myshopify.com';

    private User $seller;

    /** @var array<int, array> what the fake Shopify store currently holds, by product id */
    private array $store = [];

    /** @var list<array> options on the second page */
    private array $moreVariants = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.shopify.client_id' => 'client-123', 'services.shopify.client_secret' => self::SECRET]);
        $this->seed(RoleSeeder::class);
        $this->seed(CategorySeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->seller = User::factory()->create();
        $this->seller->assignRole('seller');
        SellerProfile::create(['user_id' => $this->seller->id, 'business_name' => 'Turbo '.uniqid(), 'business_type' => 'llc', 'status' => 'approved', 'slug' => 't-'.uniqid()]);

        Bus::fake([FetchProductImages::class]); // photo downloads are covered by their own tests
        $this->store[101] = $this->shopifyProduct(101, 'Ceramic Front Brake Pads', 'ACTIVE', [
            ['id' => 9001, 'price' => '49.99', 'compareAtPrice' => '59.99', 'qty' => 12, 'opts' => [['name' => 'Title', 'value' => 'Default Title']]],
        ], ['https://cdn.shopify.com/s/files/pads-1.jpg?v=1', 'https://cdn.shopify.com/s/files/pads-2.jpg?v=1']);
        $this->store[102] = $this->shopifyProduct(102, 'LED Tail Lights for 2015-2017 Ford F-150', 'ACTIVE', [
            ['id' => 9101, 'price' => '269.99', 'qty' => 4, 'opts' => [['name' => 'Color', 'value' => 'Smoked']], 'img' => 'https://cdn.shopify.com/s/files/tl-smoked.jpg?v=2'],
            ['id' => 9102, 'price' => '249.99', 'qty' => 6, 'opts' => [['name' => 'Color', 'value' => 'Clear']]],
        ], ['https://cdn.shopify.com/s/files/tl-1.jpg?v=2']);
        $this->store[103] = $this->shopifyProduct(103, 'Spare Oil Filter (coming soon)', 'DRAFT', [
            ['id' => 9201, 'price' => '9.99', 'qty' => 0, 'opts' => [['name' => 'Title', 'value' => 'Default Title']], 'tracked' => false],
        ], []);

        Http::fake(function (HttpRequest $r) {
            if (str_ends_with($r->url(), '/admin/oauth/access_token')) {
                return Http::response(['access_token' => 'shpat_live', 'scope' => 'read_products,read_inventory', 'expires_in' => 3600, 'refresh_token' => 'shprt_1', 'refresh_token_expires_in' => 7776000]);
            }
            $q = (string) ($r->data()['query'] ?? '');
            $vars = (array) ($r->data()['variables'] ?? []);

            return Http::response(['data' => match (true) {
                str_contains($q, 'webhookSubscriptionCreate') => ['webhookSubscriptionCreate' => ['webhookSubscription' => ['id' => 'gid://shopify/WebhookSubscription/1'], 'userErrors' => []]],
                str_contains($q, 'shop { name }') => ['shop' => ['name' => 'Turbo Parts']],
                str_contains($q, 'isGiftCard variants(first: 10)') => ['products' => ['nodes' => array_values($this->store), 'pageInfo' => ['hasNextPage' => false, 'endCursor' => null]]],
                str_contains($q, 'variants(first: 50, after') => ['product' => ['variants' => ['nodes' => $this->moreVariants, 'pageInfo' => ['hasNextPage' => false, 'endCursor' => null]]]],
                str_contains($q, 'products(first') => ['products' => ['nodes' => array_map(fn ($id) => ['id' => "gid://shopify/Product/{$id}"], array_keys($this->store)), 'pageInfo' => ['hasNextPage' => false, 'endCursor' => null]]],
                str_contains($q, 'inventoryItem(id') => ['inventoryItem' => ['variant' => ['product' => ['id' => 'gid://shopify/Product/101']]]],
                str_contains($q, 'product(id') => ['product' => $this->store[ShopifyProductSync::numericId($vars['id'])] ?? null],
                default => [],
            }]);
        });
    }

    private function shopifyProduct(int $id, string $title, string $status, array $variants, array $photos): array
    {
        return [
            'id' => "gid://shopify/Product/{$id}", 'title' => $title, 'descriptionHtml' => '<p>Great part.</p><script>alert(1)</script>',
            'vendor' => 'Bosch', 'productType' => '', 'status' => $status, 'tags' => [],
            'media' => ['nodes' => array_map(fn ($u, $i) => ['id' => "gid://shopify/MediaImage/{$id}{$i}", 'image' => ['url' => $u]], $photos, array_keys($photos))],
            'variants' => ['nodes' => array_map(fn ($v, $i) => [
                'id' => "gid://shopify/ProductVariant/{$v['id']}", 'title' => $v['opts'][0]['value'], 'sku' => "SKU-{$v['id']}",
                'price' => $v['price'], 'compareAtPrice' => $v['compareAtPrice'] ?? null, 'inventoryQuantity' => $v['qty'], 'position' => $i + 1,
                'selectedOptions' => $v['opts'], 'image' => isset($v['img']) ? ['url' => $v['img']] : null,
                'inventoryItem' => ['tracked' => $v['tracked'] ?? true, 'measurement' => ['weight' => ['unit' => 'POUNDS', 'value' => 2.5]]],
            ], $variants, array_keys($variants))],
        ];
    }

    private function connect(): ShopifyConnection
    {
        $page = $this->actingAs($this->withTwoFactor($this->seller))->get(route('seller.shopify.connect', ['shop' => 'turbo-parts']));
        $page->assertRedirect();
        $this->assertStringStartsWith('https://'.self::SHOP.'/admin/oauth/authorize?', $page->headers->get('Location'));
        parse_str(parse_url($page->headers->get('Location'), PHP_URL_QUERY), $auth);
        $this->assertSame('read_products,read_inventory', $auth['scope']);

        $q = ['code' => 'one-time', 'shop' => self::SHOP, 'state' => $auth['state'], 'timestamp' => (string) time()];
        ksort($q);
        $q['hmac'] = hash_hmac('sha256', collect($q)->map(fn ($v, $k) => "{$k}={$v}")->implode('&'), self::SECRET);

        $this->get(route('seller.shopify.callback', $q))->assertRedirect(route('seller.api.index'));

        return ShopifyConnection::where('seller_id', $this->seller->id)->firstOrFail();
    }

    private function webhook(string $topic, array $payload, ?string $secret = self::SECRET)
    {
        $body = json_encode($payload);

        return $this->call('POST', route('webhooks.shopify'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SHOPIFY_TOPIC' => $topic,
            'HTTP_X_SHOPIFY_SHOP_DOMAIN' => self::SHOP,
            'HTTP_X_SHOPIFY_WEBHOOK_ID' => uniqid('wh', true),
            'HTTP_X_SHOPIFY_HMAC_SHA256' => base64_encode(hash_hmac('sha256', $body, (string) $secret, true)),
        ], $body);
    }

    private function product(string $title): Product
    {
        return Product::withTrashed()->where('seller_id', $this->seller->id)->where('title', $title)->firstOrFail();
    }

    public function test_connecting_imports_every_product_and_subscribes_to_updates(): void
    {
        $c = $this->connect();

        $this->assertTrue($c->isConnected());
        $this->assertSame('Turbo Parts', $c->shop_name);
        $this->assertSame('shpat_live', $c->access_token);
        $this->assertNotSame('shpat_live', \DB::table('shopify_connections')->value('access_token'), 'token is encrypted at rest');
        $this->assertSame('idle', $c->sync_status);
        $this->assertSame(3, $c->links()->count());
        Http::assertSent(fn ($r) => str_contains((string) ($r->data()['query'] ?? ''), 'webhookSubscriptionCreate')
            && (json_decode($r->body(), true)['variables']['topic'] ?? null) === 'PRODUCTS_DELETE'
            && json_decode($r->body(), true)['variables']['sub']['uri'] === route('webhooks.shopify'));

        $pads = $this->product('Ceramic Front Brake Pads');
        $this->assertSame('active', $pads->status, 'Active in Shopify → live here');
        $this->assertSame('brake-pads', $pads->category->slug);
        $this->assertSame('Bosch', $pads->brand->name);
        $this->assertEquals(59.99, (float) $pads->price);
        $this->assertEquals(49.99, (float) $pads->sale_price);
        $this->assertSame(12, (int) $pads->quantity);
        $this->assertSame('SKU-9001', $pads->sku);
        $this->assertSame(0, $pads->variants()->count());
        $this->assertStringNotContainsString('<script', (string) $pads->description);
        Bus::assertDispatched(FetchProductImages::class, fn ($j) => $j->productId === $pads->id && count($j->urls) === 2);

        $lights = $this->product('LED Tail Lights for 2015-2017 Ford F-150');
        $this->assertEqualsCanonicalizing(['Color: Smoked', 'Color: Clear'], $lights->variants()->pluck('label')->all());
        $this->assertSame(10, (int) $lights->fresh()->quantity);
        $this->assertEquals(249.99, (float) $lights->price, 'cheapest option');
        Bus::assertDispatched(FetchProductImages::class, fn ($j) => $j->productId === $lights->id
            && ($j->variantPhotos['Color: Smoked'] ?? null) === 'https://cdn.shopify.com/s/files/tl-smoked.jpg?v=2');

        $draft = $this->product('Spare Oil Filter (coming soon)');
        $this->assertSame('draft', $draft->status, 'Draft in Shopify → draft here');
        $this->assertSame(ShopifyProductSync::UNTRACKED_STOCK, (int) $draft->quantity, 'stock not tracked in Shopify');
    }

    /** What a Shopify file upload left behind: photos known by address, options without Shopify's ids. */
    private function uploaded(array $fields, array $variants = []): Product
    {
        $p = Product::create($fields + ['seller_id' => $this->seller->id, 'slug' => 'up-'.uniqid(), 'price' => 10, 'quantity' => 1, 'condition' => 'new', 'status' => 'active',
            'category_id' => \App\Models\Category::where('slug', 'interior')->value('id') ?? \App\Models\Category::value('id')]);
        foreach ($variants as $v) {
            $p->variants()->create($v + ['price' => 10, 'quantity' => 1, 'is_active' => true]);
        }

        return $p;
    }

    public function test_listings_from_a_file_upload_are_taken_over_not_added_twice(): void
    {
        $pads = $this->uploaded(['title' => 'Old name for the pads', 'sku' => 'sku-9001']); // same SKU, other title
        $lights = $this->uploaded(['title' => 'LED Tail Lights for 2015-2017 Ford F-150', 'sku' => 'SKU-9101'], [
            ['label' => 'Color: Smoked', 'options' => ['Color' => 'Smoked'], 'sku' => 'SKU-9101'],
            ['label' => 'Color: Clear', 'options' => ['Color' => 'Clear'], 'sku' => null], // no SKU: matched by the choice
            ['label' => 'Color: Red', 'options' => ['Color' => 'Red'], 'sku' => 'GONE'],
        ]);
        $variantIds = $lights->variants()->pluck('id', 'label');
        $category = $pads->category_id;
        $mine = $this->uploaded(['title' => 'Only sold here', 'sku' => 'LOCAL-1']);

        // Connecting only compares. Nothing is written, and Shopify's messages wait.
        $c = $this->connect();
        $this->assertNull($c->approved_at);
        $this->assertSame('review', $c->sync_status);
        $this->assertSame(['shopify' => 3, 'matched' => 2, 'new_live' => 0, 'new_hidden' => 1, 'not_parts' => 0, 'goes_live' => 0, 'goes_hidden' => 0, 'only_here' => 1], $c->preview);
        $this->webhook('products/update', ['id' => 101])->assertOk();
        $this->artisan('shopify:sync')->assertSuccessful();
        $this->assertSame('Old name for the pads', $pads->fresh()->title);
        $this->assertSame(0, $c->links()->count());

        \Livewire\Livewire::actingAs($this->seller)->test(\App\Livewire\Seller\ApiAccess::class)
            ->assertSee('What will happen when you start')->assertDontSee('Sync all products now')
            ->call('shopifyStart')->assertSee('Sync all products now');

        $this->assertSame(4, Product::where('seller_id', $this->seller->id)->count(), '3 in Shopify + 1 only here');
        $pads->refresh();
        $this->assertSame('Ceramic Front Brake Pads', $pads->title);
        $this->assertSame($category, $pads->category_id, 'the category set here stays');
        $this->assertSame('up-', substr($pads->slug, 0, 3), 'its address stays');

        $now = $lights->variants()->get()->keyBy('label');
        $this->assertSame($variantIds['Color: Smoked'], $now['Color: Smoked']->id);
        $this->assertSame($variantIds['Color: Clear'], $now['Color: Clear']->id);
        $this->assertSame(9102, (int) $now['Color: Clear']->shopify_variant_id);
        $this->assertFalse($now['Color: Red']->is_active, 'not in Shopify');
        $this->assertSame(10, (int) $lights->fresh()->quantity);
        $this->assertSame('active', $mine->fresh()->status);

        $this->artisan('shopify:sync')->assertSuccessful();
        $this->assertSame(4, Product::where('seller_id', $this->seller->id)->count(), 'the nightly check adds nothing');
    }

    public function test_add_ons_are_left_out_free_products_stay_hidden_and_sold_out_can_keep_selling(): void
    {
        $plain = [['name' => 'Title', 'value' => 'Default Title']];
        $this->store[201] = $this->shopifyProduct(201, 'Shipping Protection', 'ACTIVE', [['id' => 9401, 'price' => '2.99', 'qty' => 5, 'opts' => $plain]], []);
        $this->store[202] = ['isGiftCard' => true] + $this->shopifyProduct(202, 'Hirev credit', 'ACTIVE', [['id' => 9402, 'price' => '25', 'qty' => 5, 'opts' => $plain]], []);
        $this->store[203] = $this->shopifyProduct(203, 'Free Sticker', 'ACTIVE', [['id' => 9403, 'price' => '0.00', 'qty' => 5, 'opts' => $plain]], []);
        $this->store[204] = $this->shopifyProduct(204, 'Made To Order Spoiler', 'ACTIVE', [['id' => 9404, 'price' => '300', 'qty' => -2, 'opts' => $plain]], []);
        $this->store[204]['variants']['nodes'][0]['inventoryPolicy'] = 'CONTINUE';
        $this->connect();

        $this->assertSame(0, Product::whereIn('title', ['Shipping Protection', 'Hirev credit'])->count());
        $this->assertSame('draft', $this->product('Free Sticker')->status);
        $this->assertSame(ShopifyProductSync::UNTRACKED_STOCK, (int) $this->product('Made To Order Spoiler')->quantity);
    }

    public function test_products_with_many_options_and_photos_come_in_whole(): void
    {
        $opts = fn (int $from, int $n) => array_map(fn ($i) => ['id' => 5000 + $i, 'price' => '20', 'qty' => 1, 'opts' => [['name' => 'Size', 'value' => "S{$i}"]]], range($from, $from + $n - 1));
        $this->store[301] = $this->shopifyProduct(301, 'Lug Nuts', 'ACTIVE', $opts(1, 50), array_map(fn ($i) => "https://cdn.shopify.com/s/files/nut-{$i}.jpg", range(1, 23)));
        $this->store[301]['variants']['pageInfo'] = ['hasNextPage' => true, 'endCursor' => 'c50'];
        $this->moreVariants = $this->shopifyProduct(301, 'Lug Nuts', 'ACTIVE', $opts(51, 7), [])['variants']['nodes'];
        $this->connect();

        $nuts = $this->product('Lug Nuts');
        $this->assertSame(57, $nuts->variants()->count());
        Bus::assertDispatched(FetchProductImages::class, fn ($j) => $j->productId === $nuts->id && count($j->urls) === 10
            && str_ends_with($j->urls[0], 'nut-1.jpg') && count($j->chained) === 2);
    }

    public function test_changes_in_shopify_update_the_same_product(): void
    {
        $this->connect();
        $lights = $this->product('LED Tail Lights for 2015-2017 Ford F-150');

        // Seller renames, reprices, drops the Clear option and sets the item to Draft.
        $p = &$this->store[102];
        $p['title'] = 'LED Tail Lights for 2015-2017 Ford F-150 (pair)';
        $p['status'] = 'DRAFT';
        $p['variants']['nodes'][0]['price'] = '199.00';
        array_pop($p['variants']['nodes']);
        unset($p);

        $this->webhook('products/update', ['id' => 102])->assertOk();

        $lights->refresh();
        $this->assertSame('LED Tail Lights for 2015-2017 Ford F-150 (pair)', $lights->title);
        $this->assertSame('draft', $lights->status);
        $this->assertEquals(199.00, (float) $lights->price);
        $this->assertSame(['Color: Smoked'], $lights->variants()->pluck('label')->all());
        $this->assertSame(4, (int) $lights->quantity);
        $this->assertSame(1, Product::where('seller_id', $this->seller->id)->where('title', 'like', 'LED Tail%')->count(), 'no duplicate');
    }

    public function test_new_and_deleted_products_in_shopify(): void
    {
        $this->connect();

        $this->store[104] = $this->shopifyProduct(104, 'Iridium Spark Plug 4 Pack', 'ACTIVE', [
            ['id' => 9301, 'price' => '39.99', 'qty' => 40, 'opts' => [['name' => 'Title', 'value' => 'Default Title']]],
        ], []);
        $this->webhook('products/create', ['id' => 104])->assertOk();
        $plugs = $this->product('Iridium Spark Plug 4 Pack');
        $this->assertSame('active', $plugs->status);
        $this->assertSame('spark-plugs', $plugs->category->slug);

        unset($this->store[101]);
        $this->webhook('products/delete', ['id' => 101])->assertOk();
        $this->assertSoftDeleted($this->product('Ceramic Front Brake Pads'));
    }

    public function test_stock_changes_in_shopify_reach_the_product(): void
    {
        $this->connect();
        $this->store[101]['variants']['nodes'][0]['inventoryQuantity'] = 3;

        $this->webhook('inventory_levels/update', ['inventory_item_id' => 555, 'available' => 3])->assertOk();

        $this->assertSame(3, (int) $this->product('Ceramic Front Brake Pads')->quantity);
    }

    public function test_unsigned_or_forged_webhooks_are_refused(): void
    {
        $this->connect();
        unset($this->store[101]);

        $this->webhook('products/delete', ['id' => 101], 'wrong-secret')->assertStatus(401);
        $this->assertNotSoftDeleted($this->product('Ceramic Front Brake Pads'));
    }

    public function test_a_forged_sign_in_callback_is_refused(): void
    {
        $this->actingAs($this->withTwoFactor($this->seller))->get(route('seller.shopify.connect', ['shop' => self::SHOP]));

        $this->get(route('seller.shopify.callback', ['code' => 'x', 'shop' => self::SHOP, 'state' => 'guess', 'hmac' => 'bad']))
            ->assertRedirect(route('seller.api.index'))->assertSessionHas('error');
        $this->assertSame(0, ShopifyConnection::count());
    }

    public function test_uninstalling_the_app_in_shopify_disconnects_but_keeps_products(): void
    {
        $this->connect();

        $this->webhook('app/uninstalled', ['id' => 1])->assertOk();

        $c = ShopifyConnection::first();
        $this->assertSame('disconnected', $c->status);
        $this->assertNull($c->access_token);
        $this->assertSame(3, Product::where('seller_id', $this->seller->id)->count());
    }

    public function test_the_api_page_shows_the_shopify_card(): void
    {
        \Livewire\Livewire::actingAs($this->withTwoFactor($this->seller))->test(\App\Livewire\Seller\ApiAccess::class)
            ->assertSee('Connect Shopify')->assertSee('your-store.myshopify.com');

        $this->connect();
        \Livewire\Livewire::actingAs($this->seller)->test(\App\Livewire\Seller\ApiAccess::class)
            ->assertSee('Turbo Parts')->assertSee('Connected')->assertSee('Sync all products now');
    }
}
