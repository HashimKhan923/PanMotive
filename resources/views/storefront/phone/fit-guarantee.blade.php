{{-- Fit Guarantee = the app's (mobile/src/app/fit-guarantee.tsx); same wording as the desktop page. --}}
@php
    $steps = [
        ['vehicle', '1. Add your vehicle', 'Choose your year, make and model. We keep it in your garage.'],
        ['check', '2. Look for "Fits your vehicle"', 'The green check means the seller listed the part for your exact vehicle.'],
        ['shield', '3. You\'re covered', 'If it doesn\'t fit, request a return and pick "Doesn\'t fit — the listing said it fits my vehicle".'],
    ];
    $lists = [
        ['What you get', 'check', [
            'A full refund of what you paid for the part.',
            'Free return shipping. The seller pays for it, not you.',
            'The seller can\'t simply say no. If they disagree, Panmotive looks at it and decides.',
            'It works for the whole return window shown on the listing (at least 30 days after delivery).',
        ]],
        ['When it applies', 'info', [
            'The part showed "Fits your vehicle" for the vehicle in your garage when you ordered it.',
            'The part was not installed in a way that damaged it, and you send it back with its parts.',
            'You start the return within the return window.',
        ]],
        ['When it doesn\'t', 'x', [
            'Parts that said "Fit not confirmed" for your vehicle. You can still return them under the seller\'s normal return policy.',
            'If you ordered for a different vehicle than the one in your garage. Use "I ordered the wrong part" instead.',
        ]],
    ];
@endphp
<div class="pa-flow md:hidden">
    <div class="py-2">
        <span class="grid h-14 w-14 place-items-center rounded-2xl text-white" style="background: #E51B2B"><x-ui.icon name="shield" class="h-7 w-7" /></span>
        <p class="pa-h1 mt-3.5">Panmotive Fit Guarantee</p>
        <p class="pa-body pa-muted mt-1.5">Buy the part listed for your vehicle. If it doesn't fit, you get a full refund, and the return shipping is free for you.</p>
    </div>

    @foreach ($steps as [$icon, $title, $body])
        <div class="pa-panel mt-3 flex items-center gap-3 !mb-0 !p-3.5">
            <x-ui.icon :name="$icon" class="h-[22px] w-[22px] flex-none" />
            <div class="min-w-0 flex-1">
                <p class="pa-body-s">{{ $title }}</p>
                <p class="pa-small pa-muted">{{ $body }}</p>
            </div>
        </div>
    @endforeach

    @foreach ($lists as [$title, $icon, $lines])
        <p class="pa-h3 mt-5">{{ $title }}</p>
        <ul class="mt-2 space-y-2">
            @foreach ($lines as $line)
                <li class="pa-small flex gap-2.5">
                    <x-ui.icon :name="$icon" class="mt-px h-4 w-4 flex-none {{ $icon === 'check' ? 'text-[rgb(var(--c-success))]' : 'pa-muted' }}" />
                    <span class="flex-1">{{ $line }}</span>
                </li>
            @endforeach
        </ul>
    @endforeach

    <div class="pa-paybar md:hidden">
        <a href="{{ route('find-parts') }}" class="pa-btn pa-btn-primary pa-btn-lg w-full gap-2"><x-ui.icon name="vehicle" class="h-5 w-5" /> Add your vehicle</a>
    </div>
</div>
