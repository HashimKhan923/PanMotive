<?php

namespace App\Services\Shipping;

use App\Models\ShippingPolicy;
use App\Models\User;

/**
 * Shipping estimate — weight-tiered flat rates per seller shipment, overridable
 * by a per-seller ShippingPolicy (flat rate, free-over threshold, regional
 * surcharges) chosen at the product level. Panmotive Plus members and a
 * loyalty-tier threshold still short-circuit to free.
 */
class ShippingEstimateService
{
    /**
     * @param  iterable  $lines  each: ['product' => Product, 'quantity' => int, 'line_total' => float]
     * @param  array<int|string, string>  $speeds  seller id => chosen speed (standard | expedited | express)
     * @return array{shipping: float, free: bool, threshold: float, per_seller: array<int, float>, speeds: array<int, string>, options: array<int, list<array>>}
     */
    public function estimate(iterable $lines, ?User $buyer = null, ?string $shipToState = null, array $speeds = []): array
    {
        $lines = collect($lines);

        // Shipping is the seller's call only: their policy (free, flat, by weight, "free over $X").
        // Panmotive adds no free-shipping rule of its own (not for Plus, not for loyalty tiers).

        $bySeller = [];
        foreach ($lines as $line) {
            $sid = $line['product']->seller_id;
            $bySeller[$sid]['items'][] = $line;
            $bySeller[$sid]['weight'] = ($bySeller[$sid]['weight'] ?? 0)
                + ((float) ($line['product']->weight_lbs ?: 2) * $line['quantity']);
            $bySeller[$sid]['subtotal'] = ($bySeller[$sid]['subtotal'] ?? 0) + $line['line_total'];
            $bySeller[$sid]['units'] = ($bySeller[$sid]['units'] ?? 0) + (int) $line['quantity'];
        }

        $perSeller = [];
        $chosen = [];
        $options = [];
        $total = 0.0;
        foreach ($bySeller as $sid => $agg) {
            $policy = $this->policyFor($sid, $agg['items']);

            $rate = match ($policy?->method()) {
                'free' => 0.0,
                // Flat rate for the first item, plus the per-item extra for every additional one.
                'flat' => (float) $policy->flat_rate + max(0, $agg['units'] - 1) * (float) ($policy->additional_item_rate ?? 0),
                default => $this->rateForWeight($agg['weight']),
            };

            if ($policy && $policy->method() !== 'free') {
                $rate += $policy->surchargeFor($shipToState);
            }

            $threshold = $policy && $policy->method() !== 'free' && $policy->free_over !== null && $policy->free_over > 0
                ? (float) $policy->free_over
                : 0.0;

            if ($threshold > 0 && $agg['subtotal'] >= $threshold) {
                $rate = 0.0;
            }

            // Faster delivery: the seller's extra on top of the standard price (even when standard
            // is free), like eBay and Etsy. A speed the seller doesn't offer falls back to standard.
            $extras = $policy?->speedExtras() ?? ['standard' => 0.0];
            $options[$sid] = collect($extras)->map(fn ($extra, $key) => [
                'key' => $key,
                'label' => ShippingPolicy::SPEEDS[$key]['label'],
                'days' => ShippingPolicy::SPEEDS[$key]['days'],
                'price' => round($rate + $extra, 2),
            ])->values()->all();
            $speed = isset($extras[$speeds[$sid] ?? '']) ? $speeds[$sid] : 'standard';
            $chosen[$sid] = $speed;
            $rate += $extras[$speed];

            $perSeller[$sid] = round($rate, 2);
            $total += $rate;
        }

        $grandSubtotal = array_sum(array_column($bySeller, 'subtotal'));

        return [
            'shipping' => round($total, 2),
            'free' => $total <= 0 && $grandSubtotal > 0,
            // Kept for the cart/app payload; the site no longer has its own free-shipping amount.
            'threshold' => 0.0,
            'per_seller' => $perSeller,
            'speeds' => $chosen,
            'options' => $options,
        ];
    }

    private const STATE_NAMES = [
        'alabama' => 'AL', 'alaska' => 'AK', 'arizona' => 'AZ', 'arkansas' => 'AR', 'california' => 'CA', 'colorado' => 'CO',
        'connecticut' => 'CT', 'delaware' => 'DE', 'district of columbia' => 'DC', 'washington dc' => 'DC', 'washington d.c.' => 'DC',
        'florida' => 'FL', 'georgia' => 'GA', 'hawaii' => 'HI', 'idaho' => 'ID', 'illinois' => 'IL', 'indiana' => 'IN', 'iowa' => 'IA',
        'kansas' => 'KS', 'kentucky' => 'KY', 'louisiana' => 'LA', 'maine' => 'ME', 'maryland' => 'MD', 'massachusetts' => 'MA',
        'michigan' => 'MI', 'minnesota' => 'MN', 'mississippi' => 'MS', 'missouri' => 'MO', 'montana' => 'MT', 'nebraska' => 'NE',
        'nevada' => 'NV', 'new hampshire' => 'NH', 'new jersey' => 'NJ', 'new mexico' => 'NM', 'new york' => 'NY',
        'north carolina' => 'NC', 'north dakota' => 'ND', 'ohio' => 'OH', 'oklahoma' => 'OK', 'oregon' => 'OR',
        'pennsylvania' => 'PA', 'rhode island' => 'RI', 'south carolina' => 'SC', 'south dakota' => 'SD', 'tennessee' => 'TN',
        'texas' => 'TX', 'utah' => 'UT', 'vermont' => 'VT', 'virginia' => 'VA', 'washington' => 'WA', 'west virginia' => 'WV',
        'wisconsin' => 'WI', 'wyoming' => 'WY', 'puerto rico' => 'PR', 'guam' => 'GU', 'us virgin islands' => 'VI',
        'virgin islands' => 'VI', 'american samoa' => 'AS', 'northern mariana islands' => 'MP',
    ];

    /** "California", "calif", " ca " → "CA", so restrictions and surcharges can't be dodged by spelling. */
    public static function normalizeState(?string $state): ?string
    {
        $s = strtolower(trim((string) $state));
        if ($s === '') {
            return null;
        }
        if (preg_match('/^[a-z]{2}$/', $s)) {
            return strtoupper($s);
        }
        $s = preg_replace('/\s+/', ' ', str_replace('.', '', $s)); // "Washington D.C." → "washington dc"

        return self::STATE_NAMES[$s] ?? strtoupper(trim((string) $state));
    }

    /**
     * Cart lines the seller won't ship to this state (e.g. CARB-restricted parts to CA).
     *
     * @return list<string> product titles that can't be delivered there
     */
    public function restrictedTitles(iterable $lines, ?string $state): array
    {
        $state = self::normalizeState($state);
        if (blank($state)) {
            return [];
        }

        return collect($lines)
            ->filter(fn ($l) => $this->policyForProduct($l['product'])?->excludes($state))
            ->map(fn ($l) => $l['product']->title)
            ->unique()->values()->all();
    }

    /** A listing's own policy, else its seller's default. */
    /**
     * What a guest pays to ship one of this item to the US (no state surcharge): the same sum checkout
     * makes. Used for Google (Shopping feed and product results), so the shipping shown there matches.
     */
    public function singleItemRate(\App\Models\Product $product): float
    {
        return (float) $this->estimate([['product' => $product, 'quantity' => 1, 'line_total' => $product->effectivePrice()]])['shipping'];
    }

    public function policyForProduct(\App\Models\Product $product): ?ShippingPolicy
    {
        if ($product->shipping_policy_id) {
            return $product->relationLoaded('shippingPolicy')
                ? $product->shippingPolicy
                : ShippingPolicy::find($product->shipping_policy_id);
        }

        return ShippingPolicy::where('seller_id', $product->seller_id)->where('is_default', true)->first();
    }

    /** The policy that governs a seller's shipment: the highest-value item's policy, else the seller default. */
    private function policyFor(int $sellerId, array $items): ?ShippingPolicy
    {
        $withPolicy = collect($items)
            ->filter(fn ($l) => $l['product']->shipping_policy_id)
            ->sortByDesc('line_total')
            ->first();

        if ($withPolicy) {
            return $withPolicy['product']->relationLoaded('shippingPolicy')
                ? $withPolicy['product']->shippingPolicy
                : ShippingPolicy::find($withPolicy['product']->shipping_policy_id);
        }

        return ShippingPolicy::where('seller_id', $sellerId)->where('is_default', true)->first();
    }

    /** Weight-based shipping: [up to lb (null = anything heavier), price]. Shown to sellers on the shipping policy page. */
    public const WEIGHT_BANDS = [[1, 4.99], [5, 7.99], [20, 12.99], [50, 24.99], [null, 49.99]];

    private function rateForWeight(float $lbs): float
    {
        foreach (self::WEIGHT_BANDS as [$upTo, $price]) {
            if ($upTo === null || $lbs <= $upTo) {
                return $price;
            }
        }

        return 49.99;
    }
}
