<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Seeders\AdminPermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Signing in to the seller portal or admin console must be a full page load. An in-page (SPA) jump
 * from the sign-in page into the portal left the sidebar frozen with the loading bar stuck.
 */
class PortalLoginRedirectTest extends TestCase
{
    use RefreshDatabase;

    private function login(User $user)
    {
        return Volt::test('pages.auth.login')
            ->set('form.email', $user->email)->set('form.password', 'password')
            ->call('login');
    }

    public function test_going_into_the_seller_portal_is_a_full_page_load(): void
    {
        $seller = User::factory()->create();
        session(['url.intended' => 'http://sell.'.config('app.domain').'/orders']);

        $c = $this->login($seller)->assertHasNoErrors()->assertRedirect();
        $this->assertArrayNotHasKey('redirectUsingNavigate', $c->effects);
    }

    public function test_staff_go_to_the_console_with_a_full_page_load(): void
    {
        $this->seed(RoleSeeder::class);
        $this->seed(AdminPermissionSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        $c = $this->login($admin)->assertRedirect();
        $this->assertArrayNotHasKey('redirectUsingNavigate', $c->effects);
    }

    public function test_shoppers_keep_the_fast_in_page_navigation(): void
    {
        $c = $this->login(User::factory()->create())->assertRedirect();
        $this->assertTrue($c->effects['redirectUsingNavigate'] ?? false);
    }
}
