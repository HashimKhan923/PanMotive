{{-- Messages = the app's list and chat (mobile/src/app/messages). Same Livewire component as the desktop page. --}}
@php
    $ago = function ($d) {
        if (! $d) {
            return '';
        }
        $s = (int) $d->diffInSeconds(now(), true);

        return match (true) {
            $s < 60 => 'now', $s < 3600 => intdiv($s, 60).'m', $s < 86400 => intdiv($s, 3600).'h', $s < 604800 => intdiv($s, 86400).'d', default => $d->format('M j'),
        };
    };
@endphp
<div class="md:hidden">
    @forelse ($conversations as $c)
        @php
            $shop = $c->seller?->sellerProfile;
            $name = $shop?->business_name ?? $c->seller?->name ?? 'Seller';
            $last = $c->latestMessage->first();
        @endphp
        <button type="button" wire:key="pc-{{ $c->id }}" wire:click="open({{ $c->id }})" class="pa-convo pa-press">
            <span class="pa-face" style="width: 48px; height: 48px; border-radius: 14px">@if ($shop?->logoUrl())<img src="{{ $shop->logoUrl() }}" alt="">@else{{ mb_strtoupper(mb_substr($name, 0, 1)) }}@endif</span>
            <span class="min-w-0 flex-1 text-left">
                <span class="flex items-baseline justify-between gap-2"><span class="pa-body-s truncate">{{ $name }}</span><span class="pa-muted shrink-0 text-[11px]">{{ $ago($c->last_message_at) }}</span></span>
                @if ($c->product?->title ?? $c->subject)
                    <span class="pa-muted block truncate text-xs">{{ $c->product?->title ?? $c->subject }}</span>
                @endif
                <span class="block truncate {{ $c->buyer_unread ? 'pa-small-s' : 'pa-small pa-muted' }}">{{ $last?->body ?: ($last?->attachments ? 'Photo' : '') }}</span>
            </span>
            @if ($c->buyer_unread)
                <span class="h-2.5 w-2.5 shrink-0 rounded-full bg-[#E51B2B]" role="img" aria-label="Unread"></span>
            @endif
        </button>
    @empty
        <div class="pa-empty">
            <span class="pa-empty-icon"><x-ui.icon name="message" class="h-8 w-8" /></span>
            <p class="pa-h3 mt-4">No messages yet</p>
            <p class="pa-small pa-muted mt-1.5">Ask a seller about a part from its page, or contact them from an order.</p>
        </div>
    @endforelse

    @if ($active)
        @php
            $shop = $active->seller?->sellerProfile;
            $name = $shop?->business_name ?? $active->seller?->name ?? 'Seller';
        @endphp
        <div class="pa-thread" wire:key="pt-{{ $active->id }}">
            <div class="pa-thread-top">
                <button type="button" class="pa-iconbtn" wire:click="closeThread" aria-label="Back to messages"><x-ui.icon name="arrow-left" class="h-[22px] w-[22px]" /></button>
                <a @if ($shop?->slug) href="{{ route('sellers.show', $shop) }}" @endif class="flex min-w-0 flex-1 items-center gap-2.5">
                    <span class="pa-face" style="width: 38px; height: 38px; border-radius: 11px">@if ($shop?->logoUrl())<img src="{{ $shop->logoUrl() }}" alt="">@else{{ mb_strtoupper(mb_substr($name, 0, 1)) }}@endif</span>
                    <span class="min-w-0">
                        <span class="pa-body-s block truncate">{{ $name }}</span>
                        <span class="pa-muted block truncate text-[11px] leading-4">{{ $shop?->responseLabel() ?? ($active->order ? 'Order '.$active->order->order_number : $active->product?->title) }}</span>
                    </span>
                </a>
            </div>
            @if ($active->product)
                <a href="{{ route('products.show', $active->product->slug) }}" class="flex items-center gap-2 bg-surface-2 px-4 py-2.5"><x-ui.icon name="package" class="h-4 w-4 shrink-0" /><span class="pa-small flex-1 truncate">About: {{ $active->product->title }}</span><x-ui.icon name="chevron-right" class="pa-muted h-4 w-4" /></a>
            @elseif ($active->order)
                <a href="{{ route('orders.show', $active->order_id) }}" class="flex items-center gap-2 bg-surface-2 px-4 py-2.5"><x-ui.icon name="package" class="h-4 w-4 shrink-0" /><span class="pa-small flex-1 truncate">Order {{ $active->order->order_number }}</span><x-ui.icon name="chevron-right" class="pa-muted h-4 w-4" /></a>
            @endif

            <div class="pa-bubbles" x-data x-init="$nextTick(() => { $el.scrollTop = $el.scrollHeight }); new MutationObserver(() => { $el.scrollTop = $el.scrollHeight }).observe($el, { childList: true })">
                @forelse ($active->messages as $m)
                    @php
                        $mine = $m->sender_id === auth()->id();
                    @endphp
                    <div wire:key="pm-{{ $m->id }}" class="flex flex-col {{ $mine ? 'items-end' : 'items-start' }}">
                        <div class="pa-bubble {{ $mine ? 'is-mine' : '' }}">
                            @foreach ($m->attachments ? $m->attachmentLinks() : [] as $a)
                                <a href="{{ $a['url'] }}" target="_blank" rel="noopener"><img src="{{ $a['url'] }}" alt="{{ $a['name'] }}" loading="lazy"></a>
                            @endforeach
                            @if ($m->body)
                                <p class="pa-body whitespace-pre-wrap break-words">{{ $m->body }}</p>
                            @endif
                        </div>
                        <p class="pa-muted mt-0.5 text-[10.5px] leading-4">{{ $m->created_at->format('M j, g:i A') }}{{ $mine && $m->read_at ? ' · Read' : '' }}</p>
                    </div>
                @empty
                    <p class="pa-small pa-muted py-10 text-center">Ask about your order: tracking, fitment, returns. Photos help sellers answer faster.</p>
                @endforelse
            </div>

            @if ($blocked)
                <p class="pa-small pa-muted p-4 text-center">This seller isn't accepting messages from your account.</p>
            @else
                <form wire:submit="reply" class="pa-composer">
                    @if ($photos)
                        <div class="mb-2 flex gap-1.5">
                            @foreach ($photos as $i => $photo)
                                <button type="button" wire:key="pph-{{ $i }}" wire:click="removePhoto({{ $i }})" aria-label="Remove photo" class="relative h-[52px] w-[52px]">
                                    @if (method_exists($photo, 'isPreviewable') && $photo->isPreviewable())
                                        <img src="{{ $photo->temporaryUrl() }}" alt="" class="h-[52px] w-[52px] rounded-lg object-cover">
                                    @endif
                                    <span class="absolute -right-1 -top-1 grid h-5 w-5 place-items-center rounded-full bg-fg text-bg"><x-ui.icon name="x" class="h-3 w-3" /></span>
                                </button>
                            @endforeach
                        </div>
                    @endif
                    @if ($errors->any())
                        <p class="pa-err !mb-1.5 !mt-0" role="alert">{{ $errors->first() }}</p>
                    @endif
                    <div class="flex items-end gap-2">
                        <label class="pa-circle cursor-pointer"><span class="sr-only">Attach photos</span><x-ui.icon name="image" class="h-5 w-5" /><input type="file" wire:model="photos" multiple accept="image/*" class="sr-only"></label>
                        <textarea wire:model="body" rows="1" maxlength="4000" placeholder="Write a message" aria-label="Write a message" class="pa-msginput" x-data
                                  x-effect="$wire.body; $nextTick(() => { $el.style.height = 'auto'; $el.style.height = Math.min(120, $el.scrollHeight + 2) + 'px' })"></textarea>
                        <button class="pa-circle" x-data :class="(($wire.body || '').trim() || ($wire.photos || []).length) && 'is-ready'" aria-label="Send" wire:loading.attr="disabled" wire:target="reply,photos"><x-ui.icon name="arrow-right" class="h-5 w-5" /></button>
                    </div>
                    <span wire:loading wire:target="photos" class="pa-small pa-muted mt-1">Uploading…</span>
                </form>
            @endif
        </div>
    @endif
</div>
