<?php

namespace App\Jobs;

use App\Models\AdminAlert;
use App\Models\OrderItem;
use App\Services\Fulfilment\LabelService;
use App\Services\Fulfilment\TrackingUpdater;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;

/**
 * A seller shipped with their own carrier account and typed the tracking number in: ask EasyPost
 * to follow it, so the order moves to "out for delivery" / "delivered" by itself, exactly like a
 * label bought on Panmotive. Without EasyPost, nothing happens (the buyer confirms delivery).
 */
class StartTracking implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 4;

    public array $backoff = [60, 300, 1800];

    /** What sellers pick on the ship form → EasyPost's carrier names. */
    public const CARRIERS = ['USPS' => 'USPS', 'UPS' => 'UPS', 'FEDEX' => 'FedEx', 'DHL' => 'DHLExpress'];

    /** @param  list<int>  $orderItemIds  lines shipped together under one tracking number */
    public function __construct(public array $orderItemIds) {}

    public function handle(TrackingUpdater $updater): void
    {
        if (! LabelService::available()) {
            return;
        }
        $items = OrderItem::whereIn('id', $this->orderItemIds)->whereNotNull('tracking_number')->get();
        $first = $items->first();
        if (! $first || $items->every(fn ($i) => $i->tracker_id)) {
            return;
        }

        $carrier = self::CARRIERS[strtoupper(trim((string) $first->carrier))] ?? null;
        $res = Http::withBasicAuth((string) config('services.easypost.key'), '')->acceptJson()->asJson()->timeout(20)
            ->post('https://api.easypost.com/v2/trackers', ['tracker' => array_filter([
                'tracking_code' => trim($first->tracking_number),
                'carrier' => $carrier,   // unknown carrier: EasyPost works it out
            ])]);

        if ($res->serverError()) {
            $res->throw(); // EasyPost down for a moment: try again later
        }
        if (! $res->successful() || ! $res->json('id')) {
            AdminAlert::create([
                'type' => 'tracking_not_started',
                'related_order_item_id' => $first->id,
                'message' => "Order item #{$first->id}: the carrier doesn't recognise tracking {$first->tracking_number} ({$first->carrier}) — ".($res->json('error.message') ?? 'unknown error').'. It won\'t update by itself; check with the seller.',
            ]);

            return;
        }

        OrderItem::whereIn('id', $items->pluck('id'))->update(['tracker_id' => $res->json('id')]);
        // Shipped late or already moving: use what the carrier knows right now.
        $updater->apply((array) $res->json());
    }
}
