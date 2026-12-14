<div class="pa-flow md:pb-10">
    <div class="flex gap-2.5 rounded-xl p-3.5 mb-3" style="background: rgb(var(--c-error-bg)); color: rgb(var(--c-error))">
        <x-ui.icon name="alert" class="h-5 w-5 flex-none" />
        <p class="pa-small flex-1">This closes your account and signs you out everywhere. Orders already placed still go through, and we keep the records the law requires (like receipts). Wallet credit is lost.</p>
    </div>
    <form wire:submit="delete" x-data="{ v: '' }">
        @if ($social)
            <p class="pa-small pa-muted mb-3">Type DELETE to confirm.</p>
            <input wire:model="confirm" @input="v = $el.value" autocapitalize="characters" autocomplete="off" placeholder="DELETE" aria-label="Type DELETE to confirm" class="pa-input {{ $errors->has('confirm') ? 'is-error' : '' }}">
            @error('confirm')<span class="pa-err">{{ $message }}</span>@enderror
        @else
            <input wire:model="password" @input="v = $el.value" type="password" autocomplete="current-password" placeholder="Your password" aria-label="Your password" class="pa-input {{ $errors->has('password') ? 'is-error' : '' }}">
        @endif
        @error('password')<span class="pa-err">{{ $message }}</span>@enderror
        <div class="pa-paybar md:static md:mt-4 md:border-0 md:p-0">
            <button class="pa-btn pa-btn-primary pa-btn-lg w-full" :disabled="{{ $social ? "v.trim().toUpperCase() !== 'DELETE'" : '! v' }}" wire:loading.attr="disabled" wire:target="delete">Delete my account</button>
        </div>
    </form>
</div>
