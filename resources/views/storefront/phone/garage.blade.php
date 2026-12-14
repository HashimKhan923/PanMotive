{{-- The garage = the app's (mobile/src/app/garage.tsx): saved vehicles, then make → model → year → engine, or a VIN.
     Saved vehicles stay on this phone (like the app); the one you shop for is saved on the account. --}}
@php
    $state = [
        'vehicle' => $vehicle ? ['id' => $vehicle['id'], 'label' => $vehicle['label']] : null,
        'api' => url('/api/shop/v1'),
        'setUrl' => route('garage.set'),
        'home' => route('home'),
    ];
@endphp
<div class="md:hidden" x-data="paGarage(@js($state))" x-cloak>
    <header class="pa-backbar">
        <button type="button" class="pa-iconbtn" x-show="picking" @click="back()" aria-label="Back"><x-ui.icon name="arrow-left" class="h-[22px] w-[22px]" /></button>
        <span class="pa-iconbtn" x-show="!picking" aria-hidden="true"></span>
        <h1 class="pa-backbar-title text-center" x-text="picking ? 'Add your vehicle' : 'Your garage'">Your garage</h1>
        <button type="button" class="pa-iconbtn" @click="leave()" aria-label="Close"><x-ui.icon name="x" class="h-[22px] w-[22px]" /></button>
    </header>

    {{-- Saved vehicles --}}
    <div x-show="!picking" class="grid gap-3 p-4">
        <p class="pa-small pa-muted">Parts are checked against the vehicle you pick. You'll see "Fits your vehicle" across Panmotive.</p>
        <template x-for="v in saved" :key="v.id">
            <div class="pa-vsaved" :class="current && current.id === v.id && 'is-on'">
                <button type="button" class="flex min-w-0 flex-1 items-center gap-3 text-left" @click="choose(v)" :disabled="busy">
                    <span class="pa-vicon"><x-ui.icon name="vehicle" class="h-[22px] w-[22px]" /></span>
                    <span class="min-w-0 flex-1">
                        <span class="pa-body-s block truncate" x-text="v.label"></span>
                        <span class="pa-small pa-muted block" x-text="current && current.id === v.id ? 'Shopping for this vehicle' : 'Tap to shop for this one'"></span>
                    </span>
                </button>
                <button type="button" class="pa-iconbtn pa-muted" @click="forget(v)" :aria-label="`Remove ${v.label}`"><x-ui.icon name="trash" class="h-[18px] w-[18px]" /></button>
            </div>
        </template>
        <button type="button" class="pa-btn pa-btn-primary pa-btn-lg gap-2" @click="add()"><x-ui.icon name="plus" class="h-5 w-5" /> Add a vehicle</button>
        <button type="button" class="pa-btn pa-btn-outline pa-btn-lg gap-2" @click="vin = true"><x-ui.icon name="search" class="h-5 w-5" /> Enter VIN</button>
        <button type="button" class="pa-btn pa-btn-ghost" x-show="current" @click="choose(null)" :disabled="busy">Shop without a vehicle</button>
    </div>

    {{-- Picker: Make › Model › Year › Engine, with a red bar that grows as you go --}}
    <div x-show="picking" class="px-4 pb-10 pt-1">
        <div class="flex flex-wrap gap-x-1.5 gap-y-0.5">
            <template x-for="(st, i) in steps" :key="st">
                <span class="text-xs font-semibold leading-4" :class="crumbTone(st, i)" x-text="crumb(st, i)"></span>
            </template>
        </div>
        <div class="pa-otrack mt-2.5"><i class="transition-[width] duration-300 ease-out" :style="`width: ${progress}%`"></i></div>
        <label class="pa-vsearch mt-3.5">
            <x-ui.icon name="search" class="pa-muted h-[18px] w-[18px] shrink-0" />
            <span class="sr-only" x-text="`Search ${step}s`"></span>
            <input x-model="filter" :placeholder="`Search ${step}s`" :inputmode="step === 'year' ? 'numeric' : 'text'" autocomplete="off" autocorrect="off" class="min-w-0 flex-1 border-0 bg-transparent p-0 text-base focus:ring-0">
        </label>

        <div class="mt-3 grid gap-2.5" x-show="loading || busy">
            @for ($i = 0; $i < 8; $i++)
                <span class="block h-12 animate-pulse rounded-xl bg-surface-2"></span>
            @endfor
        </div>
        <div x-show="!loading && !busy" class="mt-3 grid gap-2.5" :class="step === 'year' && 'grid-cols-3'">
            <template x-for="item in shown" :key="item.id">
                <button type="button" class="pa-vrow pa-press" :class="step === 'year' && 'justify-center'" @click="pick(item)">
                    <span class="pa-body-s truncate" x-text="item.name"></span>
                    <x-ui.icon name="chevron-right" class="pa-muted h-[18px] w-[18px] shrink-0" x-show="step !== 'year'" />
                </button>
            </template>
        </div>
        <p class="pa-small pa-muted mt-6 text-center" x-show="!loading && !busy && filter && !shown.length" x-text="`Nothing matches &quot;${filter}&quot;.`"></p>
    </div>

    {{-- VIN: type the 17 characters (the app can also scan it with the camera) --}}
    <x-phone.sheet open="vin" close="vin = false" title="Find your vehicle by VIN">
        <form class="grid gap-3 px-4 pb-4" @submit.prevent="findVin()">
            <p class="pa-small pa-muted">It's on the driver's door jamb, at the bottom of the windscreen, and on your registration.</p>
            <input x-model="vinText" @input="vinText = vinText.toUpperCase()" maxlength="17" placeholder="17-character VIN" aria-label="VIN"
                   autocapitalize="characters" autocomplete="off" autocorrect="off" spellcheck="false" class="pa-input font-mono tracking-widest">
            <div class="flex gap-2.5">
                <button type="button" class="pa-btn pa-btn-outline flex-1" @click="vin = false">Cancel</button>
                <button class="pa-btn pa-btn-primary flex-[1.4]" :disabled="vinBusy || vinText.replace(/[^A-Z0-9]/g, '').length !== 17" x-text="vinBusy ? 'Reading…' : 'Find vehicle'">Find vehicle</button>
            </div>
        </form>
    </x-phone.sheet>
</div>
