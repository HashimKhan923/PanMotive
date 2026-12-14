{{-- Help = the app's (mobile/src/app/help.tsx): the same assistant as the help bubble, full screen on phones, a card on wider screens. --}}
<div class="pa-thread pa-help" x-data="{ text: '', sent: '' }">
    <div class="pa-help-top">
        <button type="button" class="pa-iconbtn md:hidden" aria-label="Back"
                onclick="if (history.length > 1 && document.referrer.indexOf(location.host) !== -1) history.back(); else location.href = '{{ route('phone.account') }}'">
            <x-ui.icon name="arrow-left" class="h-[22px] w-[22px]" />
        </button>
        <span class="pa-help-face"><x-ui.icon name="help" class="h-5 w-5" /></span>
        <div class="min-w-0 flex-1">
            <p class="pa-body-s">Help</p>
            <p class="pa-muted text-[11px] leading-4">Answers right away · a person replies by email</p>
        </div>
    </div>

    <div class="pa-bubbles" x-init="$nextTick(() => { $el.scrollTop = $el.scrollHeight }); new MutationObserver(() => { $el.scrollTop = $el.scrollHeight }).observe($el, { childList: true, subtree: true })">
        <div class="flex justify-start">
            <div class="pa-bubble pa-body">Hi, I'm Panmotive's help assistant. Ask about orders, shipping, returns or fitment. For anything else, tap Talk to a person.</div>
        </div>
        @foreach ($messages as $i => $m)
            <div class="flex {{ $m['role'] === 'user' ? 'justify-end' : 'justify-start' }}" wire:key="hm-{{ $i }}">
                <div class="pa-bubble pa-body whitespace-pre-line {{ $m['role'] === 'user' ? 'is-mine' : '' }}">{{ $m['content'] }}</div>
            </div>
        @endforeach
        <div class="flex justify-end" wire:loading.flex wire:target="send,ask">
            <div class="pa-bubble is-mine pa-body" x-show="sent" x-text="sent"></div>
        </div>
        <p class="pa-small pa-muted" wire:loading wire:target="send,ask">Typing…</p>

        @if (! count($messages))
            <div class="flex flex-wrap gap-2" wire:loading.remove wire:target="ask">
                @foreach (\App\Livewire\Storefront\SupportChat::QUICK as $i => $q)
                    <button type="button" class="pa-chip" wire:click="ask({{ $i }})" @click="sent = @js($q)">{{ $q }}</button>
                @endforeach
            </div>
        @endif

        @if ($handoff)
            <form wire:submit="requestHuman" class="pa-panel grid gap-2.5 !p-3.5">
                <label for="pm-help-email" class="pa-small-s">Your email</label>
                <input id="pm-help-email" type="email" wire:model="email" autocomplete="email" inputmode="email" placeholder="you@example.com" class="pa-input">
                @error('email')<span class="pa-err">{{ $message }}</span>@enderror
                <button class="pa-btn pa-btn-primary w-full" wire:loading.attr="disabled" wire:target="requestHuman">Send to support</button>
            </form>
        @endif
    </div>

    <form class="pa-composer grid gap-2" @submit.prevent="if (! text.trim()) return; sent = text.trim(); $wire.input = text; text = ''; $wire.send()">
        @if (! $handoff && ! $handedOff)
            <button type="button" class="pa-small pa-muted inline-flex items-center gap-1.5 justify-self-start underline" wire:click="askForPerson">
                <x-ui.icon name="user" class="h-4 w-4" /> Talk to a person
            </button>
        @endif
        <div class="flex items-end gap-2">
            <textarea x-model="text" rows="1" maxlength="1000" placeholder="Ask a question" aria-label="Ask a question" class="pa-msginput"
                      x-effect="text; $nextTick(() => { $el.style.height = 'auto'; $el.style.height = Math.min(120, $el.scrollHeight + 2) + 'px' })"
                      @keydown.enter="if (! $event.shiftKey) { $event.preventDefault(); $el.form.requestSubmit() }"></textarea>
            <button class="pa-circle" :class="text.trim() && 'is-ready'" aria-label="Send" wire:loading.attr="disabled" wire:target="send,ask"><x-ui.icon name="arrow-right" class="h-5 w-5" /></button>
        </div>
    </form>
</div>
