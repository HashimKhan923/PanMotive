<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Services\Payments\SavedCardService;
use Illuminate\Http\Request;

/** The buyer's card on file, used for Subscribe & Save orders and membership renewals. */
class SavedCardController extends Controller
{
    public function __construct(private SavedCardService $cards) {}

    public function create()
    {
        try {
            $setup = $this->cards->createSetupIntent(auth()->user());
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('subscriptions.index')->withErrors(['card' => 'Card setup isn\'t available right now — please try again shortly.']);
        }

        return view('storefront.card-pay', [
            'title' => 'Card for automatic payments',
            'subtitle' => 'Used for your Subscribe & Save deliveries and membership renewals. You won\'t be charged now.',
            'button' => 'Save card',
            'clientSecret' => $setup->client_secret,
            'mode' => 'setup',
            'returnUrl' => route('card.saved'),
        ]);
    }

    public function saved(Request $request)
    {
        // Only Stripe sends people here, with the setup id. Opened bare (old tab, crawler): no Stripe call.
        if (! $request->filled('setup_intent')) {
            return redirect()->route('subscriptions.index');
        }

        try {
            $setup = $this->cards->retrieveSetupIntent((string) $request->query('setup_intent'));
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('subscriptions.index')->withErrors(['card' => 'We couldn\'t confirm that card. Please try again.']);
        }

        $method = is_string($setup->payment_method) ? $setup->payment_method : ($setup->payment_method->id ?? null);
        if ($setup->status !== 'succeeded' || ! $method || $setup->customer !== auth()->user()->stripe_id) {
            return redirect()->route('subscriptions.index')->withErrors(['card' => 'That card wasn\'t saved. Please try again.']);
        }

        $this->cards->remember(auth()->user(), $method);

        return redirect()->route('subscriptions.index')->with('success', 'Card saved — your deliveries will pay automatically.');
    }

    public function destroy()
    {
        $this->cards->forget(auth()->user());

        return back()->with('success', 'Card removed. Deliveries will wait for you to pay them.');
    }
}
