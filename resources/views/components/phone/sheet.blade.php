@props(['open', 'close', 'title'])
{{-- The app's bottom sheet (mobile/src/ui/Sheet.tsx). $open / $close are Alpine expressions. --}}
<div class="pa-sheet-wrap md:hidden" x-show="{{ $open }}" x-cloak @keydown.escape.window="if ({{ $open }}) { {{ $close }} }" x-trap.noscroll="{{ $open }}">
    <div class="pa-sheet-backdrop" x-show="{{ $open }}" x-transition.opacity @click="{{ $close }}"></div>
    <div class="pa-sheet flex max-h-[88vh] flex-col" role="dialog" aria-modal="true" aria-label="{{ $title }}" x-show="{{ $open }}"
         x-transition:enter="transition duration-300 ease-out" x-transition:enter-start="translate-y-full" x-transition:enter-end="translate-y-0"
         x-transition:leave="transition duration-200 ease-in" x-transition:leave-start="translate-y-0" x-transition:leave-end="translate-y-full">
        <span class="pa-sheet-grab"></span>
        <p class="pa-h3 px-4 pb-3">{{ $title }}</p>
        {{ $slot }}
    </div>
</div>
