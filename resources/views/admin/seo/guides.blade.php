@extends('layouts.admin')

@section('title', 'SEO · Guides')

@section('content')
<x-admin.header title="SEO · Guides" subtitle="Helpful how-to articles on panmotive.com/guides. People search for answers, not just parts. A good guide brings them in from Google and sends them to the matching parts.">
    <a href="{{ route('admin.seo.guides.create') }}" class="btn-accent btn-sm"><x-ui.icon name="plus" class="w-4 h-4" /> New guide</a>
</x-admin.header>
@include('admin.seo._tabs')

<div class="grid gap-6 xl:grid-cols-3">
    <x-admin.card :title="$guides->count().' '.\Illuminate\Support\Str::plural('guide', $guides->count())" flush class="xl:col-span-2">
        @if ($guides->isEmpty())
            <x-admin.empty icon="list" title="No guides yet" text="Pick an idea on the right, or click “New guide”. One good guide a week is a great pace." />
        @else
            <div class="overflow-x-auto"><table class="adm-table">
                <thead><tr><th>Guide</th><th>Status</th><th class="text-right">Words</th><th>Updated</th><th></th></tr></thead>
                <tbody>
                    @foreach ($guides as $g)
                        <tr>
                            <td class="max-w-md"><a href="{{ route('admin.seo.guides.edit', $g) }}" class="font-medium hover:text-accent">{{ $g->title }}</a>
                                @if ($g->isPublished())<a href="{{ route('guides.show', $g->slug) }}" target="_blank" rel="noopener" class="block truncate text-xs text-muted hover:text-accent">/guides/{{ $g->slug }}</a>@endif</td>
                            <td>@if ($g->isPublished())<x-admin.status value="published" label="Live" />@else<x-admin.status value="draft" label="Draft" />@endif</td>
                            <td class="text-right tabular-nums text-muted">{{ number_format(str_word_count($g->plainText())) }}</td>
                            <td class="whitespace-nowrap text-xs text-muted">{{ $g->updated_at->diffForHumans() }}</td>
                            <td class="text-right"><a href="{{ route('admin.seo.guides.edit', $g) }}" class="btn-ghost btn-sm">Edit</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </x-admin.card>

    <x-admin.card title="Guide ideas for you" subtitle="From real searches, then buying guides for your biggest parts pages.">
        @forelse ($ideas as $idea)
            <div class="border-b border-line/60 py-3 first:pt-0 last:border-0 last:pb-0">
                <p class="text-sm font-medium">{{ $idea['title'] }}</p>
                <p class="mt-0.5 text-xs text-muted">{{ $idea['why'] }}</p>
                <a href="{{ route('admin.seo.guides.create', array_filter(['title' => $idea['title'], 'keyword' => $idea['keyword'], 'parts_path' => $idea['parts_path']])) }}" class="mt-1.5 inline-flex items-center gap-1 text-xs font-semibold text-accent hover:underline">Write this guide <x-ui.icon name="arrow-right" class="w-3.5 h-3.5" /></a>
            </div>
        @empty
            <p class="text-sm text-muted">Ideas appear as shoppers search and listings grow.</p>
        @endforelse
    </x-admin.card>
</div>
@endsection
