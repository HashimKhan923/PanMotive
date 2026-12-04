@extends('layouts.admin')

@section('title', 'SEO · Pages')

@section('content')
<x-admin.header title="SEO · Pages" subtitle="Pages Panmotive builds by itself from live listings: one for every make, model, model year and part type (like “2018 Honda Civic headlights”), every category and every brand. They appear and disappear on their own as listings come and go. Open the important ones to write your own words." />
@include('admin.seo._tabs')

<div class="mb-6 grid gap-4 sm:grid-cols-3">
    <x-admin.stat label="Pages right now" :value="number_format($totals['pages'])" />
    <x-admin.stat label="Offered to Google" :value="number_format($totals['google'])" :hint="'Pages with '.$min.'+ listings'" />
    <x-admin.stat label="With your own words" :value="number_format($totals['custom'])" />
</div>

<x-admin.card class="mb-6" title="Where to start">
    <ul class="list-disc space-y-1.5 pl-5 text-sm text-muted">
        <li>Edit the pages at the <strong class="text-fg">top of this list</strong> first: they have the most parts, so they are the most likely to rank.</li>
        <li>Once Google is connected (Dashboard tab), also edit pages whose searches show up under “Almost on page 1”.</li>
        <li>You don't have to edit anything. Every page already has good automatic text. Your own words just help the important ones stand out.</li>
    </ul>
</x-admin.card>

<x-admin.filters :search="$q" placeholder="Find a page (e.g. civic, headlights)">
    <select name="type" class="input h-9 !py-0 text-[13px]" aria-label="Kind of page">
        <option value="">All kinds</option>
        @foreach (\App\Support\Seo\Landing::TYPES as $k => $label)<option value="{{ $k }}" @selected($type === $k)>{{ $label }}</option>@endforeach
    </select>
    <label class="flex items-center gap-1.5 text-[13px]"><input type="checkbox" name="custom" value="1" @checked(request()->boolean('custom')) class="rounded"> Only edited</label>
</x-admin.filters>

<x-admin.card flush>
    @if ($list->isEmpty())
        <x-admin.empty icon="search" title="No pages found" text="Pages appear when live listings have vehicle fitment, a category or a brand." />
    @else
        <div class="overflow-x-auto"><table class="adm-table">
            <thead><tr><th>Page</th><th>Kind</th><th class="text-right">Listings</th><th>On Google</th><th>Text</th><th></th></tr></thead>
            <tbody>
                @foreach ($list as $p)
                    <tr>
                        <td class="max-w-md">
                            <a href="{{ route('admin.seo.pages.edit', ['path' => $p['path']]) }}" class="font-medium hover:text-accent">{{ $p['label'] }}</a>
                            <a href="{{ $site.$p['path'] }}" target="_blank" rel="noopener" class="block truncate text-xs text-muted hover:text-accent">{{ $p['path'] }}</a>
                        </td>
                        <td class="whitespace-nowrap text-muted">{{ \App\Support\Seo\Landing::TYPES[$p['type']] }}</td>
                        <td class="text-right tabular-nums">{{ number_format($p['count']) }}</td>
                        <td>@if ($p['count'] >= $min)<x-admin.status value="on" label="Yes" />@else<x-admin.status value="none" label="Needs {{ $min }}+ listings" />@endif</td>
                        <td>@if (isset($custom[$p['path']]))<x-admin.status value="info" label="Your words" />@else<span class="text-xs text-muted">Automatic</span>@endif</td>
                        <td class="text-right"><a href="{{ route('admin.seo.pages.edit', ['path' => $p['path']]) }}" class="btn-ghost btn-sm">Edit</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table></div>
        <div class="border-t border-line/60 px-5 py-3">{{ $list->links() }}</div>
    @endif
</x-admin.card>
@endsection
