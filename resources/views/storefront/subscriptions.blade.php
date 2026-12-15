@extends('layouts.storefront')
@section('title', 'Subscribe & Save')

@section('content')
@include('storefront.phone.subscriptions')
<div class="hidden md:block container-x max-w-3xl py-10">
    <h1 class="text-2xl font-bold">Subscribe &amp; Save</h1>
    <p class="mt-1 text-sm text-muted">Recurring deliveries for the parts and fluids you reorder. Skip, pause, or cancel anytime.</p>

    @if ($errors->has('card'))
        <p class="mt-4 rounded-lg bg-rose-500/10 px-3 py-2 text-sm text-rose-600">{{ $errors->first('card') }}</p>
    @endif

    <div class="card mt-6 flex flex-wrap items-center justify-between gap-3 p-5">
        <div class="flex items-center gap-3">
            <x-ui.icon name="dollar" class="w-5 h-5 text-muted" />
            <div>
                <p class="text-sm font-semibold">Automatic payments</p>
                <p class="text-xs text-muted">
                    @if (auth()->user()->pm_last_four)
                        {{ ucfirst(auth()->user()->pm_type ?? 'Card') }} ending {{ auth()->user()->pm_last_four }} pays each delivery (after any Panmotive credit).
                    @else
                        Add a card so each delivery pays itself. Without one, we email you a link to pay.
                    @endif
                </p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('card.create') }}" class="btn-ghost !py-2 text-sm">{{ auth()->user()->pm_last_four ? 'Change card' : 'Add a card' }}</a>
            @if (auth()->user()->stripe_payment_method_id)
                <form method="POST" action="{{ route('card.destroy') }}">
                    @csrf @method('DELETE')
                    <button class="text-xs font-semibold text-rose-500 hover:underline">Remove</button>
                </form>
            @endif
        </div>
    </div>

    <div class="mt-4 space-y-4">
        @forelse ($subscriptions as $sub)
            <div class="card p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="flex gap-3">
                        <div class="min-w-0">
                            @if ($sub->product)
                                <a href="{{ route('products.show', $sub->product->slug) }}" class="font-semibold hover:text-accent">{{ $sub->product->title }}</a>
                            @else
                                <p class="font-semibold">This part is no longer sold</p>
                                <span class="block text-xs text-muted">The seller removed the listing, so this subscription ended. You weren't charged.</span>
                            @endif
                            @if ($sub->variant)<span class="block text-xs text-muted">{{ $sub->variant->label }}</span>@endif
                            <p class="mt-1 text-xs text-muted">
                                Qty {{ $sub->quantity }} · {{ $sub->intervalLabel() }} ·
                                <span class="font-semibold text-accent">{{ rtrim(rtrim(number_format($sub->discount_pct, 2), '0'), '.') }}% off</span>
                                (${{ number_format($sub->unitPrice(), 2) }}/ea)
                            </p>
                        </div>
                    </div>
                    <span class="pill {{ ['active' => '!bg-emerald-500/15 !text-emerald-600', 'paused' => '!bg-amber-500/15 !text-amber-600', 'cancelled' => '!bg-surface-2 !text-muted'][$sub->status] }}">
                        {{ ucfirst($sub->status) }}
                    </span>
                </div>

                @if ($sub->status !== 'cancelled')
                    <div class="mt-3 border-t border-line pt-3 text-xs text-muted">
                        @if ($sub->status === 'active')
                            Next delivery {{ optional($sub->next_run_at)->format('M j, Y') ?? 'soon' }}
                        @else
                            Paused — resume to restart deliveries
                        @endif
                        · {{ $sub->orders_count }} {{ Str::plural('order', $sub->orders_count) }} so far
                    </div>

                    @php
                        $to = $sub->shipping_address ?? [];
                        $hasAddress = \App\Services\Subscriptions\SubscriptionService::usable($to);
                        $bag = $errors->getBag('address'.$sub->id);
                    @endphp
                    <details class="mt-3 rounded-lg border border-line p-3 text-sm" @if (! $hasAddress || $bag->any()) open @endif>
                        <summary class="cursor-pointer text-xs">
                            @if ($hasAddress)
                                <span class="text-muted">Ships to</span> {{ $to['line1'] }}, {{ $to['city'] }}, {{ $to['state'] }} {{ $to['postal_code'] }}
                                <span class="ml-1 font-semibold underline">Change</span>
                            @else
                                <span class="font-semibold text-accent">Add a delivery address</span>
                            @endif
                        </summary>
                        <form method="POST" action="{{ route('subscriptions.update', $sub) }}" class="mt-3 grid grid-cols-2 gap-3">
                            @csrf @method('PATCH')
                            <input type="hidden" name="action" value="address">
                            <input type="hidden" name="country" value="{{ $to['country'] ?? 'US' }}">
                            @foreach (['name' => ['Full name', 'col-span-2', 'name'], 'line1' => ['Street address', 'col-span-2', 'address-line1'], 'line2' => ['Apartment, suite (optional)', 'col-span-2', 'address-line2'], 'city' => ['City', 'col-span-2', 'address-level2'], 'state' => ['State', '', 'address-level1'], 'postal_code' => ['ZIP code', '', 'postal-code'], 'phone' => ['Phone', 'col-span-2', 'tel']] as $field => [$label, $span, $auto])
                                <label class="text-xs text-muted {{ $span }}">{{ $label }}
                                    <input name="{{ $field }}" autocomplete="{{ $auto }}" @if ($field === 'phone') type="tel" inputmode="tel" maxlength="17" placeholder="(555) 123-4567" data-us-phone @endif value="{{ $bag->any() ? old($field) : ($to[$field] ?? ($field === 'name' ? auth()->user()->name : ($field === 'phone' ? auth()->user()->phone : ''))) }}" class="input mt-1 text-sm" @required($field !== 'line2')>
                                    @if ($bag->has($field))<span class="mt-1 block text-rose-500">{{ $bag->first($field) }}</span>@endif
                                </label>
                            @endforeach
                            <button class="btn-accent btn-sm col-span-2">Save address</button>
                        </form>
                    </details>

                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        @if ($sub->status === 'active')
                            <form method="POST" action="{{ route('subscriptions.update', $sub) }}">@csrf @method('PATCH')<input type="hidden" name="action" value="skip"><button class="btn-outline btn-sm">Skip next</button></form>
                            <form method="POST" action="{{ route('subscriptions.update', $sub) }}">@csrf @method('PATCH')<input type="hidden" name="action" value="pause"><button class="btn-ghost btn-sm">Pause</button></form>
                        @else
                            <form method="POST" action="{{ route('subscriptions.update', $sub) }}">@csrf @method('PATCH')<input type="hidden" name="action" value="resume"><button class="btn-accent btn-sm">Resume</button></form>
                        @endif

                        <form method="POST" action="{{ route('subscriptions.update', $sub) }}" class="flex items-center gap-2">
                            @csrf @method('PATCH')
                            <input type="hidden" name="action" value="schedule">
                            <select name="interval_days" onchange="this.form.submit()" class="input h-8 w-auto py-0 text-xs">
                                @foreach (\App\Models\Subscription::INTERVALS as $days => $label)
                                    <option value="{{ $days }}" @selected($sub->interval_days === $days)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </form>

                        <form method="POST" action="{{ route('subscriptions.update', $sub) }}" class="ml-auto" onsubmit="return confirm('Cancel this subscription?')">
                            @csrf @method('PATCH')<input type="hidden" name="action" value="cancel">
                            <button class="text-xs font-semibold text-rose-500 hover:underline">Cancel</button>
                        </form>
                    </div>
                @endif
            </div>
        @empty
            <div class="card grid place-items-center p-16 text-center">
                <x-ui.icon name="refresh" class="w-12 h-12 text-muted" />
                <p class="mt-3 font-semibold">No subscriptions yet</p>
                <p class="mt-1 text-sm text-muted">Look for "Subscribe &amp; Save" on parts you buy regularly — brake fluid, filters, wipers.</p>
                <a href="{{ route('products.index') }}" class="btn-accent btn-sm mt-4">Browse parts</a>
            </div>
        @endforelse
    </div>
</div>
@endsection
