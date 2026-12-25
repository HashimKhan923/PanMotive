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

    /** what the seller allowed */
    private string $scope = 'read_products,write_inventory';

    /** @var list<array> stock changes the fake store received */
    private array $adjusted = [];

    /** @var array{code:string, message:string}|null */
    private ?array $adjustError = null;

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
                return Http::response(['access_token' => 'shpat_live', 'scope' => $this->scope, 'expires_in' => 3600, 'refresh_token' => 'shprt_1', 'refresh_token_expires_in' => 7776000]);
            }
            $q = (string) ($r->data()['query'] ?? '');
            $vars = (array) ($r->data()['variables'] ?? []);

            return Http::response(['data' => match (true) {
                str_contains($q, 'inventoryAdjustQuantities') => ['inventoryAdjustQuantities' => $this->adjust($vars)],
                str_contains($q, 'productVariant(id') => ['productVariant' => ['inventoryItem' => $this->stockOf(ShopifyProductSync::numericId($vars['id']))]],
                str_contains($q, 'product(id') && str_contains($q, 'inventoryLevels') => ['product' => ['variants' => ['nodes' => [['inventoryItem' => $this->stockOf(null, ShopifyProductSync::numericId($vars['id']))]]]]],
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

    /** The fake store's stock for one option: all of it at location 1, and location 2 always empty. */
    private function stockOf(?int $variantId, ?int $productId = null): ?array
    {
        foreach ($this->store as $pid => $p) {
            foreach ($p['variants']['nodes'] as $v) {
                $vid = ShopifyProductSync::numericId($v['id']);
                if ($vid === $variantId || $pid === $productId) {
                    $level = fn ($loc, $n) => ['isActive' => true, 'location' => ['id' => "gid://shopify/Location/{$loc}"], 'quantities' => [['quantity' => $n]]];

                    return ['id' => "gid://shopify/InventoryItem/{$vid}", 'tracked' => $v['inventoryItem']['tracked'],
                        'inventoryLevels' => ['nodes' => [$level(2, 0), $level(1, $v['inventoryQuantity'])]]];
                }
            }
        }

        return null;
    }

    private function adjust(array $vars): array
    {
        if ($this->adjustError) {
            return ['inventoryAdjustmentGroup' => null, 'userErrors' => [$this->adjustError]];
        }
        if (! isset($this->adjusted[$vars['key']])) { // the same key twice changes nothing
            $this->adjusted[$vars['key']] = $vars['input'];
            foreach ($vars['input']['changes'] as $ch) {
                foreach ($this->store as &$p) {
                    foreach ($p['variants']['nodes'] as &$v) {
                        if (ShopifyProductSync::numericId($v['id']) === ShopifyProductSync::numericId($ch['inventoryItemId'])) {
                            $v['inventoryQuantity'] += $ch['delta'];
                        }
                    }
                    unset($v);
                }
                unset($p);
            }
        }

        return ['inventoryAdjustmentGroup' => ['id' => 'gid://shopify/InventoryAdjustmentGroup/1'], 'userErrors' => []];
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
        $this->assertSame('read_products,read_inventory,write_inventory', $auth['scope']);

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

    public function test_keep_my_own_weights_stops_shopify_changing_weights(): void
    {
        $c = $this->connect();
        $pads = $this->product('Ceramic Front Brake Pads');
        $lights = $this->product('LED Tail Lights for 2015-2017 Ford F-150');
        $this->assertEquals(2.5, (float) $pads->weight_lbs, 'weights come from Shopify by default');

        $lw = \Livewire\Livewire::actingAs($this->seller)->test(\App\Livewire\Seller\ApiAccess::class)
            ->assertSee('Keep my own weights on Panmotive: Off')
            ->call('shopifyKeepWeights', true)
            ->assertSee('Keep my own weights on Panmotive: On');
        $this->assertTrue($c->fresh()->keep_own_weights);

        // Real weights set here; Shopify keeps its heavy (international) weights and changes the title.
        $pads->update(['weight_lbs' => 1.2]);
        $lights->update(['weight_lbs' => 15]);
        $lights->variants()->update(['weight_lbs' => 15]);
        foreach ([101, 102] as $id) {
            foreach ($this->store[$id]['variants']['nodes'] as &$v) {
                $v['inventoryItem']['measurement']['weight']['value'] = 50;
            }
            unset($v);
            $this->store[$id]['title'] .= ' (new)';
        }
        $this->webhook('products/update', ['id' => 101])->assertOk();
        $this->webhook('products/update', ['id' => 102])->assertOk();

        $this->assertSame('Ceramic Front Brake Pads (new)', $pads->fresh()->title, 'everything else still follows Shopify');
        $this->assertEquals(1.2, (float) $pads->fresh()->weight_lbs);
        $this->assertEquals(15, (float) $lights->fresh()->weight_lbs);
        $this->assertSame([15.0, 15.0], $lights->variants()->pluck('weight_lbs')->map(fn ($w) => (float) $w)->all());

        // A brand-new Shopify product starts with Shopify's weight.
        $this->store[104] = $this->shopifyProduct(104, 'Carbon Hood', 'ACTIVE', [
            ['id' => 9301, 'price' => '899.00', 'qty' => 1, 'opts' => [['name' => 'Title', 'value' => 'Default Title']]],
        ], []);
        $this->webhook('products/create', ['id' => 104])->assertOk();
        $this->assertEquals(2.5, (float) $this->product('Carbon Hood')->weight_lbs);

        // Turning it off copies Shopify's weights back.
        $lw->call('shopifyKeepWeights', false);
        $this->assertFalse($c->fresh()->keep_own_weights);
        $this->assertEquals(50, (float) $pads->fresh()->weight_lbs);
        $this->assertEquals(50, (float) $lights->fresh()->weight_lbs);
    }

    public function test_spreadsheet_warns_when_shopify_would_replace_weights(): void
    {
        $c = $this->connect();
        \Livewire\Livewire::actingAs($this->seller)->test(\App\Livewire\Seller\BulkUpdate::class)
            ->assertSee('weights you change here are replaced at the next sync');
        $c->update(['keep_own_weights' => true]);
        \Livewire\Livewire::actingAs($this->seller)->test(\App\Livewire\Seller\BulkUpdate::class)
            ->assertDontSee('weights you change here are replaced at the next sync');
    }

    public function test_the_api_page_shows_the_shopify_card(): void
    {
        \Livewire\Livewire::actingAs($this->withTwoFactor($this->seller))->test(\App\Livewire\Seller\ApiAccess::class)
            ->assertSee('Connect Shopify')->assertSee('your-store.myshopify.com');

        $this->connect();
        \Livewire\Livewire::actingAs($this->seller)->test(\App\Livewire\Seller\ApiAccess::class)
            ->assertSee('Turbo Parts')->assertSee('Connected')->assertSee('Sync all products now');
    }

    /* ------------------------- Panmotive → Shopify ------------------------- */

    /** An order as checkout leaves it: placed, stock taken, not paid yet. */
    private function order(Product $p, int $qty = 1, ?string $option = null): \App\Models\Order
    {
        $buyer = User::factory()->create();
        $order = \App\Models\Order::create(['order_number' => 'PM-T'.random_int(1000, 999999), 'buyer_id' => $buyer->id, 'status' => 'placed',
            'subtotal' => 50, 'shipping_total' => 0, 'discount_total' => 0, 'credits_used' => 0, 'total' => 50, 'currency' => 'USD', 'shipping_address' => ['name' => 'A'], 'billing_address' => ['name' => 'A']]);
        $variant = $option ? $p->variants()->where('label', $option)->firstOrFail() : null;
        $order->items()->create(['seller_id' => $p->seller_id, 'product_id' => $p->id, 'product_variant_id' => $variant?->id, 'product_title' => $p->title,
            'variant_label' => $option, 'quantity' => $qty, 'unit_price' => 50, 'line_total' => 50 * $qty, 'commission_rate' => 10,
            'platform_fee_amount' => 5, 'seller_payout_amount' => 45, 'status' => 'placed']);
        app(\App\Services\Orders\OrderStockService::class)->commit($order);

        return $order->fresh('items');
    }

    private function pay(\App\Models\Order $order): void
    {
        $order->update(['status' => 'paid']);
        $order->items()->update(['status' => 'paid']);
        app(\App\Services\Orders\OrderPaidNotifier::class)->notify($order->fresh());
    }

    private function shopifyStock(int $productId, int $i = 0): int
    {
        return $this->store[$productId]['variants']['nodes'][$i]['inventoryQuantity'];
    }

    public function test_a_paid_sale_here_lowers_the_stock_in_shopify_once(): void
    {
        $this->connect();
        $pads = $this->product('Ceramic Front Brake Pads');
        $order = $this->order($pads, 2);
        $this->assertSame(12, $this->shopifyStock(101), 'not paid yet: Shopify keeps selling it');

        $this->pay($order);
        $this->pay($order); // a payment can be reported twice

        $this->assertSame(10, $this->shopifyStock(101));
        $this->assertCount(1, $this->adjusted);
        $sent = array_values($this->adjusted)[0];
        $this->assertSame('available', $sent['name']);
        $this->assertSame("gid://panmotive/Order/{$order->order_number}", $sent['referenceDocumentUri']);
        $this->assertSame([['delta' => -2, 'inventoryItemId' => 'gid://shopify/InventoryItem/9001', 'locationId' => 'gid://shopify/Location/1', 'changeFromQuantity' => null]], $sent['changes']);

        // Shopify tells us about the change we made: the count stays right on both sides.
        $this->webhook('products/update', ['id' => 101])->assertOk();
        $this->assertSame(10, (int) $pads->fresh()->quantity);
        $this->assertCount(1, $this->adjusted, 'a sync never sends stock back');
    }

    public function test_the_right_option_is_lowered_and_a_cancellation_puts_it_back(): void
    {
        $this->connect();
        $lights = $this->product('LED Tail Lights for 2015-2017 Ford F-150');
        $order = $this->order($lights, 4, 'Color: Smoked');
        $this->pay($order);
        $this->assertSame([0, 6], [$this->shopifyStock(102, 0), $this->shopifyStock(102, 1)]);

        $item = $order->items()->first();
        app(\App\Services\Orders\OrderStockService::class)->release($item, 'cancelled');
        app(\App\Services\Orders\OrderStockService::class)->release($item->fresh(), 'cancelled again');

        $this->assertSame([4, 6], [$this->shopifyStock(102, 0), $this->shopifyStock(102, 1)]);
        $this->assertSame(10, (int) $lights->fresh()->quantity);
    }

    public function test_an_unpaid_order_keeps_its_units_here_and_never_touches_shopify(): void
    {
        $this->connect();
        $pads = $this->product('Ceramic Front Brake Pads');
        $order = $this->order($pads, 1);

        // Shopify sells 11 of the 12 meanwhile: the last one belongs to the order here.
        $this->store[101]['variants']['nodes'][0]['inventoryQuantity'] = 1;
        $this->webhook('products/update', ['id' => 101])->assertOk();
        $this->assertSame(0, (int) $pads->fresh()->quantity);

        app(\App\Services\Orders\OrderStockService::class)->releaseOrder($order, 'not paid in time');
        $this->assertSame(1, (int) $pads->fresh()->quantity);
        $this->artisan('shopify:push-stock')->assertSuccessful();
        $this->assertSame([], $this->adjusted);
        $this->assertSame(1, $this->shopifyStock(101));
    }

    public function test_when_shopify_is_down_the_change_waits_and_is_sent_later(): void
    {
        $this->connect();
        $pads = $this->product('Ceramic Front Brake Pads');
        $this->adjustError = ['code' => 'SERVICE_UNAVAILABLE', 'message' => 'Try again later.'];
        $this->pay($this->order($pads, 1));
        $this->assertSame(12, $this->shopifyStock(101));

        // An update from Shopify in between must not bring the sold unit back.
        $this->store[101]['title'] = 'Ceramic Front Brake Pads Set';
        $this->webhook('products/update', ['id' => 101])->assertOk();
        $this->assertSame(11, (int) $pads->fresh()->quantity);

        $this->adjustError = null;
        $this->artisan('shopify:push-stock')->assertSuccessful();
        $this->assertSame(11, $this->shopifyStock(101));
        $this->artisan('shopify:push-stock')->assertSuccessful();
        $this->assertSame(11, $this->shopifyStock(101), 'sent once');
    }

    public function test_a_refused_change_tells_the_seller_what_to_do(): void
    {
        $this->connect();
        $this->adjustError = ['code' => 'NON_MUTABLE_INVENTORY_ITEM', 'message' => 'Bundles cannot be adjusted.'];
        $order = $this->order($this->product('Ceramic Front Brake Pads'), 1);
        $this->pay($order);

        $this->assertStringContainsString("Order {$order->order_number}", (string) ShopifyConnection::first()->last_error);
        $this->assertStringContainsString('lower it by 1', (string) ShopifyConnection::first()->last_error);
        // It never went out, so cancelling must not add stock in Shopify.
        $this->adjustError = null;
        app(\App\Services\Orders\OrderStockService::class)->release($order->items()->first(), 'cancelled');
        $this->assertSame(12, $this->shopifyStock(101));
    }

    public function test_uncounted_items_and_read_only_stores_are_left_alone(): void
    {
        $this->connect();
        $this->pay($this->order($this->product('Spare Oil Filter (coming soon)'), 1));
        $this->assertSame([], $this->adjusted, 'Shopify does not count this item');

        ShopifyConnection::first()->update(['scopes' => 'read_products,read_inventory']);
        $this->pay($this->order($this->product('Ceramic Front Brake Pads'), 1));
        $this->assertSame([], $this->adjusted);
        $this->assertSame(1, \App\Models\ShopifyStockPush::count(), 'nothing is queued up without permission');
        \Livewire\Livewire::actingAs($this->withTwoFactor($this->seller))->test(\App\Livewire\Seller\ApiAccess::class)->assertSee('Allow stock updates');

        // Allowing it (the same sign-in again) turns it on.
        $this->connect();
        \Livewire\Livewire::actingAs($this->seller)->test(\App\Livewire\Seller\ApiAccess::class)
            ->assertDontSee('Allow stock updates')->assertSee('Panmotive sales lower your Shopify stock: On');
    }

    public function test_a_test_card_order_never_lowers_a_real_shopify_store(): void
    {
        $this->connect();
        config(['services.stripe.secret' => 'sk_test_123']);
        $pads = $this->product('Ceramic Front Brake Pads');
        $this->pay($this->order($pads, 1));
        $this->assertSame(12, $this->shopifyStock(101));

        // The site owner can still try it.
        $order = $this->order($pads, 0);
        $order->buyer->assignRole('super_admin');
        $order->items()->update(['quantity' => 1, 'stock_committed_at' => null]);
        app(\App\Services\Orders\OrderStockService::class)->commit($order->fresh());
        $this->pay($order);
        $this->assertSame(11, $this->shopifyStock(101));
    }
}
