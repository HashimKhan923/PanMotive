@extends('layouts.admin')

@section('title', 'SEO · Dashboard')

@section('content')
@php
    $pct = fn ($now, $before) => $before > 0 ? round(($now - $before) / $before * 100, 1) : null;
    $short = fn (string $url) => \Illuminate\Support\Str::limit(preg_replace('#^https?://[^/]+#', '', $url) ?: '/', 60);
@endphp

<x-admin.header title="SEO · Dashboard" subtitle="How Panmotive is doing on Google: how many people find you, what they search for, and which pages bring them in.">
    @if ($report)
        <div class="flex flex-wrap items-center gap-2">
            <div class="flex rounded-xl border border-line bg-surface p-1" role="group" aria-label="Date range">
                @foreach (\App\Services\Seo\SearchConsole::RANGES as $value => $label)
                    <a href="{{ route('admin.seo.dashboard', ['days' => $value]) }}" @class(['adm-tab !py-1 !text-xs', 'is-active' => $days === $value])>{{ $label }}</a>
                @endforeach
            </div>
            <form method="POST" action="{{ route('admin.seo.gsc.refresh') }}">@csrf<button class="btn-ghost btn-sm" title="Load the newest numbers from Google"><x-ui.icon name="refresh" class="w-4 h-4" /> Refresh</button></form>
        </div>
    @endif
</x-admin.header>
@include('admin.seo._tabs')

@if (! $gsc->hasKey())
    {{-- ------------------------------------------------ not connected: the guide --}}
    <div class="grid gap-6 lg:grid-cols-3">
        <x-admin.card title="Connect Google Search Console" subtitle="One time, about 10 minutes. After this your Google numbers appear here by themselves." class="lg:col-span-2">
            <p class="text-sm text-muted">Panmotive reads your numbers through a <strong class="text-fg">"robot"</strong>: a special Google account that can only look at Search Console (and send your sitemap). It cannot see your email, your files or anything else.</p>
            <ol class="mt-5 space-y-4 text-sm">
                <li class="flex gap-3"><span class="grid h-6 w-6 shrink-0 place-items-center rounded-full bg-surface-2 text-xs font-bold">1</span>
                    <div><strong>Verify the site in Search Console first.</strong> If you haven't, do step 2 on the <a href="{{ route('admin.seo.index') }}" class="text-accent hover:underline">Setup</a> tab. @if (config('seo.wizard.gsc_verified') || filled(config('seo.google_verification')))<span class="text-emerald-600 dark:text-emerald-400">✓ Looks done.</span>@endif</div></li>
                <li class="flex gap-3"><span class="grid h-6 w-6 shrink-0 place-items-center rounded-full bg-surface-2 text-xs font-bold">2</span>
                    <div><strong>Make a Google Cloud project.</strong> Open <a href="https://console.cloud.google.com/projectcreate" target="_blank" rel="noopener" class="text-accent hover:underline">console.cloud.google.com</a> with the <em>same</em> Google account you use for Search Console. Name the project <code class="rounded bg-surface-2 px-1">Panmotive SEO</code> and click <strong>Create</strong>. It's free; no card is needed.</div></li>
                <li class="flex gap-3"><span class="grid h-6 w-6 shrink-0 place-items-center rounded-full bg-surface-2 text-xs font-bold">3</span>
                    <div><strong>Switch on the Search Console API.</strong> With the new project selected at the top, open <a href="https://console.cloud.google.com/apis/library/searchconsole.googleapis.com" target="_blank" rel="noopener" class="text-accent hover:underline">Google Search Console API</a> and click <strong>Enable</strong>.</div></li>
                <li class="flex gap-3"><span class="grid h-6 w-6 shrink-0 place-items-center rounded-full bg-surface-2 text-xs font-bold">4</span>
                    <div><strong>Create the robot.</strong> Open <a href="https://console.cloud.google.com/iam-admin/serviceaccounts/create" target="_blank" rel="noopener" class="text-accent hover:underline">Service accounts → Create</a>. Name it <code class="rounded bg-surface-2 px-1">panmotive-seo</code>, click <strong>Create and continue</strong>, skip the optional steps and click <strong>Done</strong>.</div></li>
                <li class="flex gap-3"><span class="grid h-6 w-6 shrink-0 place-items-center rounded-full bg-surface-2 text-xs font-bold">5</span>
                    <div><strong>Download its key.</strong> Click the robot in the list → <strong>Keys</strong> tab → <strong>Add key</strong> → <strong>Create new key</strong> → <strong>JSON</strong> → <strong>Create</strong>. A small <code>.json</code> file downloads. Upload it here:
                        {{-- The file is read in the browser and sent base64-encoded: Cloudflare's firewall blocks any
                             request that carries a raw private key, even to our own admin. --}}
                        <form method="POST" action="{{ route('admin.seo.gsc.key') }}" class="mt-3 flex flex-wrap items-center gap-2"
                              x-data="{ ready: false, async read(e) { const f = e.target.files[0]; this.ready = false; if (!f) return;
                                  const bytes = new Uint8Array(await f.arrayBuffer()); let s = ''; bytes.forEach(b => s += String.fromCharCode(b));
                                  this.$refs.b64.value = btoa(s); this.ready = true; } }">
                            @csrf
                            <input type="file" accept=".json,application/json" required class="input text-sm" @change="read($event)">
                            <input type="hidden" name="key_b64" x-ref="b64">
                            <button class="btn-accent btn-sm" :disabled="!ready">Upload key</button>
                        </form>
                        <p class="mt-2 text-xs text-muted">The key is stored encrypted and never shown again. Delete the downloaded file from your computer afterwards.</p>
                    </div></li>
                <li class="flex gap-3 opacity-60"><span class="grid h-6 w-6 shrink-0 place-items-center rounded-full bg-surface-2 text-xs font-bold">6</span>
                    <div><strong>Let the robot into Search Console.</strong> After the upload, this page shows the robot's email address and where to paste it.</div></li>
            </ol>
        </x-admin.card>
        <div class="space-y-6">
            <x-admin.card title="What you will see here">
                <ul class="list-disc space-y-1.5 pl-5 text-sm text-muted">
                    <li>How many people found Panmotive on Google, and how many clicked</li>
                    <li>The exact words they searched for</li>
                    <li>Which pages bring the most visitors</li>
                    <li>"Almost on page 1": your quickest wins</li>
                    <li>Pages that are losing visitors</li>
                </ul>
            </x-admin.card>
            @include('admin.seo._todo-card')
            @include('admin.seo._health-card')
        </div>
    </div>

@elseif (! $gsc->connected())
    {{-- ------------------------------------------------ key saved: add the robot, pick the property --}}
    <div class="grid gap-6 lg:grid-cols-3">
        <x-admin.card title="Almost there: let the robot into Search Console" class="lg:col-span-2">
            <ol class="space-y-4 text-sm">
                <li class="flex gap-3"><span class="grid h-6 w-6 shrink-0 place-items-center rounded-full bg-surface-2 text-xs font-bold">6</span>
                    <div class="min-w-0"><p>Copy the robot's email address:</p>
                        <div x-data="{ copied: false }" class="mt-2 flex flex-wrap items-center gap-2">
                            <code class="break-all rounded-lg bg-surface-2 px-2 py-1 text-xs">{{ $gsc->robotEmail() }}</code>
                            <button type="button" class="btn-ghost btn-sm" @click="navigator.clipboard.writeText(@js($gsc->robotEmail())); copied = true; setTimeout(() => copied = false, 2000)" x-text="copied ? 'Copied' : 'Copy'">Copy</button>
                        </div>
                        <p class="mt-3">In <a href="https://search.google.com/search-console/users" target="_blank" rel="noopener" class="text-accent hover:underline">Search Console → Settings → Users and permissions</a> click <strong>Add user</strong>, paste the email, choose <strong>Full</strong> and click <strong>Add</strong>.</p></div></li>
                <li class="flex gap-3"><span class="grid h-6 w-6 shrink-0 place-items-center rounded-full bg-surface-2 text-xs font-bold">7</span>
                    <div class="min-w-0 flex-1">
                        @if ($sites)
                            <p>Pick your site:</p>
                            <form method="POST" action="{{ route('admin.seo.gsc.property') }}" class="mt-2 flex flex-wrap items-center gap-2">
                                @csrf
                                <select name="property" class="input text-sm">
                                    @foreach ($sites as $s)<option value="{{ $s }}">{{ $s }}</option>@endforeach
                                </select>
                                <button class="btn-accent btn-sm">Use this site</button>
                            </form>
                            <p class="mt-2 text-xs text-muted">"sc-domain:" means the whole domain. Pick that one if you see it.</p>
                        @else
                            <p>Then come back and click <a href="{{ route('admin.seo.dashboard') }}" class="btn-accent btn-sm ml-1">Check again</a></p>
                            @if ($error)<p class="mt-2 text-xs text-rose-600 dark:text-rose-400">{{ $error }}</p>
                            @else<p class="mt-2 text-xs text-muted">The robot can't see any site yet. Google can take a minute after you add it.</p>@endif
                        @endif
                    </div></li>
            </ol>
            <div class="mt-6 border-t border-line/60 pt-4">
                <x-admin.action :url="route('admin.seo.gsc.disconnect')" method="DELETE" label="Start over" tone="danger" size="xs" title="Remove the robot key?" body="The key is deleted from Panmotive. You can upload a new one any time." />
            </div>
        </x-admin.card>
        <div class="space-y-6">
            @include('admin.seo._todo-card')
            @include('admin.seo._health-card')
        </div>
    </div>

@else
    {{-- ------------------------------------------------ connected --}}
    @if ($error)
        <x-admin.card class="mb-6">
            <div class="flex items-start gap-3 text-sm">
                <x-ui.icon name="alert" class="mt-0.5 w-5 h-5 shrink-0 text-rose-500" />
                <div><p class="font-semibold">Couldn't load your Google numbers</p><p class="mt-1 text-muted">{{ $error }}</p></div>
            </div>
        </x-admin.card>
    @endif

    @if ($report)
        @php($t = $report['totals'])
        @php($p = $report['previous'])
        <p class="mb-3 text-xs text-muted">{{ \Illuminate\Support\Carbon::parse($report['from'])->format('M j') }} – {{ \Illuminate\Support\Carbon::parse($report['to'])->format('M j, Y') }}, compared with the {{ $days }} days before. Google's numbers run 2–3 days behind.</p>

        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4" data-enter>
            <x-admin.stat label="Clicks from Google" :value="$t['clicks']" :delta="$pct($t['clicks'], $p['clicks'])" icon="arrow-right" hint="People who came to Panmotive from Google" />
            <x-admin.stat label="Times seen on Google" :value="$t['impressions']" :delta="$pct($t['impressions'], $p['impressions'])" icon="search" hint="How often Panmotive showed up in results" />
            <x-admin.stat label="Click rate" :value="$t['ctr'] * 100" suffix="%" :decimals="1" icon="chart" :hint="'Of the people who saw you, how many clicked'.($p['impressions'] ? ' (was '.number_format($p['ctr'] * 100, 1).'%)' : '')" />
            <x-admin.stat label="Average position" :value="$t['position'] ?? '—'" :decimals="1" icon="list"
                :hint="$t['position'] && $p['position'] ? ($t['position'] < $p['position'] ? 'Up from '.$p['position'].' (lower is better)' : ($t['position'] > $p['position'] ? 'Down from '.$p['position'].' (lower is better)' : 'Same as before')) : '1 = top of page 1; 11+ = page 2'" />
        </div>

        @if ($t['impressions'] === 0)
            <x-admin.card class="mt-4">
                <x-admin.empty icon="clock" title="No Google numbers yet" text="Brand-new sites take a few days to a few weeks before Google starts showing them. Make sure the sitemap is sent (below); numbers will appear here by themselves." />
            </x-admin.card>
        @else
            <x-admin.card title="Clicks from Google per day" subtitle="This period against the one before (gray)" class="mt-4">
                <x-admin.line-chart :labels="$report['chart']['labels']" :values="$report['chart']['clicks']" :previous="$report['chart']['previous']" name="Clicks" previous-name="Before" />
            </x-admin.card>
        @endif

        <div class="mt-4 grid gap-4 xl:grid-cols-2">
            <x-admin.card title="What people searched" subtitle="The words typed into Google before they found you" flush>
                @if (empty($report['queries']))
                    <x-admin.empty icon="search" title="No searches yet" />
                @else
                    <div class="overflow-x-auto"><table class="adm-table">
                        <thead><tr><th>Search</th><th class="text-right">Clicks</th><th class="text-right">Seen</th><th class="text-right">Position</th></tr></thead>
                        <tbody>
                            @foreach ($report['queries'] as $r)
                                <tr>
                                    <td class="max-w-xs truncate font-medium">{{ $r['key'] }}</td>
                                    <td class="text-right tabular-nums">{{ number_format($r['clicks']) }}</td>
                                    <td class="text-right tabular-nums text-muted">{{ number_format($r['impressions']) }}</td>
                                    <td class="whitespace-nowrap text-right tabular-nums">{{ $r['position'] }}
                                        @if ($r['prevPosition'] !== null && abs($r['prevPosition'] - $r['position']) >= 0.5)
                                            <span @class(['text-xs', 'text-emerald-600 dark:text-emerald-400' => $r['position'] < $r['prevPosition'], 'text-rose-600 dark:text-rose-400' => $r['position'] > $r['prevPosition']])
                                                  title="Was {{ $r['prevPosition'] }}">{{ $r['position'] < $r['prevPosition'] ? '▲' : '▼' }}{{ number_format(abs($r['prevPosition'] - $r['position']), 1) }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table></div>
                @endif
            </x-admin.card>

            <x-admin.card title="Pages that bring visitors" subtitle="Where people land when they click you on Google" flush>
                @if (empty($report['pages']))
                    <x-admin.empty icon="list" title="No pages yet" />
                @else
                    <div class="overflow-x-auto"><table class="adm-table">
                        <thead><tr><th>Page</th><th class="text-right">Clicks</th><th class="text-right">Seen</th><th class="text-right">Position</th></tr></thead>
                        <tbody>
                            @foreach ($report['pages'] as $r)
                                <tr>
                                    <td class="max-w-xs truncate"><a href="{{ $r['key'] }}" target="_blank" rel="noopener" class="font-medium hover:text-accent" title="{{ $r['key'] }}">{{ $short($r['key']) }}</a></td>
                                    <td class="text-right tabular-nums">{{ number_format($r['clicks']) }}</td>
                                    <td class="text-right tabular-nums text-muted">{{ number_format($r['impressions']) }}</td>
                                    <td class="text-right tabular-nums">{{ $r['position'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table></div>
                @endif
            </x-admin.card>
        </div>

        <x-admin.card title="Almost on page 1: your quickest wins" subtitle="Searches where you show up at position 8–20. A small push moves these onto page 1, where almost all clicks happen." flush class="mt-4">
            @if (empty($report['almost']))
                <x-admin.empty icon="check" title="Nothing here yet" text="When Google starts showing you near page 1 for a search, it appears here." />
            @else
                <div class="overflow-x-auto"><table class="adm-table">
                    <thead><tr><th>Search</th><th class="text-right">Seen</th><th class="text-right">Position</th></tr></thead>
                    <tbody>
                        @foreach ($report['almost'] as $r)
                            <tr><td class="font-medium">{{ $r['key'] }}</td><td class="text-right tabular-nums text-muted">{{ number_format($r['impressions']) }}</td><td class="text-right tabular-nums">{{ $r['position'] }}</td></tr>
                        @endforeach
                    </tbody>
                </table></div>
                <div class="border-t border-line/60 px-5 py-4 text-sm text-muted">
                    <p class="font-semibold text-fg">How to push them up</p>
                    <ul class="mt-1 list-disc space-y-1 pl-5">
                        <li>Search the words yourself on Google and see which Panmotive page shows up.</li>
                        <li>Make sure that page has the exact words in its title and description. For listings, ask the seller to name the part the way buyers search for it.</li>
                        <li>Link to that page from other pages, like the homepage banners, a guide or a related category.</li>
                    </ul>
                </div>
            @endif
        </x-admin.card>

        <div class="mt-4 grid gap-4 xl:grid-cols-2">
            <x-admin.card title="Seen a lot, rarely clicked" subtitle="You're on page 1 but people pick someone else. A clearer title or a price/stock hint usually fixes it." flush>
                @if (empty($report['lowClicks']))
                    <x-admin.empty icon="check" title="Nothing to fix" text="No page-1 search with a low click rate right now." />
                @else
                    <div class="overflow-x-auto"><table class="adm-table">
                        <thead><tr><th>Search</th><th class="text-right">Seen</th><th class="text-right">Click rate</th></tr></thead>
                        <tbody>
                            @foreach ($report['lowClicks'] as $r)
                                <tr><td class="font-medium">{{ $r['key'] }}</td><td class="text-right tabular-nums text-muted">{{ number_format($r['impressions']) }}</td><td class="text-right tabular-nums">{{ number_format($r['ctr'] * 100, 1) }}%</td></tr>
                            @endforeach
                        </tbody>
                    </table></div>
                @endif
            </x-admin.card>

            <x-admin.card title="Pages losing visitors" subtitle="At least 30% fewer clicks than the period before" flush>
                @if (empty($report['losing']))
                    <x-admin.empty icon="check" title="No page is dropping" />
                @else
                    <div class="overflow-x-auto"><table class="adm-table">
                        <thead><tr><th>Page</th><th class="text-right">Before</th><th class="text-right">Now</th></tr></thead>
                        <tbody>
                            @foreach ($report['losing'] as $r)
                                <tr><td class="max-w-xs truncate"><a href="{{ $r['key'] }}" target="_blank" rel="noopener" class="font-medium hover:text-accent">{{ $short($r['key']) }}</a></td><td class="text-right tabular-nums text-muted">{{ number_format($r['prevClicks']) }}</td><td class="text-right tabular-nums">{{ number_format($r['clicks']) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table></div>
                    <p class="border-t border-line/60 px-5 py-3 text-xs text-muted">Common reasons: the listing sold out or was removed, the price went up, or a competitor wrote a better page. Open the page and check it still looks right.</p>
                @endif
            </x-admin.card>
        </div>
    @endif

    <div class="mt-4 grid gap-4 xl:grid-cols-3">
        <x-admin.card title="Your sitemap at Google" subtitle="The list of pages you hand to Google" class="xl:col-span-2">
            @php($ours = collect($sitemaps ?? [])->firstWhere('path', $siteUrl.'/sitemap.xml'))
            @if ($ours)
                <dl class="grid gap-3 text-sm sm:grid-cols-3">
                    <div><dt class="text-xs text-muted">Last read by Google</dt><dd class="font-medium">{{ ! empty($ours['lastDownloaded']) ? \Illuminate\Support\Carbon::parse($ours['lastDownloaded'])->diffForHumans() : 'Not yet' }}</dd></div>
                    <div><dt class="text-xs text-muted">Pages listed</dt><dd class="font-medium tabular-nums">{{ number_format(collect($ours['contents'] ?? [])->sum('submitted')) }}</dd></div>
                    <div><dt class="text-xs text-muted">Problems Google found</dt><dd @class(['font-medium tabular-nums', 'text-rose-600 dark:text-rose-400' => ($ours['errors'] ?? 0) > 0])>{{ (int) ($ours['errors'] ?? 0) }} errors · {{ (int) ($ours['warnings'] ?? 0) }} warnings</dd></div>
                </dl>
                @if (! empty($ours['isPending']))<p class="mt-3 text-xs text-muted">Google hasn't finished reading it yet.</p>@endif
            @else
                <p class="text-sm text-muted">Google hasn't been sent your sitemap yet. One click does it:</p>
            @endif
            <form method="POST" action="{{ route('admin.seo.gsc.sitemap') }}" class="mt-4">@csrf<button class="{{ $ours ? 'btn-ghost' : 'btn-accent' }} btn-sm">{{ $ours ? 'Send it again' : 'Send sitemap to Google' }}</button></form>
        </x-admin.card>
        <div class="space-y-4">
            @include('admin.seo._todo-card')
            @include('admin.seo._health-card')
            <x-admin.card title="Connection">
                <dl class="space-y-2 text-xs">
                    <div><dt class="text-muted">Site</dt><dd class="break-all font-medium">{{ $gsc->property() }}</dd></div>
                    <div><dt class="text-muted">Robot</dt><dd class="break-all font-medium">{{ $gsc->robotEmail() }}</dd></div>
                    @if ($report)<div><dt class="text-muted">Numbers loaded</dt><dd class="font-medium">{{ \Illuminate\Support\Carbon::parse($report['fetchedAt'])->diffForHumans() }} (refreshed every 6 hours)</dd></div>@endif
                </dl>
                <div class="mt-4">
                    <x-admin.action :url="route('admin.seo.gsc.disconnect')" method="DELETE" label="Disconnect" tone="danger" size="xs" title="Disconnect Google Search Console?" body="The robot key is deleted from Panmotive and this dashboard stops showing Google numbers. Your data at Google is not touched." />
                </div>
            </x-admin.card>
        </div>
    </div>
@endif
@endsection
