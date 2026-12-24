<?php

namespace App\Services\Membership;

use App\Models\MembershipPayment;
use App\Models\User;
use App\Services\Marketing\WalletService;
use App\Services\Payments\SavedCardService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Stripe\PaymentIntent;

/**
 * Panmotive Plus. Paid from wallet credit when it covers the fee, otherwise by card.
 * Card payments keep the card on file so auto-renew can charge it next year.
 */
class MembershipService
{
    public function __construct(private WalletService $wallet, private SavedCardService $cards) {}

    public function price(): float
    {
        return (float) config('marketplace.plus.price', 59);
    }

    /** The admin's "Panmotive Plus open" switch. */
    public static function enabled(): bool
    {
        return (bool) config('marketplace.plus.enabled', true);
    }

    public function termMonths(): int
    {
        return (int) config('marketplace.plus.term_months', 12);
    }

    public function isActive(?User $user): bool
    {
        return (bool) $user?->plus_until && $user->plus_until->isFuture();
    }

    /** Extra cashback rate members earn on top of their loyalty tier. */
    public function bonusCashbackRate(User $user): float
    {
        return $this->isActive($user) ? (float) config('marketplace.plus.cashback_bonus_rate', 2) : 0.0;
    }

    public function walletCovers(User $user): bool
    {
        return (float) $user->wallet_balance >= $this->price();
    }

    /**
     * Start or extend membership, paying from wallet credit.
     * Extends from the current expiry when already a member (stacking renewals).
     */
    public function join(User $user, bool $autoRenew = true, bool $renewal = false): Carbon
    {
        return DB::transaction(function () use ($user, $autoRenew, $renewal) {
            $this->wallet->debit($user, $this->price(), 'Panmotive Membership');
            MembershipPayment::create([
                'user_id' => $user->id, 'method' => 'wallet', 'amount' => $this->price(),
                'status' => 'paid', 'auto_renew' => $autoRenew, 'is_renewal' => $renewal, 'paid_at' => now(),
            ]);

            return $this->extend($user, $autoRenew);
        });
    }

    /** A card payment the buyer completes now (website Payment Element / app pay sheet). */
    public function startCardPayment(User $user, bool $autoRenew = true): PaymentIntent
    {
        // Reuse an unfinished payment so a buyer who reloads never has two live charges.
        $pending = MembershipPayment::where('user_id', $user->id)->where('method', 'card')
            ->where('status', 'pending')->where('created_at', '>', now()->subDay())->latest('id')->first();

        $intent = $this->cards->createIntent($user, (int) round($this->price() * 100), ['kind' => 'membership'], 'Panmotive Membership');

        if ($pending) {
            $pending->update(['status' => 'failed']); // superseded by the new attempt
        }

        MembershipPayment::create([
            'user_id' => $user->id, 'method' => 'card', 'stripe_payment_intent_id' => $intent->id,
            'amount' => $this->price(), 'status' => 'pending', 'auto_renew' => $autoRenew,
        ]);

        return $intent;
    }

    /**
     * A card payment for membership went through: switch membership on (once).
     * Called by the Stripe webhook, the return page and instant off-session renewals.
     */
    public function recordCardPayment(string $paymentIntentId): ?Carbon
    {
        return DB::transaction(function () use ($paymentIntentId) {
            $payment = MembershipPayment::where('stripe_payment_intent_id', $paymentIntentId)->lockForUpdate()->first();
            if (! $payment || $payment->status === 'paid') {
                return null;
            }

            $payment->update(['status' => 'paid', 'paid_at' => now()]);

            return $this->extend($payment->user, $payment->auto_renew);
        });
    }

    public function cancelAutoRenew(User $user): void
    {
        $user->update(['plus_auto_renew' => false]);
    }

    /**
     * Renew members whose term lapses within a day and who have auto-renew on:
     * wallet credit first, then the card on file.
     */
    public function renewDue(): int
    {
        // Plus switched off: nobody is charged again; memberships simply run to their end date.
        if (! self::enabled()) {
            return 0;
        }

        $count = 0;

        User::whereNotNull('plus_until')
            ->where('plus_auto_renew', true)
            ->whereBetween('plus_until', [now()->subDay(), now()->addDay()])
            ->chunkById(200, function ($users) use (&$count) {
                foreach ($users as $user) {
                    try {
                        if ($this->renew($user)) {
                            $count++;
                        }
                    } catch (\Throwable $e) {
                        report($e); // leave it to lapse
                    }
                }
            });

        return $count;
    }

    private function renew(User $user): bool
    {
        // Already renewed for this term (a charge is pending or went through today).
        if (MembershipPayment::where('user_id', $user->id)->where('is_renewal', true)
            ->whereIn('status', ['pending', 'paid'])->where('created_at', '>', now()->subDays(2))->exists()) {
            return false;
        }

        if ($this->walletCovers($user)) {
            $this->join($user, true, true);

            return true;
        }

        if (! $this->cards->hasCard($user)) {
            return false;
        }

        $intent = $this->cards->chargeSaved($user, (int) round($this->price() * 100), ['kind' => 'membership'], 'Panmotive Membership renewal');
        if (! $intent) {
            return false;
        }

        MembershipPayment::create([
            'user_id' => $user->id, 'method' => 'card', 'stripe_payment_intent_id' => $intent->id,
            'amount' => $this->price(), 'status' => $intent->status === 'succeeded' ? 'pending' : 'failed',
            'auto_renew' => true, 'is_renewal' => true,
        ]);

        if ($intent->status === 'succeeded') {
            $this->recordCardPayment($intent->id);

            return true;
        }

        return false;
    }

    private function extend(User $user, bool $autoRenew): Carbon
    {
        $user->refresh();
        $from = $this->isActive($user) ? $user->plus_until : now();
        $until = $from->copy()->addMonths($this->termMonths());

        $user->update(['plus_until' => $until, 'plus_auto_renew' => $autoRenew]);

        return $until;
    }
}
