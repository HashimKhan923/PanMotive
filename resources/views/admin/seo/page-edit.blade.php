@extends('layouts.admin')

@section('title', 'SEO · Edit page')

@section('content')
@php($site = \App\Support\Seo\Seo::siteUrl())
<x-admin.header :title="ucfirst($landing->keyword())" :subtitle="\App\Support\Seo\Landing::TYPES[$landing->type].' page · '.number_format($count).' live '.\Illuminate\Support\Str::plural('listing', $count)" :back="route('admin.seo.pages')">
    <a href="{{ $landing->url() }}" target="_blank" rel="noopener" class="btn-ghost btn-sm"><x-ui.icon name="external" class="w-4 h-4" /> Open page</a>
</x-admin.header>
@include('admin.seo._tabs')

@unless ($indexable)
    <div class="mb-6 rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-700 dark:text-amber-300">
        This page has only {{ $count }} {{ \Illuminate\Support\Str::plural('listing', $count) }}, so it is kept away from Google until it has {{ $min }}. You can still prepare its text now.
    </div>
@endunless

<div class="grid gap-6 xl:grid-cols-3"
     x-data="seoPageEditor(@js([
        'title' => $own?->title ?? '', 'description' => $own?->meta_description ?? '', 'heading' => $own?->heading ?? '', 'intro' => $own?->intro ?? '',
        'auto' => $auto, 'focus' => $landing->focus(), 'url' => $landing->url(), 'path' => $landing->path(),
        'draftUrl' => route('admin.seo.pages.draft'),
     ]))">
    <form method="POST" action="{{ route('admin.seo.pages.update') }}" class="space-y-5 xl:col-span-2">
        @csrf
        <input type="hidden" name="path" value="{{ $landing->path() }}">

        <x-admin.card title="Your words" subtitle="Leave a box empty to keep the automatic text (shown in gray inside it).">
            <div class="space-y-5">
                <div>
                    <label class="label" for="sp-title">Google title <span class="font-normal text-muted">(the blue headline in Google)</span></label>
                    <input id="sp-title" name="title" x-model="title" maxlength="120" class="input mt-1 w-full" :placeholder="auto.title">
                    <p class="mt-1 text-xs text-muted"><span x-text="eff('title').length"></span> characters · aim for 30–65. “ | Panmotive” is added for you.</p>
                </div>
                <div>
                    <label class="label" for="sp-desc">Google description <span class="font-normal text-muted">(the gray text under the headline)</span></label>
                    <textarea id="sp-desc" name="meta_description" x-model="description" rows="3" maxlength="300" class="input mt-1 w-full" :placeholder="auto.description"></textarea>
                    <p class="mt-1 text-xs text-muted"><span x-text="eff('description').length"></span> characters · aim for 70–160.</p>
                </div>
                <div>
                    <label class="label" for="sp-heading">Main heading on the page</label>
                    <input id="sp-heading" name="heading" x-model="heading" maxlength="120" class="input mt-1 w-full" :placeholder="auto.heading">
                </div>
                <div>
                    <label class="label" for="sp-intro">Intro text <span class="font-normal text-muted">(shown above the parts; leave an empty line between paragraphs)</span></label>
                    <textarea id="sp-intro" name="intro" x-model="intro" rows="9" maxlength="6000" class="input mt-1 w-full" :placeholder="auto.intro"></textarea>
                    <p class="mt-1 text-xs text-muted"><span x-text="words(eff('intro'))"></span> words · aim for 100–250. Write for a car owner: what fits, what to check, why buy here.</p>
                </div>
            </div>
            <div class="mt-6 flex flex-wrap items-center gap-2 border-t border-line/60 pt-4">
                <button class="btn-accent btn-sm">Save</button>
                @if ($aiReady)
                    <button type="button" class="btn-ghost btn-sm" @click="draft()" :disabled="drafting">
                        <x-ui.icon name="sparkles" class="w-4 h-4" /> <span x-text="drafting ? 'Writing…' : 'Write a draft for me'"></span>
                    </button>
                @endif
                <button type="button" class="btn-ghost btn-sm" x-show="title || description || heading || intro" @click="title = description = heading = intro = ''">Clear (use automatic text)</button>
                <p class="w-full text-xs text-rose-600 dark:text-rose-400" x-show="error" x-text="error" x-cloak></p>
                <p class="w-full text-xs text-muted" x-show="drafted" x-cloak>Draft filled in. Read it, change anything that isn't true, then click Save.</p>
            </div>
        </x-admin.card>
    </form>

    <div class="space-y-5">
        <x-admin.card title="How it looks on Google">
            <div class="rounded-xl border border-line bg-white p-4 font-[arial,sans-serif] text-left dark:bg-white">
                <p class="truncate text-xs text-[#202124]">panmotive.com <span class="text-[#4d5156]" x-text="'› ' + path.replace(/^\//, '').split('/').join(' › ')"></span></p>
                <p class="mt-1 line-clamp-1 text-lg leading-snug text-[#1a0dab]" x-text="(eff('title') + ' | Panmotive')"></p>
                <p class="mt-1 line-clamp-2 text-[13px] leading-snug text-[#4d5156]" x-text="eff('description')"></p>
            </div>
        </x-admin.card>

        <x-admin.card title="Checklist" :subtitle="'Words this page should rank for: '.implode(' + ', $landing->focus())">
            <p class="mb-3 text-sm"><span class="text-2xl font-bold tabular-nums" x-text="checks().filter(c => c.ok).length"></span> <span class="text-muted">of <span x-text="checks().length"></span> done</span></p>
            <ul class="space-y-2 text-sm">
                <template x-for="c in checks()" :key="c.text">
                    <li class="flex items-start gap-2">
                        <span class="mt-0.5 grid h-4 w-4 shrink-0 place-items-center rounded-full text-[10px] font-bold"
                              :class="c.ok ? 'bg-emerald-500 text-white' : 'bg-surface-2 text-muted'" x-text="c.ok ? '✓' : ''"></span>
                        <span :class="c.ok ? '' : 'text-muted'" x-text="c.text"></span>
                    </li>
                </template>
            </ul>
        </x-admin.card>

        <x-admin.card title="Facts about this page">
            <dl class="space-y-1.5 text-xs">
                <div class="flex justify-between gap-3"><dt class="text-muted">Live listings</dt><dd class="font-medium tabular-nums">{{ number_format($stats['count']) }}</dd></div>
                @if ($stats['min'] !== null)<div class="flex justify-between gap-3"><dt class="text-muted">Prices</dt><dd class="font-medium tabular-nums">${{ number_format($stats['min'], 2) }} – ${{ number_format($stats['max'], 2) }}</dd></div>@endif
                <div class="flex justify-between gap-3"><dt class="text-muted">Sellers</dt><dd class="font-medium tabular-nums">{{ $stats['sellers'] }}</dd></div>
                @if ($stats['categories'])<div class="flex justify-between gap-3"><dt class="text-muted">Popular</dt><dd class="text-right font-medium">{{ implode(', ', $stats['categories']) }}</dd></div>@endif
                @if ($stats['years'])<div class="flex justify-between gap-3"><dt class="text-muted">Years</dt><dd class="font-medium tabular-nums">{{ $stats['years'][0] }}–{{ $stats['years'][1] }}</dd></div>@endif
            </dl>
            @if ($own)<p class="mt-3 text-xs text-muted">Last edited {{ $own->updated_at->diffForHumans() }}.</p>@endif
        </x-admin.card>
    </div>
</div>
@endsection

@push('scripts')
<script @nonce>
    document.addEventListener('alpine:init', () => {
        Alpine.data('seoPageEditor', (cfg) => ({
            title: cfg.title, description: cfg.description, heading: cfg.heading, intro: cfg.intro,
            auto: cfg.auto, focus: cfg.focus, path: cfg.path,
            drafting: false, drafted: false, error: '',
            eff(field) { return (this[field] || '').trim() || (this.auto[field] || ''); },
            words(text) { return (text.trim().match(/\S+/g) || []).length; },
            names(text) { const t = text.toLowerCase(); return this.focus.every(f => t.includes(f.toLowerCase())); },
            checks() {
                const t = this.eff('title'), d = this.eff('description'), h = this.eff('heading'), i = this.eff('intro');
                const words = this.focus.join(' + ');
                return [
                    { ok: t.length >= 30 && t.length <= 65, text: 'Title is 30–65 characters (now ' + t.length + ')' },
                    { ok: this.names(t), text: 'Title says “' + words + '”' },
                    { ok: d.length >= 70 && d.length <= 160, text: 'Description is 70–160 characters (now ' + d.length + ')' },
                    { ok: this.names(d), text: 'Description says “' + words + '”' },
                    { ok: this.names(h), text: 'Main heading says “' + words + '”' },
                    { ok: this.words(i) >= 100, text: 'Intro has at least 100 words (now ' + this.words(i) + ')' },
                    { ok: this.names(i), text: 'Intro mentions “' + words + '”' },
                    { ok: t !== t.toUpperCase(), text: 'Title isn’t written in CAPITALS' },
                ];
            },
            async draft() {
                this.drafting = true; this.error = ''; this.drafted = false;
                try {
                    const res = await fetch(cfg.draftUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                        body: JSON.stringify({ path: cfg.path }),
                    });
                    const data = await res.json();
                    if (!res.ok) { this.error = data.message || 'Something went wrong. Try again.'; return; }
                    this.title = data.title; this.description = data.description; this.heading = data.heading; this.intro = data.intro;
                    this.drafted = true;
                } catch (e) {
                    this.error = 'Could not reach the AI writer. Try again.';
                } finally {
                    this.drafting = false;
                }
            },
        }));
    });
</script>
@endpush
