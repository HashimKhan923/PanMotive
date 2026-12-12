<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;
use Stripe\HttpClient\CurlClient;

/**
 * Stripe sometimes adds an advice header ("we recommend Accounts v2…") to successful calls.
 * Its library raises that as a PHP warning, which Laravel turns into a crash, even though the
 * call worked. Log the advice instead and carry on.
 */
class StripeHttpClient extends CurlClient
{
    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
    {
        [$body, $code, $responseHeaders] = parent::request($method, $absUrl, $headers, $params, $hasFile, $apiMode, $maxNetworkRetries);

        return [$body, $code, self::withoutNotice($responseHeaders)];
    }

    /** @param array|\ArrayAccess $headers */
    public static function withoutNotice($headers)
    {
        if (isset($headers['stripe-notice'])) {
            Log::info('Stripe notice: '.(is_string($headers['stripe-notice']) ? $headers['stripe-notice'] : json_encode($headers['stripe-notice'])));
            unset($headers['stripe-notice']);
        }

        return $headers;
    }
}
