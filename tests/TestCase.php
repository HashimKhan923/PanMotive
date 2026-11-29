<?php

namespace Tests;

use App\Models\User;
use App\Support\SellerContext;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // SellerContext holds request-scoped statics; clear leftovers between tests.
        SellerContext::clear();

        // Tests never touch real DNS: any made-up host looks public (a test can still set its own answer,
        // e.g. a private address, to check the SSRF guard).
        \App\Services\Integrations\WebhookUrlGuard::$resolver = fn () => ['93.184.215.14'];
    }

    /**
     * Fill the old 2FA columns, as on accounts set up before 2FA was removed.
     * Nothing reads them now; login and the portals must work either way.
     */
    protected function withTwoFactor(User $user): User
    {
        $user->forceFill([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_recovery_codes' => ['aaaa-bbbb', 'cccc-dddd'],
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $user;
    }
}
