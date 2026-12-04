@extends('layouts.admin')

@section('title', 'SEO · Redirects')

@section('content')
<x-admin.header title="SEO · Redirects" subtitle="When an address changes, forward the old one so visitors and Google land on the right page instead of “page not found”, and the old page's ranking carries over." />
@include('admin.seo._tabs')

<div class="mb-6 grid gap-4 sm:grid-cols-3">
    <x-admin.stat label="Redirects" :value="$redirects->count()" icon="arrow-right" />
    <x-admin.stat label="“Not found” addresses" :value="$missing->count()" icon="alert" hint="Seen in the last 90 days" />
    <x-admin.stat label="Same part, several sellers" :value="$dupes['groups']" icon="list" :hint="$dupes['listings'].' listings grouped; Google sees one main page each'" />
</div>

<div class="grid gap-6 xl:grid-cols-3">
    <x-admin.card title="Add a redirect" class="xl:col-span-1">
        <form method="POST" action="{{ route('admin.seo.redirects.store') }}" class="space-y-4">
            @csrf
            <div>
                <label class="label" for="r-from">Old address</label>
                <input id="r-from" name="from" value="{{ old('from') }}" required maxlength="500" class="input w-full" placeholder="/old-page or https://panmotive.com/old-page">
            </div>
            <div>
                <label class="label" for="r-to">New address</label>
                <input id="r-to" name="to" value="{{ old('to') }}" required maxlength="500" class="input w-full" placeholder="/parts/honda/civic">
            </div>
            <div>
                <label class="label" for="r-type">Kind</label>
                <select id="r-type" name="status_code" class="input w-full">
                    <option value="301">Moved for good (301): use this almost always</option>
                    <option value="302">Moved for now (302): the old page will come back</option>
                </select>
            </div>
            <button class="btn-accent btn-sm">Save redirect</button>
            <p class="text-xs text-muted">Removed listings and renamed guides are forwarded automatically; you only need this for other addresses.</p>
        </form>
    </x-admin.card>

    <x-admin.card title="Addresses that ended in “page not found”" subtitle="Real visits (people and Google) in the last 90 days. Forward the ones that look like real pages; ignore the rest." flush class="xl:col-span-2">
        @if ($missing->isEmpty())
            <x-admin.empty icon="check" title="No “page not found” visits" text="Nothing to forward right now." />
        @else
            <div class="overflow-x-auto"><table class="adm-table">
                <thead><tr><th>Address</th><th class="text-right">Visits</th><th>Last seen</th><th>Suggested new address</th><th></th></tr></thead>
                <tbody>
                    @foreach ($missing as $m)
                        <tr>
                            <td class="max-w-[16rem]"><span class="block truncate font-medium" title="{{ $m->path }}">{{ $m->path }}</span>
                                @if ($m->referrer)<span class="block truncate text-xs text-muted" title="{{ $m->referrer }}">from {{ parse_url($m->referrer, PHP_URL_HOST) ?: $m->referrer }}</span>@endif</td>
                            <td class="text-right tabular-nums">{{ number_format($m->hits) }}</td>
                            <td class="whitespace-nowrap text-xs text-muted">{{ $m->last_seen_at?->diffForHumans() }}</td>
                            <td class="max-w-[14rem] truncate text-xs" title="{{ $m->suggestion }}">{{ $m->suggestion ?? '—' }}</td>
                            <td class="whitespace-nowrap text-right">
                                @if ($m->suggestion)
                                    <form method="POST" action="{{ route('admin.seo.redirects.store') }}" class="inline">
                                        @csrf
                                        <input type="hidden" name="from" value="{{ $m->path }}"><input type="hidden" name="to" value="{{ $m->suggestion }}"><input type="hidden" name="source" value="suggested">
                                        <button class="text-xs font-semibold text-accent hover:underline">Forward</button>
                                    </form>
                                @endif
                                <form method="POST" action="{{ route('admin.seo.redirects.ignore', $m) }}" class="ml-2 inline">@csrf<button class="text-xs text-muted hover:text-fg">Ignore</button></form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </x-admin.card>
</div>

<x-admin.card title="Your redirects" flush class="mt-6">
    @if ($redirects->isEmpty())
        <x-admin.empty icon="arrow-right" title="No redirects yet" />
    @else
        <div class="overflow-x-auto"><table class="adm-table">
            <thead><tr><th>Old address</th><th>New address</th><th>Kind</th><th class="text-right">Used</th><th>Last used</th><th></th></tr></thead>
            <tbody>
                @foreach ($redirects as $r)
                    <tr>
                        <td class="max-w-xs truncate font-medium" title="{{ $r->from_path }}">{{ $r->from_path }}</td>
                        <td class="max-w-xs truncate"><a href="{{ \App\Support\Seo\Seo::siteUrl().$r->to_path }}" target="_blank" rel="noopener" class="hover:text-accent">{{ $r->to_path }}</a></td>
                        <td class="whitespace-nowrap text-xs text-muted">{{ $r->status_code === 301 ? 'For good' : 'For now' }}{{ $r->source === 'guide' ? ' · guide renamed' : '' }}</td>
                        <td class="text-right tabular-nums">{{ number_format($r->hits) }}</td>
                        <td class="whitespace-nowrap text-xs text-muted">{{ $r->last_hit_at?->diffForHumans() ?? 'Not yet' }}</td>
                        <td class="text-right"><x-admin.action :url="route('admin.seo.redirects.destroy', $r)" method="DELETE" label="Remove" size="xs" title="Remove this redirect?" body="Visitors to the old address will see “page not found” again." /></td>
                    </tr>
                @endforeach
            </tbody>
        </table></div>
    @endif
</x-admin.card>
@endsection
