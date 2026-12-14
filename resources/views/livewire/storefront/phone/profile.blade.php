<div class="pa-flow md:hidden" style="padding-bottom: 40px">
    <form wire:submit="saveProfile" class="grid gap-3">
        <p class="pa-h3">Your details</p>
        <div>
            <input wire:model="name" type="text" autocomplete="name" placeholder="Full name" aria-label="Full name" class="pa-input {{ $errors->has('name') ? 'is-error' : '' }}">
            @error('name')<span class="pa-err">{{ $message }}</span>@enderror
        </div>
        <div>
            <input wire:model="phone" type="tel" autocomplete="tel" inputmode="tel" maxlength="17" data-us-phone placeholder="US phone, (555) 123-4567" aria-label="Phone" class="pa-input {{ $errors->has('phone') ? 'is-error' : '' }}">
            @error('phone')<span class="pa-err">{{ $message }}</span>@enderror
        </div>
        <p class="pa-small pa-muted">Email: {{ $email }}</p>
        <button class="pa-btn pa-btn-outline w-full" wire:loading.attr="disabled" wire:target="saveProfile">Save details</button>
    </form>

    <form wire:submit="savePassword" class="mt-[18px] grid gap-3" x-data>
        <p class="pa-h3 mt-[18px]">Change password</p>
        @if ($linked)
            <p class="pa-small pa-muted">You sign in with {{ implode(' and ', $linked) }}. To set a password, use "Forgot password" on the sign-in screen.</p>
        @endif
        <div>
            <input wire:model="current_password" type="password" autocomplete="current-password" placeholder="Current password" aria-label="Current password" class="pa-input {{ $errors->has('current_password') ? 'is-error' : '' }}">
            @error('current_password')<span class="pa-err">{{ $message }}</span>@enderror
        </div>
        <div>
            <input wire:model="password" type="password" autocomplete="new-password" placeholder="New password" aria-label="New password" class="pa-input {{ $errors->has('password') ? 'is-error' : '' }}">
            @error('password')<span class="pa-err">{{ $message }}</span>@enderror
        </div>
        <button class="pa-btn pa-btn-outline w-full" :disabled="! $wire.current_password || ($wire.password || '').length < 8" wire:loading.attr="disabled" wire:target="savePassword">Change password</button>
    </form>
</div>
