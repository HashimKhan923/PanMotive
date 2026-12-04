@extends('layouts.admin')

@section('title', 'SEO · Reports')

@section('content')
<x-admin.header title="SEO · Monthly reports" subtitle="A one-page summary of each month: Google clicks and rankings, what improved, Site Health, the work done, and three things to focus on next. Made by itself on the 3rd of every month." />
@include('admin.seo._tabs')

<div class="grid gap-6 xl:grid-cols-3">
    <x-admin.card title="Saved reports" flush class="xl:col-span-2">
        @if ($reports->isEmpty())
            <x-admin.empty icon="chart" title="No reports yet" text="The first one is made on the 3rd of next month. You can make one now with the buttons on the right." />
        @else
            <div class="overflow-x-auto"><table class="adm-table">
                <thead><tr><th>Month</th><th class="text-right">Google clicks</th><th class="text-right">Site Health</th><th class="text-right">Guides</th><th></th></tr></thead>
                <tbody>
                    @foreach ($reports as $r)
                        <tr>
                            <td class="font-medium"><a href="{{ route('admin.seo.reports.show', $r->month) }}" class="hover:text-accent">{{ $r->data['month'] }}</a></td>
                            <td class="text-right tabular-nums">{{ isset($r->data['google']['now']) ? number_format($r->data['google']['now']['clicks']) : '—' }}</td>
                            <td class="text-right tabular-nums">{{ $r->data['site']['health'] ?? '—' }}</td>
                            <td class="text-right tabular-nums">{{ count($r->data['site']['guides'] ?? []) }}</td>
                            <td class="text-right"><a href="{{ route('admin.seo.reports.show', $r->month) }}" class="btn-ghost btn-sm">Open</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </x-admin.card>

    <div class="space-y-6">
        <x-admin.card title="Make a report now">
            <div class="flex flex-wrap gap-2">
                <form method="POST" action="{{ route('admin.seo.reports.build') }}">@csrf<input type="hidden" name="which" value="last"><button class="btn-accent btn-sm">Last month</button></form>
                <form method="POST" action="{{ route('admin.seo.reports.build') }}">@csrf<input type="hidden" name="which" value="current"><button class="btn-ghost btn-sm">This month so far</button></form>
            </div>
        </x-admin.card>
        <x-admin.card title="Email me the report">
            <form method="POST" action="{{ route('admin.seo.reports.email') }}" class="space-y-3">
                @csrf
                <input type="email" name="report_email" value="{{ old('report_email', $email) }}" placeholder="you@panmotive.com" class="input w-full text-sm" aria-label="Email address for the monthly report">
                <p class="text-xs text-muted">Sent on the 3rd of each month. Leave empty to stop the emails.</p>
                <button class="btn-ghost btn-sm">Save</button>
            </form>
        </x-admin.card>
    </div>
</div>
@endsection
