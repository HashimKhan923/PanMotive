@extends('layouts.admin')

@section('title', 'SEO setup')

@section('content')
@php
    $pct = (int) round($done / max(1, $totalSteps) * 100);
    $enc = fn ($u) => urlencode($u);
@endphp

<x-admin.header title="SEO setup" subtitle="SEO means getting Panmotive found on Google for free. Most of it is now automatic. This page shows what is already working and walks you through the few steps only you can do — about 30 minutes, once." />
@include('admin.seo._tabs')

{{-- Progress --}}
<x-admin.card class="mb-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-sm font-semibold">Your setup: {{ $done }} of {{ $totalSteps }} steps done</p>
            <p class="mt-0.5 text-xs text-muted">Work from top to bottom. Each step says what it is, why it matters and exactly where to click.</p>
        </div>
        <span class="text-2xl font-bold tabular-nums">{{ $pct }}%</span>
    </div>
    <div class="mt-3 h-2 overflow-hidden rounded-full bg-surface-2">
        <div class="h-full rounded-full bg-accent transition-all" style="width: {{ $pct }}%"></div>
    </div>
</x-admin.card>

{{-- Automatic checks --}}
<x-admin.card title="Already done for you (checked live)" subtitle="These run by themselves on every page. Green means working." class="mb-6">
    <ul class="space-y-3">
        @foreach ($checks as $c)
            <li class="flex items-start gap-3">
                <span @class(['mt-0.5 grid h-5 w-5 shrink-0 place-items-center rounded-full text-white', 'bg-emerald-500' => $c['ok'], 'bg-amber-500' => ! $c['ok']])>
                    <x-ui.icon :name="$c['ok'] ? 'check' : 'alert'" class="w-3.5 h-3.5" />
                </span>
                <div class="min-w-0 text-sm">
                    <p class="font-medium">{{ $c['title'] }}
                        @if (! empty($c['link']))<a href="{{ $c['link'] }}" target="_blank" rel="noopener" class="ml-1 text-xs font-medium text-accent hover:underline">See it</a>@endif
                    </p>
                    <p class="text-xs text-muted">{{ $c['text'] }}</p>
                </div>
            </li>
        @endforeach
    </ul>
</x-admin.card>

{{-- Step 1: business details --}}
<x-admin.card id="business" title="Step 1 · Who Panmotive is" subtitle="Google shows these next to your results and in its information box about the business." class="mb-6">
    <details class="mb-4 rounded-lg bg-surface-2 p-3 text-xs text-muted">
        <summary class="cursor-pointer font-medium text-fg">What is this, and why does it matter?</summary>
        <p class="mt-2">Search engines like to know a site belongs to a real business. We tell them your name, logo, support email and social pages in a hidden, machine-readable way on the home page. This builds trust with Google and can make your logo appear in results. Fill in what you have; leave the rest blank.</p>
    </details>
    <form method="POST" action="{{ route('admin.seo.update') }}" class="grid gap-4 sm:grid-cols-2">
        @csrf
        <input type="hidden" name="section" value="business">
        @foreach ([
            ['org_name', 'Business name', 'Panmotive', 'text'],
            ['support_email', 'Support email', 'support@panmotive.com', 'email'],
            ['org_logo', 'Logo address (optional)', 'https://… a square logo, at least 112×112 pixels. Blank = the site icon.', 'url'],
            ['default_share_image', 'Default share picture (optional)', 'https://… used when a shared page has no photo. Best size 1200×630.', 'url'],
            ['facebook_url', 'Facebook page (optional)', 'https://facebook.com/…', 'url'],
            ['instagram_url', 'Instagram page (optional)', 'https://instagram.com/…', 'url'],
            ['youtube_url', 'YouTube channel (optional)', 'https://youtube.com/@…', 'url'],
            ['x_url', 'X / Twitter page (optional)', 'https://x.com/…', 'url'],
        ] as [$f, $label, $ph, $type])
            <label class="block text-sm">
                <span class="font-medium">{{ $label }}</span>
                <input type="{{ $type }}" name="{{ $f }}" value="{{ old($f, $settings['seo.'.$f] ?? '') }}" placeholder="{{ $ph }}" class="input mt-1 w-full text-sm">
                @error($f)<span class="mt-1 block text-xs text-danger">{{ $message }}</span>@enderror
            </label>
        @endforeach
        <div class="sm:col-span-2"><button class="btn-accent btn-sm">Save business details</button></div>
    </form>
</x-admin.card>

{{-- Step 2: Google Search Console --}}
<x-admin.card id="google" title="Step 2 · Connect Google Search Console" subtitle="Google's free tool that shows how Panmotive does on Google: which searches find you, how many people click, and any problems." class="mb-6">
    <details class="mb-4 rounded-lg bg-surface-2 p-3 text-xs text-muted">
        <summary class="cursor-pointer font-medium text-fg">What is this, and why does it matter?</summary>
        <p class="mt-2">Search Console is how Google talks to website owners. First Google needs proof that you own panmotive.com — that is the "verification code" below. After that you hand Google your sitemap (the list of all your pages) so it finds every listing quickly. Later, the SEO dashboard here will read your Google numbers from it.</p>
    </details>
    <ol class="mb-5 list-decimal space-y-1.5 pl-5 text-sm">
        <li>Open <a href="https://search.google.com/search-console" target="_blank" rel="noopener" class="font-medium text-accent hover:underline">Google Search Console</a> and sign in with the Google account you will keep for the business.</li>
        <li>Click <strong>Add property</strong>. Choose the box on the right, <strong>URL prefix</strong>, type <code class="rounded bg-surface-2 px-1">{{ $site }}</code> and click <strong>Continue</strong>.</li>
        <li>Under <strong>Other verification methods</strong>, open <strong>HTML tag</strong> and click <strong>Copy</strong>.</li>
        <li>Paste <strong>only the code</strong> into the box below: the letters and numbers inside the quotes after <code>content=</code>, without <code>&lt;meta</code> or quotes. Then click <strong>Save</strong>. (Cloudflare's firewall blocks a whole tag pasted into a form.)</li>
        <li>Go back to Google and click <strong>Verify</strong>. When it says "Ownership verified", tick the first box below.</li>
        <li>In Search Console's left menu click <strong>Sitemaps</strong>. In "Add a new sitemap" type <code class="rounded bg-surface-2 px-1">sitemap.xml</code> and click <strong>Submit</strong>. Tick the second box.</li>
    </ol>
    <form method="POST" action="{{ route('admin.seo.update') }}" class="space-y-4">
        @csrf
        <input type="hidden" name="section" value="google">
        <label class="block text-sm">
            <span class="font-medium">Google verification code</span>
            <input name="google_verification" value="{{ old('google_verification', $settings['seo.google_verification'] ?? '') }}" placeholder='Only the code, e.g. aBcD1234EfGh5678…' class="input mt-1 w-full font-mono text-xs">
            @if (filled($settings['seo.google_verification'] ?? null))<span class="mt-1 block text-xs text-emerald-600">Saved — it is on every page now. Click Verify in Google.</span>@endif
        </label>
        <div class="flex items-center gap-2 rounded-lg border border-line p-3 text-sm">
            <span class="text-muted">Your sitemap address:</span>
            <code class="flex-1 truncate">{{ $sitemapUrl }}</code>
            <x-copy-button :text="$sitemapUrl" />
        </div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="gsc_verified" value="1" @checked($settings['seo.wizard.gsc_verified'] ?? false) class="rounded"> Google says it's verified</label>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="sitemap_submitted" value="1" @checked($settings['seo.wizard.sitemap_submitted'] ?? false) class="rounded"> I submitted the sitemap</label>
        <button class="btn-accent btn-sm">Save</button>
    </form>
</x-admin.card>

{{-- Step 3: Bing --}}
<x-admin.card id="bing" title="Step 3 · Connect Bing (2 minutes)" subtitle="Bing's results also power ChatGPT search, Microsoft Copilot, DuckDuckGo and Yahoo." class="mb-6">
    <details class="mb-4 rounded-lg bg-surface-2 p-3 text-xs text-muted">
        <summary class="cursor-pointer font-medium text-fg">Why bother with Bing?</summary>
        <p class="mt-2">Far fewer people use Bing than Google, but AI assistants (ChatGPT, Copilot) and several other search engines use Bing's index. Once Google is connected, Bing can copy everything in one click.</p>
    </details>
    <ol class="mb-5 list-decimal space-y-1.5 pl-5 text-sm">
        <li>Finish Step 2 first.</li>
        <li>Open <a href="https://www.bing.com/webmasters" target="_blank" rel="noopener" class="font-medium text-accent hover:underline">Bing Webmaster Tools</a> and sign in (your Google account works).</li>
        <li>Choose <strong>Import your sites from Google Search Console</strong>, allow access, select panmotive.com and click <strong>Import</strong>. That's it — your site and sitemap come across.</li>
        <li>If Bing still asks you to verify: open <strong>HTML Meta Tag</strong>, copy <strong>only the code</strong> inside the quotes after <code>content=</code> into the box below, Save, then click Verify in Bing.</li>
    </ol>
    <form method="POST" action="{{ route('admin.seo.update') }}" class="space-y-4">
        @csrf
        <input type="hidden" name="section" value="bing">
        <label class="block text-sm">
            <span class="font-medium">Bing verification code (only if needed)</span>
            <input name="bing_verification" value="{{ old('bing_verification', $settings['seo.bing_verification'] ?? '') }}" placeholder='Only the code, e.g. 1A2B3C4D5E6F7890…' class="input mt-1 w-full font-mono text-xs">
        </label>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="bing_done" value="1" @checked($settings['seo.wizard.bing_done'] ?? false) class="rounded"> Bing is set up</label>
        <button class="btn-accent btn-sm">Save</button>
    </form>
</x-admin.card>

{{-- IndexNow status (automatic) --}}
@php($inLast = \Illuminate\Support\Facades\Cache::get(\App\Services\Seo\IndexNow::LAST))
<x-admin.card title="IndexNow · instant updates to Bing (automatic)" subtitle="When a listing goes live, changes or is removed, Panmotive tells Bing (and through it ChatGPT search and Copilot), Yandex, Seznam and Naver within about 10 minutes. Nothing to do." class="mb-6">
    <dl class="grid gap-3 text-sm sm:grid-cols-3">
        <div><dt class="text-xs text-muted">Status</dt><dd class="font-medium">{{ \App\Services\Seo\IndexNow::enabled() ? 'On' : 'Off (only runs on the live site)' }}</dd></div>
        <div><dt class="text-xs text-muted">Waiting to send</dt><dd class="font-medium tabular-nums">{{ number_format(\App\Services\Seo\IndexNow::pendingCount()) }} pages</dd></div>
        <div><dt class="text-xs text-muted">Last sent</dt><dd class="font-medium">
            @if ($inLast)
                {{ \Illuminate\Support\Carbon::parse($inLast['at'])->diffForHumans() }} ·
                @if (in_array($inLast['status'], [200, 202], true)){{ $inLast['count'] }} pages, accepted@else<span class="text-rose-600 dark:text-rose-400">refused (code {{ $inLast['status'] }}), will retry</span>@endif
            @else
                Not yet
            @endif
        </dd></div>
    </dl>
</x-admin.card>

{{-- Step 3b: Google Merchant Center free listings --}}
<x-admin.card id="merchant" title="Google Shopping · free listings" subtitle="Your parts with photo and price in Google's Shopping tab, Images and Search, for free." class="mb-6">
    <details class="mb-4">
        <summary class="cursor-pointer text-sm font-medium text-accent">What is this, and why does it matter?</summary>
        <p class="mt-2 text-sm text-muted">Google Merchant Center reads a product list (a "feed") from Panmotive every day and shows your parts in the Shopping tab and image results at no cost. This feed lists every complete listing, only the main listing when several sellers sell the same part, and its links never charge sellers an Offsite Ads fee.</p>
    </details>
    <div class="mb-4 flex flex-wrap items-center gap-2 rounded-xl border border-line bg-surface-2 px-4 py-3 text-sm">
        <span class="text-muted">Your product feed:</span>
        <code class="break-all font-mono text-xs">{{ $site }}/feeds/google-shopping.xml</code>
        <x-copy-button :text="$site.'/feeds/google-shopping.xml'" />
    </div>
    <form method="POST" action="{{ route('admin.seo.update') }}" class="flex flex-wrap items-center gap-4">
        @csrf
        <input type="hidden" name="section" value="merchant">
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="merchant_done" value="1" @checked($settings['seo.wizard.merchant_done'] ?? false) class="rounded"> Merchant Center is set up and reads the feed</label>
        <button class="btn-accent btn-sm">Save</button>
    </form>
</x-admin.card>

{{-- Step 4: test --}}
<x-admin.card title="Step 4 · See what Google sees (optional)" subtitle="Free tools from Google and Facebook. Open them any time you want to check a page." class="mb-6">
    <ul class="space-y-3 text-sm">
        <li><a href="https://search.google.com/test/rich-results?url={{ $enc($sampleUrl) }}" target="_blank" rel="noopener" class="font-medium text-accent hover:underline">Rich Results Test</a>
            <span class="block text-xs text-muted">Shows the extras Google can display for a listing (price, stock, stars, shipping). Green "Product snippets" and "Merchant listings" = good.</span></li>
        <li><a href="https://pagespeed.web.dev/analysis?url={{ $enc($site) }}" target="_blank" rel="noopener" class="font-medium text-accent hover:underline">PageSpeed Insights</a>
            <span class="block text-xs text-muted">How fast the site feels on a phone. Google uses speed as a ranking signal.</span></li>
        <li><a href="https://developers.facebook.com/tools/debug/?q={{ $enc($sampleUrl) }}" target="_blank" rel="noopener" class="font-medium text-accent hover:underline">Facebook Sharing Debugger</a>
            <span class="block text-xs text-muted">How a link looks when shared on Facebook, WhatsApp or Messenger (photo, title, description).</span></li>
    </ul>
</x-admin.card>

<x-admin.card title="Coming next in the SEO Center">
    <ul class="list-disc space-y-1 pl-5 text-sm text-muted">
        <li>Automatic search titles and descriptions for every listing, and a quality check that keeps weak listings out of Google until sellers fix them.</li>
        <li>An SEO dashboard with your Google clicks, searches and positions.</li>
        <li>Vehicle pages (like "2018 Honda Civic headlights"), a page editor with AI drafts, keyword ideas, weekly tasks and short SEO lessons.</li>
        <li>Google Merchant Center: your listings in Google Shopping for free.</li>
    </ul>
</x-admin.card>
@endsection
