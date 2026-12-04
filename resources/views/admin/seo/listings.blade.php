@extends('layouts.admin')

@section('title', 'SEO · Listings')

@section('content')
@php($onGoogle = max(0, $total - $hiddenCount))
@php($pct = $total ? (int) round($onGoogle / $total * 100) : 100)

<x-admin.header title="SEO · Listings" subtitle="Sellers fill in the facts; Panmotive writes what Google sees. A live listing is only offered to Google once it has a photo, a real description, a category and its vehicle fitment (or is marked universal). Listings that fall short still sell here — they just wait until they're complete." />
@include('admin.seo._tabs')

<div class="mb-6 grid gap-4 sm:grid-cols-3">
    <x-admin.stat label="Live listings" :value="number_format($total)" />
    <x-admin.stat label="On Google" :value="number_format($onGoogle).' ('.$pct.'%)'" />
    <x-admin.stat label="Waiting for the seller" :value="number_format($hiddenCount)" />
</div>

<div class="mb-6 grid gap-6 lg:grid-cols-2">
    <x-admin.card title="Why listings are held back" subtitle="One listing can have more than one reason.">
        @forelse ($reasons as $r)
            <div class="flex items-center justify-between border-b border-line/60 py-2 text-sm last:border-0">
                <span>{{ $r['label'] }}</span><span class="font-semibold tabular-nums">{{ number_format($r['count']) }}</span>
            </div>
        @empty
            <x-admin.empty icon="check" title="Every live listing is on Google" text="Nothing to fix right now." />
        @endforelse
    </x-admin.card>

    <x-admin.card title="What you can do">
        <ul class="list-disc space-y-2 pl-5 text-sm text-muted">
            <li>Click <strong>Remind</strong> next to a store below. They get a friendly email and a notice in their portal with a link straight to the listings that need work (at most once a week per store).</li>
            <li>Sellers also see a "Not on Google" badge on each listing and a checklist when they open it, so most fix it themselves.</li>
            <li>Titles in CAPITALS or full of sales words are cleaned automatically for Google — the list at the bottom is just for a quick look.</li>
        </ul>
    </x-admin.card>
</div>

<x-admin.card title="Stores with listings waiting" subtitle="Most listings to fix first." flush class="mb-6">
    @if ($sellers->isEmpty())
        <x-admin.empty icon="check" title="No store has listings waiting" text="" />
    @else
        <table class="adm-table">
            <thead><tr><th>Store</th><th>Waiting</th><th>Main reason</th><th></th></tr></thead>
            <tbody>
                @foreach ($sellers as $s)
                    <tr>
                        <td>
                            @if ($s['profile'] && auth()->user()->can('sellers.approve'))<a href="{{ route('admin.sellers.show', $s['profile']) }}" class="font-medium hover:text-accent">{{ $s['profile']->business_name }}</a>@elseif ($s['profile'])<span class="font-medium">{{ $s['profile']->business_name }}</span>@else<span class="text-muted">Seller #{{ $s['seller_id'] }}</span>@endif
                        </td>
                        <td class="tabular-nums">{{ number_format($s['hidden']) }} <span class="text-xs text-muted">of {{ number_format($s['live']) }}</span></td>
                        <td class="text-muted">{{ \App\Support\Seo\ListingSeo::ISSUE_LABELS[$s['top']] ?? '—' }}</td>
                        <td class="whitespace-nowrap text-right">
                            @if ($s['reminded'])
                                <span class="text-xs text-muted">Reminded {{ \Illuminate\Support\Carbon::parse($s['reminded'])->diffForHumans() }}</span>
                            @elseif ($s['profile'])
                                <x-admin.action :url="route('admin.seo.remind', $s['profile'])" label="Remind" size="xs" :title="'Remind '.$s['profile']->business_name"
                                    body="They'll get an email and a portal notice listing how many listings aren't on Google, with a link to fix them." />
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</x-admin.card>

<x-admin.card title="Titles worth a look" subtitle="Shouting (CAPITALS), sales words or very long. Google already gets a cleaned version." flush>
    @if ($spam->isEmpty())
        <x-admin.empty icon="check" title="No spammy titles" text="" />
    @else
        <table class="adm-table">
            <thead><tr><th>Title</th><th>Store</th><th>Google sees</th></tr></thead>
            <tbody>
                @foreach ($spam as $p)
                    <tr>
                        <td class="max-w-md">@can('catalog.manage')<a href="{{ route('admin.products.show', $p) }}" class="line-clamp-2 hover:text-accent">{{ $p->title }}</a>@else<span class="line-clamp-2">{{ $p->title }}</span>@endcan</td>
                        <td class="text-muted">{{ $p->seller?->sellerProfile?->business_name }}</td>
                        <td class="max-w-md text-xs text-muted">{{ \App\Support\Seo\ListingSeo::cleanTitle($p->title) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</x-admin.card>
@endsection
