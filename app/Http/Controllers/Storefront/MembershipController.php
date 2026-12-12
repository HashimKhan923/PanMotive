<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\MembershipPayment;
use App\Services\Membership\MembershipService;
use App\Services\Payments\SavedCardService;
use Illuminate\Http\Request;
use RuntimeException;

class MembershipController extends Controller
{
    public function __construct(private MembershipService $membership) {}

    public function show()
    {
        $user = auth()->user();

        return view('storefront.plus', [
            'price' => $this->membership->price(),
            'termMonths' => $this->membership->termMonths(),
            'perks' => config('marketplace.plus.perks', []),
            'active' => $this->membership->isActive($user),
            'walletCovers' => $user ? $this->membership->walletCovers($user) : false,
            'payments' => $user ? MembershipPayment::where('user_id', $user->id)->where('status', 'paid')->latest('paid_at')->take(5)->get() : collect(),
        ]);
    }

    /** Wallet credit when it covers the fee and the buyer picked it; otherwise the card page. */
    public function join(Request $request)
    {
        $request->validate(['auto_renew' => 'sometimes|boolean', 'method' => 'sometimes|in:wallet,card']);
        $autoRenew = $request->boolean('auto_renew', false);
        $user = auth()->user();

        $method = $request->input('method', $this->membership->walletCovers($user) ? 'wallet' : 'card');
        if ($method === 'card' || ! $this->membership->walletCovers($user)) {
            return redirect()->route('plus.pay', ['auto_renew' => $autoRenew ? 1 : 0]);
        }

        try {
            $until = $this->membership->join($user, $autoRenew);
        } catch (RuntimeException $e) {
            return back()->withErrors(['plus' => 'Not enough Panmotive credit — pay by card instead.']);
        }

        return redirect()->route('plus.show')
            ->with('success', 'Welcome to Panmotive Membership! Active through '.$until->format('M j, Y').'.');
    }

    public function pay(Request $request)
    {
        if ($this->membership->isActive(auth()->user())) {
            return redirect()->route('plus.show');
        }

        try {
            $intent = $this->membership->startCardPayment(auth()->user(), $request->boolean('auto_renew', true));
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('plus.show')->withErrors(['plus' => 'Card payments aren\'t available right now — please try again shortly.']);
        }

        return view('storefront.card-pay', [
            'title' => 'Panmotive Membership',
            'subtitle' => '$'.number_format($this->membership->price(), 2).' for '.$this->membership->termMonths().' months of free shipping and extra cashback.',
            'button' => 'Pay $'.number_format($this->membership->price(), 2),
            'note' => $request->boolean('auto_renew', true) ? 'Your card is saved to renew next year. Turn auto-renew off anytime.' : '',
            'clientSecret' => $intent->client_secret,
            'mode' => 'payment',
            'returnUrl' => route('plus.paid'),
        ]);
    }

    /** Stripe sends the buyer back here; the webhook does the same job if they never return. */
    public function paid(Request $request, SavedCardService $cards)
    {
        $id = (string) $request->query('payment_intent');
        $payment = MembershipPayment::where('user_id', auth()->id())->where('stripe_payment_intent_id', $id)->first();
        abort_unless($payment, 404);

        try {
            $intent = $cards->retrieveIntent($id);
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('plus.show')->with('success', 'Payment received — your membership switches on in a moment.');
        }

        if ($intent->status === 'succeeded') {
            $cards->rememberFromIntent($intent);
            $this->membership->recordCardPayment($id);

            return redirect()->route('plus.show')
                ->with('success', 'Welcome to Panmotive Membership! Active through '.auth()->user()->fresh()->plus_until->format('M j, Y').'.');
        }

        if ($intent->status === 'processing') {
            return redirect()->route('plus.show')->with('success', 'Your payment is processing — membership switches on as soon as it clears.');
        }

        return redirect()->route('plus.show')->withErrors(['plus' => 'The payment didn\'t go through. Please try again.']);
    }

    public function cancel()
    {
        $this->membership->cancelAutoRenew(auth()->user());

        return back()->with('success', 'Auto-renew turned off. Your membership stays active until it expires.');
    }
}
