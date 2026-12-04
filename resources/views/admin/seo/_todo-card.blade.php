{{-- This week's SEO jobs, for the SEO dashboard. --}}
@php($todoTasks = app(\App\Services\Seo\WeeklyTodo::class)->current())
<x-admin.card title="This week's to-do">
    <p class="text-3xl font-bold tabular-nums">{{ $todoTasks->whereNotNull('done_at')->count() }}<span class="text-base font-medium text-muted">/{{ $todoTasks->count() }} done</span></p>
    @if ($next = $todoTasks->whereNull('done_at')->first())
        <p class="mt-2 text-xs text-muted">Next: {{ \Illuminate\Support\Str::limit($next->title, 90) }}</p>
    @endif
    <a href="{{ route('admin.seo.todo') }}" class="mt-3 inline-flex items-center gap-1 text-xs font-semibold text-accent hover:underline">Open To-Do <x-ui.icon name="arrow-right" class="w-3.5 h-3.5" /></a>
</x-admin.card>
