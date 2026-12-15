{{-- Orders list = the app's (mobile/src/app/orders.tsx). --}}
<div class="md:hidden">
    <nav class="pa-chips" aria-label="Filter orders">
        @foreach (['all' => 'All'] + collect(\App\Http\Controllers\Storefront\OrderController::FILTERS)->map(fn ($f) => $f[0])->all() as $key => $label)
            <a href="{{ route('orders.index', array_filter(['filter' => $key === 'all' ? null : $key, 'q' => $q ?: null])) }}"
               class="pa-chip pa-small {{ $filter === $key ? 'pa-chip-on' : '' }}" @if ($filter === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    <form method="GET" action="{{ route('orders.index') }}" role="search" class="px-4 pb-1">
        @if ($filter !== 'all')<input type="hidden" name="filter" value="{{ $filter }}">@endif
        <label class="pa-panel flex items-center gap-2 !py-2.5">
            <x-ui.icon name="search" class="h-5 w-5 pa-muted" />
            <input type="search" name="q" value="{{ $q }}" placeholder="Order number or part" class="w-full border-0 bg-transparent p-0 text-base focus:ring-0" aria-label="Search orders">
        </label>
    </form>
</div>
<div class="pa-flow md:hidden" style="padding-bottom: 40px">
    @forelse ($orders as $order)
        @php($o = \App\Services\Shop\OrderDetail::card($order))
        <a href="{{ route('orders.show', $order) }}" class="pa-panel pa-press block !p-3.5">
            <span class="flex items-start justify-between gap-3">
                <span>
                    <span class="pa-body-s block">{{ $o['number'] }}</span>
                    <span class="pa-small pa-muted block">{{ \Illuminate\Support\Carbon::parse($o['placed_at'])->format('M j, Y') }} · {{ $o['items_count'] }} {{ Str::plural('item', $o['items_count']) }}</span>
                    @if ($o['summary'] !== '')<span class="pa-small mt-0.5 line-clamp-1 block">{{ $o['summary'] }}</span>@endif
                </span>
                <span class="text-right">
                    <span class="pa-body-s block">${{ number_format($o['total'], 2) }}</span>
                    <span class="pa-pill mt-1 {{ $o['status'] === 'placed' ? 'is-due' : '' }}">{{ $o['status_label'] }}</span>
                </span>
            </span>
            @if ($o['images']->isNotEmpty())
                <span class="mt-3 flex gap-1.5">
                    @foreach ($o['images'] as $img)
                        <img src="{{ $img }}" alt="" loading="lazy" class="h-12 w-12 rounded-[10px] bg-surface-2 object-cover">
                    @endforeach
                </span>
            @endif
            @if ($o['status'] !== 'cancelled')
            <span class="mt-3.5 flex gap-1">
                @foreach (['Placed', 'Paid', 'Shipped', 'Delivered'] as $i => $step)
                    <span class="flex-1">
                        <i class="pa-seg {{ $o['progress'] > $i ? 'is-done' : '' }}"></i>
                        <span class="mt-1 block text-[10.5px] leading-4 {{ $o['progress'] > $i ? '' : 'pa-muted' }}">{{ $step }}</span>
                    </span>
                @endforeach
            </span>
            @endif
        </a>
    @empty
        <div class="pa-empty">
            <span class="pa-empty-icon"><x-ui.icon name="package" class="h-8 w-8" /></span>
            @if ($filter !== 'all' || $q !== '')
                <p class="pa-h3 mt-4">No matching orders</p>
                <p class="pa-small pa-muted mt-1.5">Try another filter or search.</p>
                <a href="{{ route('orders.index') }}" class="pa-btn pa-btn-outline mt-5">Show all orders</a>
            @else
                <p class="pa-h3 mt-4">No orders yet</p>
                <p class="pa-small pa-muted mt-1.5">When you buy a part, you can follow it here from payment to your door.</p>
                <a href="{{ route('products.index') }}" class="pa-btn pa-btn-primary mt-5">Start shopping</a>
            @endif
        </div>
    @endforelse
    @if ($orders->hasPages())
        <div class="flex justify-center gap-2.5 pt-2">
            @if ($orders->previousPageUrl())
                <a href="{{ $orders->previousPageUrl() }}" class="pa-btn pa-btn-outline">Newer</a>
            @endif
            @if ($orders->nextPageUrl())
                <a href="{{ $orders->nextPageUrl() }}" class="pa-btn pa-btn-outline">Older orders</a>
            @endif
        </div>
    @endif
</div>
