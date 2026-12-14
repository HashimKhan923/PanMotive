<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\SocialAccountService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * "Continue with Google" for shoppers. Signs in an existing account with the same (Google-verified)
 * email, or creates a new shopper account. Staff accounts must use their password.
 */
class GoogleAuthController extends Controller
{
    /** The shopping app opens this flow in a browser and gets sent back here with a one-time code. */
    public const APP_RETURN = 'panmotive://auth';

    /** Cache key for a one-time app code (only its hash is stored). */
    public static function appCodeKey(string $code): string
    {
        return 'google_app_code:'.hash('sha256', $code);
    }

    public static function configured(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    /** Only for shoppers on the shop's own address — never on the seller portal or admin console. */
    public static function availableHere(): bool
    {
        return self::configured() && \App\Support\Portal::isShop();
    }

    public function redirect(Request $request)
    {
        abort_unless(self::availableHere(), 404);

        // Where to go afterwards (e.g. back to checkout) — only addresses on our own site.
        $back = (string) $request->query('redirect', '');
        if ($back !== '' && parse_url($back, PHP_URL_HOST) === $request->getHost()) {
            $request->session()->put('url.intended', $back);
        }

        // From the app: it sends the SHA-256 of a secret it keeps, and must show the secret to swap
        // the code for a sign-in, so another app catching the panmotive:// link can't use it.
        $request->session()->forget('google_app_challenge');
        if (! $request->boolean('app') && Auth::check()) {
            return redirect()->intended(route('dashboard', absolute: false));
        }
        if ($request->boolean('app')) {
            $challenge = strtolower((string) $request->query('challenge', ''));
            abort_unless(preg_match('/^[a-f0-9]{64}$/', $challenge) === 1, 422);
            $request->session()->put('google_app_challenge', $challenge);
        }

        $state = Str::random(40);
        $request->session()->put('google_oauth_state', $state);

        return redirect()->away('https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => config('services.google.client_id'),
            'redirect_uri' => route('auth.google.callback'),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'prompt' => 'select_account',
        ]));
    }

    public function callback(Request $request)
    {
        abort_unless(self::availableHere(), 404);
        $challenge = $request->session()->pull('google_app_challenge');
        $fail = fn (string $msg) => $challenge
            ? redirect()->away(self::APP_RETURN.'?'.http_build_query(['error' => $msg]))
            : redirect()->route('login')->withErrors(['form.email' => $msg]);
        if (! $challenge && Auth::check()) {
            return redirect()->intended(route('dashboard', absolute: false));
        }

        if (! $request->filled('state') || $request->session()->pull('google_oauth_state') !== $request->state) {
            return $fail('Google sign-in expired. Please try again.');
        }
        if (! $request->filled('code')) {
            return $fail('Google sign-in was cancelled.');
        }

        try {
            $token = Http::asForm()->timeout(15)->post('https://oauth2.googleapis.com/token', [
                'code' => $request->code,
                'client_id' => config('services.google.client_id'),
                'client_secret' => config('services.google.client_secret'),
                'redirect_uri' => route('auth.google.callback'),
                'grant_type' => 'authorization_code',
            ])->throw()->json('access_token');
            $google = Http::withToken((string) $token)->timeout(15)->get('https://openidconnect.googleapis.com/v1/userinfo')->throw()->json();
        } catch (\Throwable $e) {
            report($e);

            return $fail('We could not reach Google. Please try again.');
        }

        $user = app(SocialAccountService::class)->resolve(
            'google', (string) ($google['sub'] ?? ''), $google['email'] ?? null,
            ($google['email_verified'] ?? false) === true, $google['name'] ?? null,
        );
        if (is_string($user)) {
            return $fail($user);
        }

        if ($challenge) {
            $code = Str::random(48);
            Cache::put(self::appCodeKey($code), ['user' => $user->id, 'challenge' => $challenge], now()->addMinutes(5));

            return redirect()->away(self::APP_RETURN.'?'.http_build_query(['code' => $code]));
        }

        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }
}
