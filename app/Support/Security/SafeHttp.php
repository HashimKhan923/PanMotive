<?php

namespace App\Support\Security;

use App\Services\Integrations\WebhookUrlGuard;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UriInterface;
use RuntimeException;

/**
 * Downloads a URL someone else gave us (a seller's product photo, an imported catalog image) without
 * letting it reach our own network (SSRF): the address and every redirect hop must resolve to a
 * public IP, and only http(s) is allowed.
 */
class SafeHttp
{
    public static function get(string $url, int $timeout = 30, int $connectTimeout = 8): Response
    {
        if ($problem = WebhookUrlGuard::problem($url, allowHttp: true)) {
            throw new RuntimeException("Refused to fetch {$url}: {$problem}");
        }

        return Http::timeout($timeout)->connectTimeout($connectTimeout)
            ->withUserAgent('Panmotive Media Fetcher')
            ->withOptions([
                'allow_redirects' => [
                    'max' => 5,
                    'protocols' => ['http', 'https'],
                    'on_redirect' => function (RequestInterface $request, ResponseInterface $response, UriInterface $uri) {
                        if ($problem = WebhookUrlGuard::problem((string) $uri, allowHttp: true)) {
                            throw new RuntimeException("Refused redirect to {$uri}: {$problem}");
                        }
                    },
                ],
            ])
            ->get($url);
    }
}
