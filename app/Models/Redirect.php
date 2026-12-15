<?php

namespace App\Models;

use App\Support\Seo\Seo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * An old shop address forwarded to a new one. Checked on every shop request from a cached list
 * (App\Http\Middleware\ApplyRedirects). Chains are flattened and loops refused when saving.
 */
class Redirect extends Model
{
    public const CACHE_KEY = 'seo.redirects.v1';

    /** Never forwarded: the portals, checkout, accounts and the machinery behind pages. */
    private const PROTECTED = ['/livewire', '/admin', '/seller', '/sell', '/api', '/checkout', '/cart', '/login', '/logout', '/register',
        '/account', '/orders', '/webhooks', '/stripe', '/storage', '/build', '/sanctum', '/password', '/email', '/robots.txt', '/sitemap'];

    protected $fillable = ['from_path', 'to_path', 'status_code', 'source', 'created_by'];

    protected $casts = ['last_hit_at' => 'datetime'];

    protected static function booted(): void
    {
        static::saved(function () { Cache::forget(self::CACHE_KEY); });
        static::deleted(function () { Cache::forget(self::CACHE_KEY); });
    }

    /** from_path => [to, status] for every redirect. */
    public static function table(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn () => self::query()->get(['from_path', 'to_path', 'status_code'])
            ->mapWithKeys(fn ($r) => [$r->from_path => [$r->to_path, $r->status_code]])->all());
    }

    /** "https://panmotive.com/Old-Page/?x=1#top" → "/old-page" (null if it is another website). */
    public static function normalisePath(?string $input): ?string
    {
        $input = trim((string) $input);
        if ($input === '') {
            return null;
        }
        if (preg_match('#^https?://#i', $input)) {
            $host = strtolower((string) parse_url($input, PHP_URL_HOST));
            if ($host !== strtolower((string) parse_url(Seo::siteUrl(), PHP_URL_HOST)) && $host !== 'www.'.strtolower((string) parse_url(Seo::siteUrl(), PHP_URL_HOST))) {
                return null;
            }
            $input = (string) parse_url($input, PHP_URL_PATH);
        }
        $path = '/'.trim(strtolower(rawurldecode(preg_replace('/[?#].*$/', '', $input))), '/');

        return mb_strlen($path) <= 191 ? $path : null;
    }

    public static function isProtected(string $path): bool
    {
        foreach (self::PROTECTED as $p) {
            if ($path === $p || str_starts_with($path, rtrim($p, '/').'/') || ($p === '/sitemap' && str_starts_with($path, '/sitemap'))) {
                return true;
            }
        }

        return $path === '/';
    }

    /**
     * Save "from → to" safely: same website only, no protected pages, no loops, and anything that
     * pointed at "from" now points straight at "to" (no chains).
     *
     * @throws ValidationException
     */
    public static function point(string $from, string $to, int $status = 301, string $source = 'manual', ?int $by = null): self
    {
        $fromPath = self::normalisePath($from);
        $toPath = self::normalisePath($to);
        $fail = fn (string $field, string $msg) => throw ValidationException::withMessages([$field => $msg]);

        if (! $fromPath) {
            $fail('from', 'The old address must be a page on this shop, like /old-page.');
        }
        if (self::isProtected($fromPath)) {
            $fail('from', 'That address can\'t be redirected: it belongs to the homepage, checkout, accounts or the portals.');
        }
        if (! $toPath) {
            $fail('to', 'The new address must be a page on this shop, like /parts/honda.');
        }
        if ($toPath === $fromPath) {
            $fail('to', 'The new address is the same as the old one.');
        }
        // Follow an existing redirect from the target so visitors take one hop, not two.
        $toPath = self::table()[$toPath][0] ?? $toPath;
        if ($toPath === $fromPath) {
            $fail('to', 'That would send visitors in a circle.');
        }

        $redirect = self::updateOrCreate(['from_path' => $fromPath], [
            'to_path' => $toPath, 'status_code' => in_array($status, [301, 302], true) ? $status : 301, 'source' => $source, 'created_by' => $by,
        ]);
        self::where('to_path', $fromPath)->whereKeyNot($redirect->id)->get()->each(fn ($r) => $r->update(['to_path' => $toPath]));
        NotFoundLog::where('path', $fromPath)->delete();

        return $redirect;
    }
}
