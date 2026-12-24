<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Services\Payments\StripeConnectService;

class StripeOnboardingController extends Controller
{
    public function return(StripeConnectService $stripe)
    {
        $profile = auth()->user()->sellerProfile;

        $done = false;
        try {
            $done = $profile?->stripe_account_id && $stripe->isOnboardingComplete($profile->stripe_account_id);
        } catch (\Throwable $e) {
            report($e);
        }
        if ($done) {
            $profile->update(['stripe_onboarding_complete' => true, 'setup_step' => max(3, (int) $profile->setup_step)]);
        }

        if ($profile?->status !== 'approved') {
            return redirect()->route('seller.onboarding.pending');
        }

        // Stripe may still be checking: the setup page tells the seller what's left (and looks again).
        return $done
            ? redirect()->route('seller.dashboard')->with('success', 'Your payout account is connected.')
            : redirect()->route('seller.onboarding.start');
    }

    public function refresh(StripeConnectService $stripe)
    {
        // Livewire wizard will re-trigger link generation.
        return redirect()->route('seller.onboarding.start');
    }
}
