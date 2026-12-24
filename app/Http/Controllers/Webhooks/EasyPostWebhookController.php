<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Support\Heartbeat;
use Illuminate\Http\Request;

class EasyPostWebhookController extends Controller
{
    public function handle(Request $request)
    {
        // "Delivered" releases a seller's money, so only EasyPost itself may say it.
        if (! $this->signatureIsValid($request)) {
            return response('Invalid signature', 401);
        }

        Heartbeat::beat('easypost-webhook');

        $payload = $request->all();

        // A tracker's first answer (created) can already say delivered, e.g. a seller adding
        // tracking late; later changes come as updated.
        if (in_array($payload['description'] ?? null, ['tracker.created', 'tracker.updated'], true)) {
            app(\App\Services\Fulfilment\TrackingUpdater::class)->apply((array) ($payload['result'] ?? []));
        }

        return response()->json(['ok' => true]);
    }

    /** Same check as EasyPost's own libraries. With no secret set, every call is refused. */
    private function signatureIsValid(Request $request): bool
    {
        $secret = (string) config('services.easypost.webhook_secret');
        $signature = (string) $request->header('X-Hmac-Signature');

        if ($secret === '' || $signature === '') {
            return false;
        }

        if (class_exists(\Normalizer::class)) {
            $secret = \Normalizer::normalize($secret, \Normalizer::FORM_KD) ?: $secret;
        }

        return hash_equals('hmac-sha256-hex='.hash_hmac('sha256', $request->getContent(), $secret), $signature);
    }
}
