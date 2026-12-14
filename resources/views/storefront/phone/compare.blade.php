{{-- Compare = the app's (mobile/src/app/compare.tsx). Inside the ComparePage Livewire component; $phone holds the app's card data. --}}
@php
    $money = fn ($v) => '$'.number_format((float) $v, 2);
    $lines = [
        ['Price', fn ($p) => '<span class="pa-body-s">'.e($money($p['effective_price'])).'</span>'],
        ['Rating', fn ($p) => $p['rating'] > 0 ? '<span class="pa-small inline-flex items-center gap-1"><span style="color:#E51B2B">★</span>'.e(number_format($p['rating'], 1)).($p['rating_count'] !== null ? ' <span class="pa-muted">('.e($p['rating_count']).')</span>' : '').'</span>' : '<span class="pa-small pa-muted">—</span>'],
        ['Fits', fn ($p) => '<span class="pa-small">'.e($p['fits_vehicle'] ?? '—').'</span>'],
        ['Fits your vehicle', fn ($p) => '<span class="pa-small-s '.($p['fits_garage'] ? 'text-[rgb(var(--c-success))]' : 'pa-muted').'">'.($p['fits_garage'] ? 'Yes' : ($p['fits_garage'] === false ? 'No' : '—')).'</span>'],
        ['Condition', fn ($p) => '<span class="pa-small capitalize">'.e($p['condition'] ?? '—').'</span>'],
        ['Part number', fn ($p) => '<span class="pa-small">'.e($p['part_number'] ?? '—').'</span>'],
        ['Availability', fn ($p) => $p['in_stock'] ? '<span class="pa-small text-[rgb(var(--c-success))]">In stock</span>' : '<span class="pa-small text-[rgb(var(--c-error))]">Out of stock</span>'],
        ['Sold by', fn ($p) => '<span class="pa-small">'.e($p['seller']['name'] ?? '—').'</span>'],
    ];
    foreach ($attributeNames as $n) {
        $lines[] = [$n, fn ($p) => '<span class="pa-small">'.e($p['attributes'][$n] ?? '—').'</span>'];
    }
@endphp
<div class="md:hidden">
    @if (! count($phone))
        <div class="pa-empty">
            <span class="pa-empty-icon"><x-ui.icon name="grid" class="h-8 w-8" /></span>
            <p class="pa-h3 mt-4">Nothing to compare yet</p>
            <p class="pa-small pa-muted mt-1" style="max-width: 280px">Tap Compare on up to {{ \App\Support\Compare::MAX }} parts to see them side by side.</p>
            <a href="{{ route('products.index') }}" class="pa-btn pa-btn-primary mt-5">Browse parts</a>
        </div>
    @else
        <div class="pa-cmp">
            <div class="flex w-max">
                <div class="w-[110px] flex-none"></div>
                @foreach ($phone as $p)
                    <div class="pa-cmp-col" wire:key="pc-{{ $p['id'] }}">
                        <button type="button" class="pa-cmp-x" wire:click="remove({{ $p['id'] }})" aria-label="Remove from compare"><x-ui.icon name="x" class="h-4 w-4" /></button>
                        <a href="{{ route('products.show', $p['slug']) }}" class="block">
                            @if ($p['image'])
                                <img src="{{ $p['image'] }}" alt="" loading="lazy" class="aspect-square w-full rounded-xl bg-surface-2 object-cover">
                            @else
                                <span class="block aspect-square w-full rounded-xl bg-surface-2"></span>
                            @endif
                            <p class="pa-small-s mt-2 line-clamp-3">{{ $p['title'] }}</p>
                        </a>
                        <div class="mt-2.5 flex gap-1.5">
                            <a href="{{ route('products.show', $p['slug']) }}" class="pa-btn pa-btn-outline pa-btn-sm flex-1">View</a>
                            @if ($p['quick_add'])
                                <button type="button" class="pa-btn pa-btn-primary pa-btn-sm flex-1" wire:click="addToCart({{ $p['id'] }})" wire:loading.attr="disabled" wire:target="addToCart({{ $p['id'] }})">Add</button>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
            <div>
                @foreach ($lines as [$label, $cell])
                    <div class="pa-cmp-row">
                        <span class="pa-small-s pa-muted">{{ $label }}</span>
                        @foreach ($phone as $p)
                            <div class="pa-cmp-cell">{!! $cell($p) !!}</div>
                        @endforeach
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>
