{{-- Notifications & emails = the app's (mobile/src/app/preferences.tsx). Inside the MarketingPreferences Livewire component.
     No "This phone" push group: the website has no push notifications (the app does). --}}
<div class="pa-flow md:hidden" style="padding-bottom: 40px">
    <p class="pa-small pa-muted mb-4">Order updates, receipts, refunds, account and security emails always arrive.</p>

    <p class="pa-group-title">Emails</p>
    <div class="pa-group mb-5">
        @foreach ($emailTypes as $key => $type)
            <button type="button" class="pa-switchrow" wire:click="toggleEmail('{{ $key }}')" wire:key="pe-{{ $key }}"
                    role="switch" aria-checked="{{ in_array($key, $emailOff, true) ? 'false' : 'true' }}">
                <span class="min-w-0 flex-1">
                    <span class="pa-body-s block">{{ $type['label'] }}</span>
                    <span class="pa-small pa-muted block">{{ $type['hint'] }}</span>
                </span>
                <span class="pa-switch {{ in_array($key, $emailOff, true) ? '' : 'is-on' }}" aria-hidden="true"></span>
            </button>
        @endforeach
    </div>

    <p class="pa-group-title">Marketing</p>
    <div class="pa-group">
        <button type="button" class="pa-switchrow" wire:click="toggleAll" role="switch" aria-checked="{{ $allOff ? 'false' : 'true' }}">
            <span class="min-w-0 flex-1">
                <span class="pa-body-s block">Emails from stores</span>
                <span class="pa-small pa-muted block">Offers and news from stores you've bought from.</span>
            </span>
            <span class="pa-switch {{ $allOff ? '' : 'is-on' }}" aria-hidden="true"></span>
        </button>
        <button type="button" class="pa-switchrow" wire:click="toggleSms" role="switch" aria-checked="{{ $smsOn ? 'true' : 'false' }}">
            <span class="min-w-0 flex-1">
                <span class="pa-body-s block">Text messages</span>
                <span class="pa-small pa-muted block">{{ $smsOn && $phone ? 'To '.\App\Rules\UsPhone::display($phone).'. Reply STOP to any text to opt out.' : 'Occasional deals by text. Msg & data rates may apply.' }}</span>
            </span>
            <span class="pa-switch {{ $smsOn ? 'is-on' : '' }}" aria-hidden="true"></span>
        </button>
        @unless ($smsOn)
            <div class="border-t border-line px-3.5 pb-3.5 pt-3">
                <input wire:model="phone" type="tel" inputmode="tel" autocomplete="tel" maxlength="17" data-us-phone placeholder="US mobile number, (555) 123-4567" aria-label="Mobile number" class="pa-input {{ $errors->has('phone') ? 'is-error' : '' }}">
                @error('phone')<span class="pa-err">{{ $message }}</span>@enderror
            </div>
        @endunless
    </div>

    @if ($stores->isNotEmpty())
        <p class="pa-group-title mt-5">Stores you've unsubscribed from</p>
        <div class="pa-group">
            @foreach ($stores as $s)
                <div class="pa-switchrow" wire:key="pu-{{ $s->id }}">
                    <span class="pa-body-s min-w-0 flex-1 truncate">{{ $s->seller?->sellerProfile?->business_name ?? $s->seller?->name }}</span>
                    <button type="button" class="pa-btn pa-btn-outline pa-btn-sm" wire:click="resubscribe({{ $s->seller_id }})">Resubscribe</button>
                </div>
            @endforeach
        </div>
    @endif
</div>
