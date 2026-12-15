<div wire:poll.15s="refreshThread">
@include('storefront.phone.messages')
<div class="container-x hidden max-w-6xl py-10 md:block">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold sm:text-3xl">Messages</h1>
            <p class="mt-1 text-sm text-muted">Your conversations with sellers about parts and orders.</p>
        </div>
        @if (($unreadTotal = $conversations->sum('buyer_unread')) > 0)
            <span class="pill">{{ $unreadTotal }} unread</span>
        @endif
    </div>

    <div class="mt-6 grid h-[72vh] min-h-[480px] gap-4 lg:grid-cols-[340px_minmax(0,1fr)]">
        {{-- conversation list --}}
        <div class="card flex min-h-0 flex-col overflow-hidden">
            <ul class="min-h-0 flex-1 divide-y divide-line overflow-y-auto">
                @forelse ($conversations as $c)
                    @php
                        $store = $c->seller->sellerProfile?->business_name ?? $c->seller->name;
                        $last = $c->latestMessage->first();
                    @endphp
                    <li wire:key="bc-{{ $c->id }}">
                        <button wire:click="open({{ $c->id }})"
                                class="flex w-full gap-3 px-4 py-3 text-left transition hover:bg-surface-2 {{ $active?->id === $c->id ? 'bg-surface-2' : '' }}">
                            @if ($c->product?->getFirstMediaUrl('images', 'thumb'))
                                <img src="{{ $c->product->getFirstMediaUrl('images', 'thumb') }}" alt="" class="h-11 w-11 shrink-0 rounded-lg bg-surface-2 object-cover" loading="lazy">
                            @else
                                <span class="grid h-11 w-11 shrink-0 place-items-center rounded-lg bg-surface-2 text-sm font-bold">{{ mb_strtoupper(mb_substr($store, 0, 1)) }}</span>
                            @endif
                            <span class="min-w-0 flex-1">
                                <span class="flex items-center justify-between gap-2">
                                    <span class="truncate text-sm {{ $c->buyer_unread > 0 ? 'font-bold' : 'font-semibold' }}">{{ $store }}</span>
                                    <span class="shrink-0 text-[11px] text-muted">{{ $last ? ($last->created_at->isToday() ? $last->created_at->format('g:i A') : $last->created_at->format('M j')) : '' }}</span>
                                </span>
                                <span class="block truncate text-xs text-muted">{{ $c->product?->title ?? $c->subject }}</span>
                                <span class="mt-0.5 flex items-center gap-2">
                                    <span class="truncate text-xs {{ $c->buyer_unread > 0 ? 'font-medium text-fg' : 'text-muted' }}">{{ $last ? (($last->sender_id === auth()->id() ? 'You: ' : '').($last->body ?: 'Photo')) : '' }}</span>
                                    @if ($c->buyer_unread > 0)
                                        <span class="ml-auto shrink-0 rounded-full bg-accent px-1.5 text-xs font-bold text-accent-fg">{{ $c->buyer_unread }}</span>
                                    @endif
                                </span>
                            </span>
                        </button>
                    </li>
                @empty
                    <li class="px-6 py-16 text-center">
                        <x-ui.icon name="message" class="mx-auto h-10 w-10 text-muted" />
                        <p class="mt-3 text-sm font-semibold">No messages yet</p>
                        <p class="mt-1 text-xs text-muted">Use "Message seller" on any product or order to ask about fitment, shipping or returns.</p>
                    </li>
                @endforelse
            </ul>
        </div>

        {{-- open thread --}}
        <div class="card flex min-h-0 flex-col overflow-hidden">
            @if (! $active)
                <div class="grid flex-1 place-items-center p-10 text-center text-sm text-muted">
                    <div><x-ui.icon name="mail" class="mx-auto h-12 w-12" /><p class="mt-3">{{ $conversations->isEmpty() ? 'Your conversations will show up here.' : 'Choose a conversation on the left.' }}</p></div>
                </div>
            @else
                @php
                    $sp = $active->seller->sellerProfile;
                    $thumb = $active->product?->getFirstMediaUrl('images', 'thumb');
                @endphp
                <div class="flex items-center gap-3 border-b border-line px-5 py-3">
                    @if ($thumb)<img src="{{ $thumb }}" alt="" class="h-10 w-10 shrink-0 rounded-lg bg-surface-2 object-cover">@endif
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold">
                            @if ($sp)<a href="{{ route('sellers.show', $sp) }}" class="hover:text-accent">{{ $sp->business_name }}</a>@else{{ $active->seller->name }}@endif
                            @if ($sp && ($reply = $sp->responseLabel()))<span class="ml-1 text-xs font-normal text-muted">· {{ $reply }}</span>@endif
                        </p>
                        <p class="truncate text-xs text-muted">
                            @if ($active->product)
                                <a href="{{ route('products.show', $active->product->slug) }}" class="hover:text-accent">{{ $active->product->title }}</a>
                            @else {{ $active->subject }} @endif
                        </p>
                    </div>
                    @if ($active->order)
                        <a href="{{ route('orders.show', $active->order_id) }}" class="btn-outline btn-sm shrink-0">Order {{ $active->order->order_number }}</a>
                    @endif
                </div>

                <div class="min-h-0 flex-1 overflow-y-auto p-5"
                     x-data="{ stick: true }"
                     x-init="const go = () => $el.scrollTop = $el.scrollHeight; go(); new MutationObserver(() => { if (stick) go() }).observe($el, { childList: true, subtree: true })"
                     @scroll="stick = $el.scrollHeight - $el.scrollTop - $el.clientHeight < 80">
                    @forelse ($active->messages->groupBy(fn ($m) => $m->created_at->format('Y-m-d')) as $day => $msgs)
                        <p class="my-3 text-center text-[11px] font-semibold uppercase tracking-wide text-muted">
                            {{ \Illuminate\Support\Carbon::parse($day)->isToday() ? 'Today' : (\Illuminate\Support\Carbon::parse($day)->isYesterday() ? 'Yesterday' : \Illuminate\Support\Carbon::parse($day)->format('l, M j')) }}
                        </p>
                        <div class="space-y-2.5">
                            @foreach ($msgs as $m)
                                @php($mine = $m->sender_id === auth()->id())
                                <div class="flex {{ $mine ? 'justify-end' : 'justify-start' }}" wire:key="m-{{ $m->id }}">
                                    <div class="max-w-[75%] rounded-2xl px-4 py-2 text-sm {{ $mine ? 'rounded-br-md bg-accent text-accent-fg' : 'rounded-bl-md bg-surface-2' }}">
                                        @if ($m->attachments)
                                            <div class="mb-1.5 grid grid-cols-2 gap-1.5">
                                                @foreach ($m->attachmentLinks() as $a)
                                                    <a href="{{ $a['url'] }}" target="_blank" rel="noopener"><img src="{{ $a['url'] }}" alt="{{ $a['name'] }}" class="h-28 w-full rounded-lg object-cover" loading="lazy"></a>
                                                @endforeach
                                            </div>
                                        @endif
                                        @if ($m->body)<p class="whitespace-pre-wrap break-words">{{ $m->body }}</p>@endif
                                        <p class="mt-1 text-[11px] {{ $mine ? 'text-accent-fg/70' : 'text-muted' }}">
                                            {{ $m->created_at->format('g:i A') }}
                                            @if ($mine && $lastMine?->id === $m->id) · {{ $m->read_at ? 'Seen' : 'Delivered' }} @endif
                                        </p>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @empty
                        <p class="py-10 text-center text-sm text-muted">Ask about your part or order: tracking, fitment, returns. Photos help sellers answer faster.</p>
                    @endforelse
                </div>

                @if ($blocked)
                    <p class="border-t border-line p-4 text-center text-xs text-muted">This seller isn't accepting messages from your account.</p>
                @else
                    <form wire:submit="reply" class="border-t border-line p-3">
                        @if ($photos)
                            <div class="mb-2 flex flex-wrap gap-2">
                                @foreach ($photos as $i => $photo)
                                    <div class="relative" wire:key="ph-{{ $i }}">
                                        @if (method_exists($photo, 'isPreviewable') && $photo->isPreviewable())
                                            <img src="{{ $photo->temporaryUrl() }}" class="h-16 w-16 rounded-lg object-cover" alt="">
                                        @endif
                                        <button type="button" wire:click="removePhoto({{ $i }})" class="absolute -right-1.5 -top-1.5 grid h-5 w-5 place-items-center rounded-full bg-fg text-bg" aria-label="Remove photo"><x-ui.icon name="x" class="h-4 w-4" /></button>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                        <div class="flex items-end gap-2">
                            <label class="btn-ghost btn-sm cursor-pointer" title="Attach photos">
                                <x-ui.icon name="image" class="h-5 w-5" /><span class="sr-only">Attach photos</span>
                                <input type="file" wire:model="photos" multiple accept="image/*" class="hidden">
                            </label>
                            <textarea wire:model="body" rows="2" maxlength="4000" class="input flex-1 resize-none text-sm" placeholder="Write a message… (Enter to send, Shift+Enter for a new line)" aria-label="Message"
                                      @keydown.enter="if (! $event.shiftKey) { $event.preventDefault(); $el.form.requestSubmit() }"></textarea>
                            <button class="btn-accent btn-sm" wire:loading.attr="disabled" wire:target="reply,photos">Send <x-ui.icon name="arrow-right" class="h-4 w-4" /></button>
                        </div>
                        <span wire:loading wire:target="photos" class="mt-1 block text-xs text-muted">Uploading…</span>
                        @error('body') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                        @error('photos') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                        @error('photos.*') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                        <p class="mt-1.5 text-xs text-muted">For your protection, keep payments and conversations on Panmotive.</p>
                    </form>
                @endif
            @endif
        </div>
    </div>
</div>
</div>
