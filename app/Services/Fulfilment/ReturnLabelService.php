<?php

namespace App\Services\Fulfilment;

use App\Models\AdminAlert;
use App\Models\ReturnRequest;
use App\Services\Payments\PayoutReversalService;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Prepaid return labels, like eBay's: when a seller approves a return we buy the cheapest
 * label from the buyer back to the seller's ship-from address, through EasyPost.
 *
 * Who pays (as on eBay):
 * - the store, when the return is its fault (wrong part, damaged, listing said it fits) or the
 *   store's return policy says it pays return shipping. It comes off the store's payout.
 * - the buyer otherwise (changed their mind). It comes off their refund.
 *
 * Without EasyPost, or without the seller's address, nothing is bought and the buyer sends it
 * back their own way, as before.
 */
class ReturnLabelService
{
    private const API = 'https://api.easypost.com/v2';

    public function payer(ReturnRequest $rma): string
    {
        $profile = $rma->orderItem?->seller?->sellerProfile;

        return $rma->isSellerFault() || ($profile?->return_shipping ?? 'buyer') === 'seller' ? 'seller' : 'buyer';
    }

    /** Buy the return label. Never throws: a failed label just means the buyer ships it themselves. */
    public function create(ReturnRequest $rma): bool
    {
        if ($rma->label_url || ! LabelService::available()) {
            return false;
        }
        $item = $rma->orderItem()->with('order', 'seller.sellerProfile', 'product')->first();
        $profile = $item?->seller?->sellerProfile;
        $from = $item?->order?->shipping_address ?? [];
        if (! $profile?->hasShipFrom() || blank($from['line1'] ?? null)) {
            return false;
        }
        $to = $profile->ship_from;

        try {
            $http = Http::withBasicAuth((string) config('services.easypost.key'), '')->acceptJson()->asJson()->timeout(20);
            $shipment = $http->post(self::API.'/shipments', ['shipment' => [
                'from_address' => [
                    'name' => $from['name'] ?? 'Buyer', 'street1' => $from['line1'], 'street2' => $from['line2'] ?? null,
                    'city' => $from['city'] ?? null, 'state' => $from['state'] ?? null, 'zip' => $from['postal_code'] ?? null,
                    'country' => 'US', 'phone' => $from['phone'] ?? null,
                ],
                'to_address' => [
                    'name' => ($to['name'] ?? null) ?: $profile->business_name, 'company' => $profile->business_name,
                    'street1' => $to['line1'], 'street2' => $to['line2'] ?? null, 'city' => $to['city'],
                    'state' => $to['state'], 'zip' => $to['postal_code'], 'country' => 'US', 'phone' => $to['phone'] ?? null,
                ],
                'parcel' => ['weight' => max(1, round((float) (($item->product?->weight_lbs ?: 2) * $item->quantity) * 16, 1))],
                'is_return' => true,
            ]]);
            $rates = collect($shipment->json('rates', []))->sortBy(fn ($r) => (float) $r['rate'])->values();
            if (! $shipment->successful() || $rates->isEmpty()) {
                throw new \RuntimeException($shipment->json('error.message') ?? 'no carrier rates');
            }

            // Cheapest first; if that carrier is down, the next cheapest (up to 3 tries).
            $bought = null;
            foreach ($rates->take(3) as $rate) {
                $try = $http->post(self::API.'/shipments/'.$shipment->json('id').'/buy', ['rate' => ['id' => $rate['id']]]);
                if ($try->successful() && $try->json('tracking_code')) {
                    $bought = $try;
                    break;
                }
                $error = $try->json('error.message') ?? 'the carrier didn\'t sell the label';
            }
            if (! $bought) {
                throw new \RuntimeException($error ?? 'the carrier didn\'t sell the label');
            }
        } catch (Throwable $e) {
            AdminAlert::create([
                'type' => 'return_label_failed',
                'related_order_item_id' => $item->id,
                'message' => "Couldn't buy a return label for {$rma->rma_number}: {$e->getMessage()}. The buyer was told to send it back their own way.",
            ]);

            return false;
        }

        $cost = round((float) $bought->json('selected_rate.rate', $rate['rate']), 2);
        $payer = $this->payer($rma);

        $rma->update([
            'label_paid_by' => $payer,
            'label_cost' => $cost,
            'label_carrier' => trim(($bought->json('selected_rate.carrier') ?? $rate['carrier']).' '.($bought->json('selected_rate.service') ?? $rate['service'] ?? '')),
            'label_tracking' => $bought->json('tracking_code'),
            'label_url' => $bought->json('postage_label.label_url'),
            'label_shipment_id' => $shipment->json('id'),
        ]);

        if ($payer === 'seller') {
            $this->chargeSeller($rma, $cost);
        }
        $rma->log('note', 'system', null, 'Prepaid return label created ('.$rma->label_carrier.', $'.number_format($cost, 2).', paid by the '.($payer === 'seller' ? 'store' : 'buyer — taken off the refund').').');

        return true;
    }

    /** The store pays: like an outbound label, it comes off this line's payout (taken back now if already paid). */
    private function chargeSeller(ReturnRequest $rma, float $cost): void
    {
        $item = $rma->orderItem;
        $item->forceFill([
            'return_label_fee' => round((float) $item->return_label_fee + $cost, 2),
            'seller_payout_amount' => round((float) $item->seller_payout_amount - $cost, 2),
        ])->save();

        if ($item->payout_released_at) {
            try {
                app(PayoutReversalService::class)->reverseTransfer($item, $cost);
            } catch (Throwable $e) {
                AdminAlert::create([
                    'type' => 'payout_failed',
                    'related_order_item_id' => $item->id,
                    'message' => "Return label for {$rma->rma_number}: couldn't take the \$".number_format($cost, 2)." postage back from the store's payout: {$e->getMessage()}",
                ]);
            }
        }
    }

    /** What comes off the buyer's refund for the label (only when the buyer pays for it). */
    public static function refundDeduction(?ReturnRequest $rma): float
    {
        return $rma && $rma->label_url && $rma->label_paid_by === 'buyer' ? round((float) $rma->label_cost, 2) : 0.0;
    }
}
