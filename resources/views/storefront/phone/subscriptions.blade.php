{{-- Subscribe & Save = the app's (mobile/src/app/subscriptions.tsx), plus the website's own card and address controls. --}}
@php
    $u = auth()->user();
    $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $fields = ['name' => ['Full name', 'name'], 'line1' => ['Street address', 'address-line1'], 'line2' => ['Apartment, suite (optional)', 'address-line2'], 'city' => ['City', 'address-level2'], 'state' => ['State', 'address-level1'], 'postal_code' => ['ZIP code', 'postal-code'], 'phone' => ['Phone', 'tel']];
@endphp
<div class="pa-flow md:hidden" style="padding-bottom: 40px">
    @if (session('success') || session('status'))
        <p class="pa-good pa-small-s" role="status">{{ session('success') ?? session('status') }}</p>
    @endif
    @if ($errors->has('card') || $errors->has('subscription'))
        <p class="pa-bad pa-small-s" role="alert">{{ $errors->first('card') ?: $errors->first('subscription') }}</p>
    @endif

    <p class="pa-body pa-muted mb-3">Parts delivered on a schedule at a discount. Skip, pause or cancel anytime.</p>

    @if ($subscriptions->isEmpty())
        <div class="pa-empty">
            <span class="pa-empty-icon"><x-ui.icon name="refresh" class="h-8 w-8" /></span>
            <p class="pa-h3 mt-4">No subscriptions</p>
            <p class="pa-small pa-muted mt-1" style="max-width: 280px">Look for Subscribe &amp; Save on parts you replace regularly, like filters and wipers.</p>
            <a href="{{ route('products.index') }}" class="pa-btn pa-btn-primary mt-5">Browse parts</a>
        </div>
    @else
        <div class="pa-panel flex items-center gap-3 !p-3.5">
            <x-ui.icon name="dollar" class="h-5 w-5 flex-none pa-muted" />
            <div class="min-w-0 flex-1">
                <p class="pa-small-s">Automatic payments</p>
                <p class="pa-small pa-muted">
                    @if ($u->pm_last_four)
                        {{ ucfirst($u->pm_type ?? 'Card') }} ending {{ $u->pm_last_four }} pays each delivery.
                    @else
                        Add a card so each delivery pays itself.
                    @endif
                </p>
            </div>
            <div class="flex flex-none flex-col items-end gap-1">
                <a href="{{ route('card.create') }}" class="pa-btn pa-btn-outline pa-btn-sm">{{ $u->pm_last_four ? 'Change' : 'Add card' }}</a>
                @if ($u->stripe_payment_method_id)
                    <form method="POST" action="{{ route('card.destroy') }}" onsubmit="return confirm('Remove this card? Deliveries will email you a link to pay instead.')">
                        @csrf @method('DELETE')
                        <button class="pa-small-s" style="color: rgb(var(--c-error))">Remove</button>
                    </form>
                @endif
            </div>
        </div>

        @foreach ($subscriptions as $sub)
            @php
                $to = $sub->shipping_address ?? [];
                $hasAddress = \App\Services\Subscriptions\SubscriptionService::usable($to);
                $bag = $errors->getBag('address'.$sub->id);
                $img = $sub->product?->getFirstMediaUrl('images', 'thumb') ?: null;
                $live = $sub->status !== 'cancelled';
            @endphp
            <div class="pa-sub {{ $live ? '' : 'is-off' }}">
                <div class="flex gap-3">
                    @if ($img)<img src="{{ $img }}" alt="" class="pa-sub-img" loading="lazy">@else<span class="pa-sub-img"></span>@endif
                    <div class="min-w-0 flex-1">
                        @if ($sub->product)
                            <a href="{{ route('products.show', $sub->product->slug) }}" class="pa-small-s line-clamp-2">{{ $sub->product->title }}</a>
                        @else
                            <p class="pa-small-s">Part no longer listed</p>
                        @endif
                        <p class="pa-small pa-muted mt-0.5">{{ $sub->variant ? $sub->variant->label.' · ' : '' }}{{ $sub->quantity }} × {{ strtolower($sub->intervalLabel()) }} · {{ $pct($sub->discount_pct) }}% off</p>
                        <p class="pa-small mt-0.5">
                            <span class="font-semibold {{ $sub->status === 'active' ? 'text-[rgb(var(--c-success))]' : '' }}">{{ ucfirst($sub->status) }}</span>
                            @if ($sub->status === 'active' && $sub->next_run_at)<span class="pa-muted"> · next {{ $sub->next_run_at->format('M j') }}</span>@endif
                        </p>
                    </div>
                </div>

                @if ($live)
                    <details class="mt-3 rounded-xl bg-surface-2 p-3" @if (! $hasAddress || $bag->any()) open @endif>
                        <summary class="pa-small flex items-center gap-2">
                            <x-ui.icon name="location" class="h-4 w-4 flex-none pa-muted" />
                            @if ($hasAddress)
                                <span class="min-w-0 flex-1 truncate">Ships to {{ $to['line1'] }}, {{ $to['city'] }}, {{ $to['state'] }}</span>
                                <span class="pa-small-s underline">Change</span>
                            @else
                                <span class="pa-small-s flex-1" style="color: #E51B2B">Add a delivery address</span>
                            @endif
                        </summary>
                        <form method="POST" action="{{ route('subscriptions.update', $sub) }}" class="mt-3 grid grid-cols-2 gap-2.5">
                            @csrf @method('PATCH')
                            <input type="hidden" name="action" value="address">
                            <input type="hidden" name="country" value="{{ $to['country'] ?? 'US' }}">
                            @foreach ($fields as $field => [$label, $auto])
                                <label class="{{ in_array($field, ['state', 'postal_code'], true) ? '' : 'col-span-2' }}">
                                    <span class="pa-label">{{ $label }}</span>
                                    <input name="{{ $field }}" autocomplete="{{ $auto }}" @if ($field === 'phone') type="tel" inputmode="tel" maxlength="17" placeholder="(555) 123-4567" data-us-phone @endif class="pa-input {{ $bag->has($field) ? 'is-error' : '' }}" @required($field !== 'line2')
                                           value="{{ $bag->any() ? old($field) : ($to[$field] ?? ($field === 'name' ? $u->name : ($field === 'phone' ? $u->phone : ''))) }}">
                                    @if ($bag->has($field))<span class="pa-err">{{ $bag->first($field) }}</span>@endif
                                </label>
                            @endforeach
                            <button class="pa-btn pa-btn-primary col-span-2">Save address</button>
                        </form>
                    </details>

                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        @if ($sub->status === 'active')
                            <form method="POST" action="{{ route('subscriptions.update', $sub) }}">@csrf @method('PATCH')<input type="hidden" name="action" value="skip"><button class="pa-btn pa-btn-outline pa-btn-sm">Skip next</button></form>
                            <form method="POST" action="{{ route('subscriptions.update', $sub) }}">@csrf @method('PATCH')<input type="hidden" name="action" value="pause"><button class="pa-btn pa-btn-outline pa-btn-sm">Pause</button></form>
                        @else
                            <form method="POST" action="{{ route('subscriptions.update', $sub) }}">@csrf @method('PATCH')<input type="hidden" name="action" value="resume"><button class="pa-btn pa-btn-primary pa-btn-sm">Resume</button></form>
                        @endif
                        <form method="POST" action="{{ route('subscriptions.update', $sub) }}">
                            @csrf @method('PATCH')
                            <input type="hidden" name="action" value="schedule">
                            <select name="interval_days" onchange="this.form.submit()" class="pa-select" aria-label="How often">
                                @foreach (\App\Models\Subscription::INTERVALS as $days => $label)
                                    <option value="{{ $days }}" @selected($sub->interval_days === $days)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </form>
                        <form method="POST" action="{{ route('subscriptions.update', $sub) }}" class="ml-auto" onsubmit="return confirm('Cancel this subscription? No more deliveries will be sent.')">
                            @csrf @method('PATCH')<input type="hidden" name="action" value="cancel">
                            <button class="pa-btn pa-btn-ghost pa-btn-sm">Cancel</button>
                        </form>
                    </div>
                @endif
            </div>
        @endforeach
    @endif
</div>
