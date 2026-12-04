@extends('layouts.admin')

@section('title', $guide->exists ? 'SEO · Edit guide' : 'SEO · New guide')

@section('content')
<x-admin.header :title="$guide->exists ? $guide->title : 'New guide'" :subtitle="$guide->exists ? ($guide->isPublished() ? 'Live at /guides/'.$guide->slug : 'Draft, not on the shop yet') : 'Write it yourself or press “Write a draft for me”, then check every fact before publishing.'" :back="route('admin.seo.guides')">
    @if ($guide->exists)
        <a href="{{ route('admin.seo.guides.preview', $guide) }}" target="_blank" rel="noopener" class="btn-ghost btn-sm"><x-ui.icon name="external" class="w-4 h-4" /> Preview</a>
    @endif
</x-admin.header>
@include('admin.seo._tabs')

<div class="grid gap-6 xl:grid-cols-3"
     x-data="guideEditor(@js([
        'title' => old('title', $guide->title ?? ''), 'seoTitle' => old('seo_title', $guide->seo_title ?? ''),
        'excerpt' => old('excerpt', $guide->excerpt ?? ''), 'keyword' => old('focus_keyword', $guide->focus_keyword ?? ''),
        'body' => old('body', $guide->body ?? ''), 'partsPath' => old('parts_path', $guide->parts_path ?? ''),
        'hasCover' => (bool) $guide->cover_path, 'draftUrl' => route('admin.seo.guides.draft'),
     ]))">
    <form method="POST" action="{{ $guide->exists ? route('admin.seo.guides.update', $guide) : route('admin.seo.guides.store') }}" enctype="multipart/form-data" class="space-y-5 xl:col-span-2" id="guide-form">
        @csrf
        @if ($guide->exists) @method('PATCH') @endif

        <x-admin.card title="The guide">
            <div class="space-y-5">
                <div>
                    <label class="label" for="g-title">Title (the heading on the page)</label>
                    <input id="g-title" name="title" x-model="title" required maxlength="160" class="input w-full" placeholder="How to install LED tail lights on a 2018 Camry">
                </div>
                <div>
                    <label class="label" for="g-kw">Main search words</label>
                    <input id="g-kw" name="focus_keyword" x-model="keyword" maxlength="120" class="input w-full" placeholder="camry led tail lights install">
                    <p class="mt-1 text-xs text-muted">The words you want this guide to be found for on Google. The checklist uses them.</p>
                </div>
                <div>
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <label class="label !mb-0" for="g-body">Article</label>
                        @if ($aiReady)
                            <button type="button" class="btn-ghost btn-sm" @click="draft()" :disabled="drafting || !title">
                                <x-ui.icon name="sparkles" class="w-4 h-4" /> <span x-text="drafting ? 'Writing… (up to a minute)' : 'Write a draft for me'"></span>
                            </button>
                        @endif
                    </div>
                    <p class="mt-1 text-xs text-muted">Use “Heading” for each section. Short paragraphs and lists are easiest to read.</p>
                    <input id="g-body" type="hidden" name="body" value="{{ old('body', $guide->body) }}">
                    <trix-editor input="g-body" x-ref="editor" @trix-change="body = $event.target.value" class="trix-content input mt-2 !h-auto !min-h-[24rem]"></trix-editor>
                    <p class="mt-2 text-xs text-rose-600 dark:text-rose-400" x-show="error" x-text="error" x-cloak></p>
                    <p class="mt-2 text-xs text-muted" x-show="drafted" x-cloak>Draft filled in. Read every line, correct anything that isn't right for your parts, then save.</p>
                </div>
            </div>
        </x-admin.card>

        <x-admin.card title="Google and sharing">
            <div class="space-y-5">
                <div>
                    <label class="label" for="g-seo">Google title <span class="font-normal text-muted">(optional: uses the title above when empty)</span></label>
                    <input id="g-seo" name="seo_title" x-model="seoTitle" maxlength="120" class="input w-full">
                    <p class="mt-1 text-xs text-muted"><span x-text="googleTitle().length"></span> characters · aim for 30–65.</p>
                </div>
                <div>
                    <label class="label" for="g-ex">Google description</label>
                    <textarea id="g-ex" name="excerpt" x-model="excerpt" rows="3" maxlength="300" class="input w-full"></textarea>
                    <p class="mt-1 text-xs text-muted"><span x-text="excerpt.length"></span> characters · aim for 70–160. Also shown on the guide's card.</p>
                </div>
                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <label class="label" for="g-slug">Web address</label>
                        <div class="flex items-center gap-1 text-sm"><span class="text-muted">/guides/</span><input id="g-slug" name="slug" value="{{ old('slug', $guide->slug) }}" maxlength="120" pattern="[a-z0-9-]*" class="input w-full" placeholder="made from the title"></div>
                    </div>
                    <div>
                        <label class="label" for="g-parts">Parts to show under the guide</label>
                        <input id="g-parts" name="parts_path" x-model="partsPath" list="g-parts-list" class="input w-full" placeholder="/parts/toyota/camry/tail-lights">
                        <datalist id="g-parts-list">@foreach ($partPages as $p)<option value="{{ $p['path'] }}">{{ $p['label'] }} ({{ $p['count'] }})</option>@endforeach</datalist>
                    </div>
                </div>
                <div>
                    <label class="label" for="g-cover">Cover picture <span class="font-normal text-muted">(at least 800 × 400)</span></label>
                    @if ($guide->coverUrl())
                        <div class="mb-2 flex items-center gap-3"><img src="{{ $guide->coverUrl() }}" alt="" class="h-16 w-28 rounded-lg object-cover"><label class="flex items-center gap-1.5 text-xs"><input type="checkbox" name="remove_cover" value="1" class="rounded"> Remove</label></div>
                    @endif
                    <input id="g-cover" type="file" name="cover" accept="image/jpeg,image/png,image/webp" class="input w-full text-sm" @change="hasCover = $event.target.files.length > 0 || hasCover">
                </div>
            </div>
        </x-admin.card>

        <div class="flex flex-wrap items-center gap-2">
            <button name="status" value="published" class="btn-accent">{{ $guide->isPublished() ? 'Save' : 'Publish' }}</button>
            <button name="status" value="draft" class="btn-ghost">{{ $guide->isPublished() ? 'Unpublish (back to draft)' : 'Save draft' }}</button>
        </div>
    </form>

    <div class="space-y-5">
        <x-admin.card title="How it looks on Google">
            <div class="rounded-xl border border-line bg-white p-4 text-left font-[arial,sans-serif]">
                <p class="truncate text-xs text-[#4d5156]">panmotive.com › guides</p>
                <p class="mt-1 line-clamp-1 text-lg leading-snug text-[#1a0dab]" x-text="(googleTitle() || 'Your guide title') + ' | Panmotive'"></p>
                <p class="mt-1 line-clamp-2 text-[13px] leading-snug text-[#4d5156]" x-text="excerpt || 'Write a short description…'"></p>
            </div>
        </x-admin.card>

        <x-admin.card title="Checklist">
            <p class="mb-3 text-sm"><span class="text-2xl font-bold tabular-nums" x-text="checks().filter(c => c.ok).length"></span> <span class="text-muted">of <span x-text="checks().length"></span> done</span></p>
            <ul class="space-y-2 text-sm">
                <template x-for="c in checks()" :key="c.text">
                    <li class="flex items-start gap-2">
                        <span class="mt-0.5 grid h-4 w-4 shrink-0 place-items-center rounded-full text-[10px] font-bold" :class="c.ok ? 'bg-emerald-500 text-white' : 'bg-surface-2 text-muted'" x-text="c.ok ? '✓' : ''"></span>
                        <span :class="c.ok ? '' : 'text-muted'" x-text="c.text"></span>
                    </li>
                </template>
            </ul>
        </x-admin.card>

        @if ($guide->exists)
            <x-admin.card title="Delete">
                <x-admin.action :url="route('admin.seo.guides.destroy', $guide)" method="DELETE" label="Delete this guide" tone="danger" size="xs" title="Delete this guide?" body="It disappears from the shop straight away. This can't be undone." />
            </x-admin.card>
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script @nonce>
    document.addEventListener('alpine:init', () => {
        Alpine.data('guideEditor', (cfg) => ({
            title: cfg.title, seoTitle: cfg.seoTitle, excerpt: cfg.excerpt, keyword: cfg.keyword, body: cfg.body,
            partsPath: cfg.partsPath, hasCover: cfg.hasCover, drafting: false, drafted: false, error: '',
            googleTitle() { return (this.seoTitle || this.title || '').trim(); },
            text() { const d = document.createElement('div'); d.innerHTML = this.body || ''; return (d.textContent || '').trim(); },
            words() { return (this.text().match(/\S+/g) || []).length; },
            has(s) { const k = (this.keyword || '').trim().toLowerCase(); return k !== '' && (s || '').toLowerCase().includes(k); },
            checks() {
                const t = this.googleTitle(), words = this.words(), h2 = ((this.body || '').match(/<h[12][\s>]/g) || []).length;
                const firstPara = this.text().split(/\s+/).slice(0, 120).join(' ');
                return [
                    { ok: (this.keyword || '').trim() !== '', text: 'Main search words chosen' },
                    { ok: this.has(t), text: 'Google title includes the search words' },
                    { ok: t.length >= 30 && t.length <= 65, text: 'Google title is 30–65 characters (now ' + t.length + ')' },
                    { ok: this.excerpt.length >= 70 && this.excerpt.length <= 160, text: 'Description is 70–160 characters (now ' + this.excerpt.length + ')' },
                    { ok: this.has(this.excerpt), text: 'Description includes the search words' },
                    { ok: this.has(firstPara), text: 'Search words appear near the start of the article' },
                    { ok: words >= 600, text: 'Article has 600+ words (now ' + words + ')' },
                    { ok: h2 >= 3, text: 'At least 3 section headings (now ' + h2 + ')' },
                    { ok: (this.partsPath || '').trim() !== '', text: 'Matching parts are shown under the guide' },
                    { ok: this.hasCover, text: 'Cover picture added' },
                ];
            },
            async draft() {
                this.drafting = true; this.error = ''; this.drafted = false;
                try {
                    const res = await fetch(cfg.draftUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                        body: JSON.stringify({ title: this.title, keyword: this.keyword, parts_path: this.partsPath }),
                    });
                    const data = await res.json();
                    if (!res.ok) { this.error = data.message || 'Something went wrong. Try again.'; return; }
                    this.seoTitle = data.seo_title; this.excerpt = data.excerpt;
                    this.$refs.editor.editor.loadHTML(data.body);
                    this.body = data.body;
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
