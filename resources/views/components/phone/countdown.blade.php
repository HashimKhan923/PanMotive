@props(['endsAt', 'color' => '#fff', 'box' => 'rgba(0,0,0,0.22)'])
{{-- The app's deal countdown (mobile/src/ui/Countdown.tsx): 2d 04:12:09 in small boxes. --}}
<span x-data="paCountdown(@js($endsAt))" class="pa-countdown" style="color: {{ $color }}" :aria-label="label">
    <template x-if="left <= 0"><span class="pa-small-s">Ended</span></template>
    <template x-if="left > 0">
        <span class="inline-flex items-center">
            <span x-show="d > 0" class="pa-small-s mr-1" x-text="d + 'd'"></span>
            <span class="pa-cd-box" style="background: {{ $box }}" x-text="pad(h)"></span><span class="pa-small-s mx-0.5">:</span>
            <span class="pa-cd-box" style="background: {{ $box }}" x-text="pad(m)"></span><span class="pa-small-s mx-0.5">:</span>
            <span class="pa-cd-box" style="background: {{ $box }}" x-text="pad(s)"></span>
        </span>
    </template>
</span>
