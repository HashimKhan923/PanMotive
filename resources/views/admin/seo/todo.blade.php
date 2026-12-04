@extends('layouts.admin')

@section('title', 'SEO · To-Do')

@section('content')
@php
    $done = $tasks->whereNotNull('done_at')->count();
    $total = $tasks->count();
@endphp
<x-admin.header title="SEO · This week's to-do" subtitle="The {{ \App\Services\Seo\WeeklyTodo::SIZE }} most useful SEO jobs for this week, picked every Monday from your Google numbers, Site Health, shopper searches and listings. Do them in order; each one takes 5–20 minutes.">
    <x-admin.action :url="route('admin.seo.todo.refresh')" label="Give me different jobs" size="sm" title="Pick new jobs?" body="Unfinished jobs are swapped for fresh ones. Jobs you finished stay on the list." />
</x-admin.header>
@include('admin.seo._tabs')

<div class="mb-6 grid gap-4 sm:grid-cols-3">
    <div class="adm-card p-5">
        <p class="text-xs font-medium text-muted">Week of {{ now()->startOfWeek()->format('M j') }}</p>
        <p class="mt-1 text-3xl font-bold tabular-nums">{{ $done }}<span class="text-lg font-medium text-muted">/{{ $total }}</span></p>
        <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-surface-2"><div class="h-full rounded-full bg-chart transition-all" style="width: {{ $total ? round($done / $total * 100) : 0 }}%"></div></div>
        <p class="mt-2 text-xs text-muted">{{ $total && $done === $total ? 'All done for this week. Great work.' : 'jobs finished' }}</p>
    </div>
    <x-admin.card title="Recent weeks" class="sm:col-span-2">
        @if ($history->count() > 1)
            <x-admin.bars :rows="$history->map(fn ($h) => ['label' => 'Week of '.$h['week']->format('M j').' ('.$h['done'].' of '.$h['total'].')', 'value' => $h['done']])->all()" />
        @else
            <p class="text-sm text-muted">Your progress over the weeks shows here.</p>
        @endif
    </x-admin.card>
</div>

@if ($tasks->isEmpty())
    <x-admin.card><x-admin.empty icon="check" title="Nothing to do this week" text="Panmotive found no SEO jobs right now. Check back next Monday." /></x-admin.card>
@else
    <ol class="space-y-3">
        @foreach ($tasks as $i => $task)
            <li @class(['adm-card flex flex-col gap-3 p-5 sm:flex-row sm:items-start', 'opacity-60' => $task->done_at])>
                <form method="POST" action="{{ route('admin.seo.todo.done', $task) }}" class="shrink-0">
                    @csrf
                    <button title="{{ $task->done_at ? 'Mark as not done' : 'Mark as done' }}" aria-label="{{ $task->done_at ? 'Mark as not done' : 'Mark as done' }}"
                            @class(['grid h-7 w-7 place-items-center rounded-full border-2 transition', 'border-emerald-500 bg-emerald-500 text-white' => $task->done_at, 'border-line hover:border-accent' => ! $task->done_at])>
                        @if ($task->done_at)<x-ui.icon name="check" class="w-4 h-4" />@else<span class="text-xs font-bold text-muted">{{ $i + 1 }}</span>@endif
                    </button>
                </form>
                <div class="min-w-0 flex-1">
                    <p @class(['text-sm font-semibold', 'line-through' => $task->done_at])>{{ $task->title }}</p>
                    <p class="mt-1 text-sm text-muted">{{ $task->body }}</p>
                    @if ($task->done_at)<p class="mt-1 text-xs text-muted">Done {{ $task->done_at->diffForHumans() }}</p>@endif
                </div>
                @if ($task->url && ! $task->done_at)
                    <a href="{{ $task->url }}" class="btn-accent btn-sm shrink-0" @if (! str_contains($task->url, '://admin.') && ! str_contains($task->url, '/admin')) target="_blank" rel="noopener" @endif>{{ $task->action ?: 'Open' }}</a>
                @endif
            </li>
        @endforeach
    </ol>
@endif
@endsection
