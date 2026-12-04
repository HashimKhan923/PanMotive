@extends('layouts.admin')

@section('title', 'SEO · School')

@section('content')
@php($doneCount = count(array_intersect(array_keys($lessons), $done)))
<x-admin.header title="SEO School" subtitle="Short lessons in plain English, written for Panmotive. Each takes 3–5 minutes and ends with one thing to do right away." />
@include('admin.seo._tabs')

<div class="mb-6 adm-card p-5">
    <div class="flex items-center justify-between gap-3">
        <p class="text-sm font-semibold">{{ $doneCount }} of {{ count($lessons) }} lessons finished</p>
        <p class="text-xs text-muted">About {{ array_sum(array_column($lessons, 'minutes')) }} minutes in total</p>
    </div>
    <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-surface-2"><div class="h-full rounded-full bg-chart" style="width: {{ round($doneCount / max(1, count($lessons)) * 100) }}%"></div></div>
</div>

<ol class="grid gap-3 md:grid-cols-2">
    @foreach ($lessons as $key => $l)
        @php($isDone = in_array($key, $done, true))
        <li>
            <a href="{{ route('admin.seo.school.lesson', $key) }}" class="adm-card flex h-full items-start gap-4 p-5 transition hover:border-accent/40">
                <span @class(['grid h-8 w-8 shrink-0 place-items-center rounded-full text-sm font-bold', 'bg-emerald-500 text-white' => $isDone, 'bg-surface-2' => ! $isDone])>
                    @if ($isDone)<x-ui.icon name="check" class="w-4 h-4" />@else{{ $loop->iteration }}@endif
                </span>
                <span class="min-w-0">
                    <span class="block text-sm font-semibold">{{ $l['title'] }}</span>
                    <span class="mt-0.5 block text-xs text-muted">{{ $l['summary'] }} · {{ $l['minutes'] }} min</span>
                </span>
            </a>
        </li>
    @endforeach
</ol>
@endsection
