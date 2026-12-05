<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\AdminTools;
use App\Http\Controllers\Controller;
use App\Http\Controllers\SitemapController;
use App\Models\Product;
use App\Support\PlatformSettings;
use App\Support\Seo\ListingSeo;
use App\Support\Seo\Seo;
use App\Models\SellerProfile;
use App\Notifications\AccountNotice;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admin → SEO → Setup. A guided, one-time checklist for an owner with no SEO background:
 * what is already automatic (with live checks), and the few steps that must be done in Google's
 * and Bing's own tools, each explained in plain English with where to click.
 */
class SeoController extends Controller
{
    use AdminTools;

    /** Text settings saved from this page (config key => label for the audit log). */
    private const FIELDS = [
        'seo.org_name' => 'Business name',
        'seo.org_logo' => 'Logo address',
        'seo.support_email' => 'Support email',
        'seo.facebook_url' => 'Facebook page',
        'seo.instagram_url' => 'Instagram page',
        'seo.youtube_url' => 'YouTube channel',
        'seo.x_url' => 'X (Twitter) page',
        'seo.default_share_image' => 'Default share picture',
        'seo.google_verification' => 'Google verification code',
        'seo.bing_verification' => 'Bing verification code',
    ];

    private const TICKS = [
        'seo.wizard.gsc_verified' => 'Google Search Console verified',
        'seo.wizard.sitemap_submitted' => 'Sitemap sent to Google',
        'seo.wizard.bing_done' => 'Bing Webmaster Tools set up',
        'seo.wizard.merchant_done' => 'Google Merchant Center (free listings) set up',
    ];

    public function index(SitemapController $sitemap)
    {
        $site = Seo::siteUrl();
        $live = $sitemap->products();
        $listed = (clone $live)->count();
        $sample = (clone $live)->latest('id')->first(['slug']);

        $counts = [
            'products' => $listed,
            'categories' => $sitemap->categoryUrls()->count(),
            'brands' => $sitemap->brandUrls()->count(),
            'sellers' => $sitemap->sellerUrls()->count(),
        ];
        $richReady = $listed ? (clone $live)->whereNotNull('brand_id')->has('media')->count() : 0;

        $checks = [
            ['ok' => true, 'title' => 'Google can visit the shop', 'text' => 'robots.txt lets search engines in, keeps them out of carts, checkout and accounts, and tells them where the sitemap is.', 'link' => $site.'/robots.txt'],
            ['ok' => $listed > 0, 'title' => 'Sitemap is ready', 'text' => "Lists {$counts['products']} listings, {$counts['categories']} categories, {$counts['brands']} brands and {$counts['sellers']} stores. It updates itself whenever listings change.", 'link' => $site.'/sitemap.xml'],
            ['ok' => true, 'title' => 'Every page says which address is the real one', 'text' => 'Sorted, filtered and searched versions of a page point Google at the clean page, so Google never sees duplicates.'],
            ['ok' => true, 'title' => 'Seller portal and admin are hidden from Google', 'text' => 'Only the shop can appear in search results.'],
            ['ok' => $listed === 0 || $richReady / max(1, $listed) >= 0.9, 'title' => 'Listings are ready for rich results', 'text' => "{$richReady} of {$listed} listings have a brand and a photo, so Google can show price, stock and stars next to them."],
            ['ok' => filled(config('seo.org_name')) && filled(config('seo.support_email')), 'title' => 'Business details filled in', 'text' => 'Step 1 below.'],
            ['ok' => filled(config('seo.google_verification')) || (bool) config('seo.wizard.gsc_verified'), 'title' => 'Connected to Google', 'text' => 'Step 2 below.'],
        ];

        return view('admin.seo.setup', [
            'checks' => $checks,
            'site' => $site,
            'sitemapUrl' => $site.'/sitemap.xml',
            'sampleUrl' => $sample ? route('products.show', $sample->slug) : $site,
            'settings' => collect(self::FIELDS)->keys()->merge(array_keys(self::TICKS))->mapWithKeys(fn ($k) => [$k => config($k)])->all(),
            'done' => collect(self::TICKS)->keys()->filter(fn ($k) => (bool) config($k))->count() + (int) (filled(config('seo.org_name')) && filled(config('seo.support_email'))),
            'totalSteps' => count(self::TICKS) + 1,
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'section' => ['required', Rule::in(['business', 'google', 'bing', 'merchant'])],
            'org_name' => 'nullable|string|max:80',
            'org_logo' => 'nullable|url:https|max:500',
            'support_email' => 'nullable|email|max:120',
            'facebook_url' => 'nullable|url:https|max:300',
            'instagram_url' => 'nullable|url:https|max:300',
            'youtube_url' => 'nullable|url:https|max:300',
            'x_url' => 'nullable|url:https|max:300',
            'default_share_image' => 'nullable|url:https|max:500',
            'google_verification' => 'nullable|string|max:500',
            'bing_verification' => 'nullable|string|max:500',
            'gsc_verified' => 'nullable|boolean',
            'sitemap_submitted' => 'nullable|boolean',
            'bing_done' => 'nullable|boolean',
            'merchant_done' => 'nullable|boolean',
        ]);

        $values = match ($data['section']) {
            'business' => collect(['org_name', 'org_logo', 'support_email', 'facebook_url', 'instagram_url', 'youtube_url', 'x_url', 'default_share_image'])
                ->mapWithKeys(fn ($f) => ['seo.'.$f => trim((string) ($data[$f] ?? ''))])->all(),
            'google' => [
                'seo.google_verification' => self::verificationCode($data['google_verification'] ?? ''),
                'seo.wizard.gsc_verified' => $request->boolean('gsc_verified') ? '1' : '',
                'seo.wizard.sitemap_submitted' => $request->boolean('sitemap_submitted') ? '1' : '',
            ],
            'bing' => [
                'seo.bing_verification' => self::verificationCode($data['bing_verification'] ?? ''),
                'seo.wizard.bing_done' => $request->boolean('bing_done') ? '1' : '',
            ],
            'merchant' => [
                'seo.wizard.merchant_done' => $request->boolean('merchant_done') ? '1' : '',
            ],
        };

        $changes = PlatformSettings::save($values, $request->user()->id);
        $labels = self::FIELDS + self::TICKS;
        foreach ($changes as $key => $change) {
            $this->audit('Changed SEO setting: '.($labels[$key] ?? $key), null, $change + ['key' => $key]);
        }

        return redirect()->to(route('admin.seo.index').'#'.$data['section'])
            ->with('success', $changes ? 'Saved.' : 'Nothing changed.');
    }

    /**
     * Admin → SEO → Listings: how many live listings Google can see, why the rest are held back,
     * which stores to nudge, and titles that look like spam.
     */
    public function listings()
    {
        $live = Product::listed()->original();
        $total = (clone $live)->count();
        $hidden = ListingSeo::hidden();

        $reasons = collect(ListingSeo::ISSUE_LABELS)
            ->map(fn ($label, $key) => ['label' => $label, 'count' => collect($hidden)->filter(fn ($h) => in_array($key, $h['issues'], true))->count()])
            ->filter(fn ($r) => $r['count'] > 0)->sortByDesc('count');

        $bySeller = collect($hidden)->groupBy('seller_id')->map(fn ($rows, $sellerId) => [
            'seller_id' => (int) $sellerId,
            'hidden' => $rows->count(),
            'top' => $rows->flatMap(fn ($r) => $r['issues'])->countBy()->sortDesc()->keys()->first(),
        ])->sortByDesc('hidden')->take(50)->values();
        $profiles = SellerProfile::whereIn('user_id', $bySeller->pluck('seller_id'))->get()->keyBy('user_id');
        $liveBySeller = (clone $live)->reorder()->whereIn('products.seller_id', $bySeller->pluck('seller_id'))
            ->selectRaw('products.seller_id, COUNT(*) c')->groupBy('products.seller_id')->pluck('c', 'seller_id');

        // Titles worth a look: shouting, sales words, or very long.
        $spam = (clone $live)->reorder()->latest('products.id')->with('seller.sellerProfile')->limit(2000)
            ->get(['products.id', 'products.title', 'products.slug', 'products.seller_id'])
            ->filter(fn ($p) => ListingSeo::isShouting($p->title) || ListingSeo::hasPromo($p->title) || mb_strlen($p->title) > 150)
            ->take(50);

        return view('admin.seo.listings', [
            'total' => $total,
            'hiddenCount' => count($hidden),
            'reasons' => $reasons,
            'sellers' => $bySeller->map(fn ($s) => $s + [
                'profile' => $profiles[$s['seller_id']] ?? null,
                'live' => (int) ($liveBySeller[$s['seller_id']] ?? 0),
                'reminded' => Cache::get('seo.reminded.'.$s['seller_id']),
            ]),
            'spam' => $spam,
        ]);
    }

    /** One friendly email + portal notice to a store about its listings Google can't show. Once a week at most. */
    public function remind(SellerProfile $sellerProfile)
    {
        $key = 'seo.reminded.'.$sellerProfile->user_id;
        if (Cache::has($key)) {
            return back()->with('error', 'This store was already reminded this week.');
        }
        $count = count(ListingSeo::hidden($sellerProfile->user_id));
        if ($count === 0 || ! $sellerProfile->user) {
            return back()->with('success', "Nothing to fix — all of this store's live listings are on Google.");
        }

        $sellerProfile->user->notify(new AccountNotice(
            "{$count} of your listings aren't on Google yet",
            "{$count} of your live listings can't be shown on Google yet, so shoppers searching there won't find them. "
            .'Usually it is a missing photo, a short description, or no vehicle fitment. Open your listings to see exactly what each one needs — they keep selling on Panmotive in the meantime.',
            route('seller.products.index', ['google' => 'hidden']),
        ));
        Cache::put($key, now()->toIso8601String(), now()->addDays(7));
        $this->audit('Reminded store about listings hidden from Google', $sellerProfile, ['hidden' => $count]);

        return back()->with('success', "Reminder sent to {$sellerProfile->business_name}.");
    }

    /**
     * Google and Bing hand you a whole tag: <meta name="google-site-verification" content="abc" />.
     * People paste the tag, the code, or the code with quotes — keep just the code.
     */
    public static function verificationCode(string $pasted): string
    {
        $pasted = trim($pasted);
        if (preg_match('/content\s*=\s*["\']([^"\']+)["\']/i', $pasted, $m)) {
            $pasted = $m[1];
        }

        return preg_replace('/[^A-Za-z0-9_\-=.]/', '', $pasted) ?? '';
    }
}
