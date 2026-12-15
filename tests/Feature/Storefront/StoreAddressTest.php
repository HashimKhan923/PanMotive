<?php

namespace Tests\Feature\Storefront;

use App\Models\SellerProfile;
use App\Models\SellerSlugRedirect;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A store's web address follows its name; old addresses forward to the new one. */
class StoreAddressTest extends TestCase
{
    use RefreshDatabase;

    private function store(string $name, ?string $slug = null): SellerProfile
    {
        return SellerProfile::create([
            'user_id' => User::factory()->create()->id, 'business_name' => $name,
            'business_type' => 'llc', 'status' => 'approved', 'slug' => $slug,
        ]);
    }

    public function test_renaming_a_store_moves_its_address_and_old_links_forward(): void
    {
        $store = $this->store('Autopro Parts Warehouse');
        $this->assertSame('autopro-parts-warehouse', $store->slug);

        $store->update(['business_name' => 'Hirev Sports']);
        $this->assertSame('hirev-sports', $store->fresh()->slug);

        $this->get('/sellers/autopro-parts-warehouse?sort=price')
            ->assertStatus(301)->assertRedirectContains('/sellers/hirev-sports?sort=price');
        $this->get('/sellers/hirev-sports')->assertOk()->assertSee('Hirev Sports');

        // The app and forms still find the store at the old address (no redirect mid-action).
        $this->getJson('/api/shop/v1/stores/autopro-parts-warehouse')->assertOk();
    }

    public function test_old_addresses_stay_reserved_and_renaming_back_reuses_the_address(): void
    {
        $a = $this->store('Brake Barn');
        $a->update(['business_name' => 'Rotor Ranch']);

        // Another store named like A's old name can't take A's old address.
        $b = $this->store('Brake Barn');
        $this->assertSame('brake-barn-2', $b->slug);
        $this->get('/sellers/brake-barn')->assertRedirectContains('/sellers/rotor-ranch');

        // A goes back to its old name: the address is live again, not a redirect.
        $a->update(['business_name' => 'Brake Barn']);
        $this->assertSame('brake-barn', $a->fresh()->slug);
        $this->assertFalse(SellerSlugRedirect::where('old_slug', 'brake-barn')->exists());
        $this->assertTrue(SellerSlugRedirect::where('old_slug', 'rotor-ranch')->exists());
    }

    public function test_small_edits_that_still_match_keep_the_address(): void
    {
        $store = $this->store('Brake Barn');
        $other = $this->store('Brake  Barn'); // same slug base -> brake-barn-2
        $other->update(['business_name' => 'Brake Barn']); // still fits "brake-barn-2"
        $this->assertSame('brake-barn-2', $other->fresh()->slug);
        $store->update(['bio' => 'Hello']);
        $this->assertSame('brake-barn', $store->fresh()->slug);
    }

    public function test_sync_command_fixes_stores_renamed_before_this_existed(): void
    {
        $store = $this->store('Hirev Sports', 'autopro-parts-warehouse');
        $this->assertSame('autopro-parts-warehouse', $store->slug);

        $this->artisan('sellers:sync-slugs', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame('autopro-parts-warehouse', $store->fresh()->slug);

        $this->artisan('sellers:sync-slugs')->assertSuccessful();
        $this->assertSame('hirev-sports', $store->fresh()->slug);
        $this->get('/sellers/autopro-parts-warehouse')->assertRedirectContains('/sellers/hirev-sports');
    }
}
