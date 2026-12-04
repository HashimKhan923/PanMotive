@extends('layouts.admin')

@section('title', 'SEO School · '.$lesson['title'])

@section('content')
<x-admin.header :title="$lesson['title']" :subtitle="'Lesson '.$number.' of '.$total.' · '.$lesson['minutes'].' min read'" :back="route('admin.seo.school')" />
@include('admin.seo._tabs')

<div class="grid gap-6 xl:grid-cols-3">
    <x-admin.card class="xl:col-span-2">
        <div class="prose-pm max-w-none">{!! $lesson['body'] !!}</div>{{-- fixed lesson text from App\Support\Seo\SeoSchool, not user input --}}

        <div class="mt-8 rounded-2xl bg-surface-2 p-5">
            <p class="text-xs font-semibold uppercase tracking-wide text-accent">Do this now</p>
            <a href="{{ route($lesson['action'][1]) }}" class="btn-accent btn-sm mt-3">{{ $lesson['action'][0] }}</a>
        </div>

        <div class="mt-6 flex flex-wrap items-center justify-between gap-3 border-t border-line/60 pt-5">
            @if ($prev)<a href="{{ route('admin.seo.school.lesson', $prev) }}" class="btn-ghost btn-sm"><x-ui.icon name="arrow-left" class="w-4 h-4" /> Previous</a>@else<span></span>@endif
            <form method="POST" action="{{ route('admin.seo.school.done', $key) }}">
                @csrf
                <button class="{{ $isDone ? 'btn-ghost' : 'btn-accent' }} btn-sm">{{ $isDone ? 'Finished ✓ (undo)' : ($next ? 'Mark as finished, next lesson' : 'Mark as finished') }}</button>
            </form>
        </div>
    </x-admin.card>

    <x-admin.card title="All lessons">
        <ol class="space-y-1.5 text-sm">
            @foreach ($lessons as $k => $l)
                <li><a href="{{ route('admin.seo.school.lesson', $k) }}" @class(['block rounded-lg px-2 py-1 hover:bg-surface-2', 'font-semibold text-accent' => $k === $key, 'text-muted' => $k !== $key])>{{ $loop->iteration }}. {{ $l['title'] }}</a></li>
            @endforeach
        </ol>
    </x-admin.card>
</div>
@endsection
