{{-- The app's Account tab (mobile/src/app/(tabs)/account.tsx), row for row. --}}
@php
    $groups = [
        'Shopping' => [
            ['icon' => 'package', 'label' => 'Orders', 'href' => route('orders.index')],
            ['icon' => 'message', 'label' => 'Messages', 'href' => route('messages.index'), 'badge' => $unread],
            ['icon' => 'heart', 'label' => 'Saved parts', 'href' => route('wishlist.index'), 'guest' => true],
            ['icon' => 'vehicle', 'label' => $vehicle ? 'Garage · ' . $vehicle['label'] : 'Garage', 'href' => route('find-parts'), 'guest' => true],
            ['icon' => 'grid', 'label' => 'Compare' . ($compare ? " ({$compare})" : ''), 'href' => route('compare.index'), 'guest' => true],
            ['icon' => 'truck', 'label' => 'Track an order', 'href' => route('track.form'), 'guest' => true],
        ],
        'Money' => [
            ['icon' => 'dollar', 'label' => 'Wallet & cashback', 'href' => route('wallet.index')],
            ...(\App\Services\Membership\MembershipService::enabled() ? [['icon' => 'sparkles', 'label' => 'Panmotive Plus', 'href' => route('plus.show'), 'guest' => true]] : []),
            ['icon' => 'refresh', 'label' => 'Subscribe & Save', 'href' => route('subscriptions.index')],
            ['icon' => 'users', 'label' => 'Affiliate links', 'href' => route('affiliate.dashboard')],
        ],
        'Settings' => [
            ['icon' => 'bell', 'label' => 'Notifications & emails', 'href' => route('marketing.preferences')],
            ['icon' => 'theme', 'label' => 'Dark mode', 'guest' => true],
            ['icon' => 'user', 'label' => 'Profile & password', 'href' => route('profile')],
        ],
        'Help' => [
            ['icon' => 'info', 'label' => 'About Panmotive', 'href' => route('about'), 'guest' => true],
            ['icon' => 'shield', 'label' => 'Fit Guarantee', 'href' => route('fit-guarantee'), 'guest' => true],
            ['icon' => 'truck', 'label' => 'Returns & shipping', 'href' => route('returns-shipping'), 'guest' => true],
            ...(cache()->remember('guides.any', 300, fn () => \App\Models\Guide::published()->exists()) ? [['icon' => 'list', 'label' => 'Buying guides', 'href' => route('guides.index'), 'guest' => true]] : []),
            ['icon' => 'help', 'label' => 'Help & support chat', 'href' => route('help'), 'guest' => true],
            ['icon' => 'message', 'label' => 'Contact us', 'href' => route('contact'), 'guest' => true],
            ['icon' => 'mail', 'label' => 'Email support', 'href' => 'mailto:support@panmotive.com', 'guest' => true],
            ['icon' => 'info', 'label' => 'Privacy policy', 'href' => route('privacy'), 'guest' => true],
            ['icon' => 'list', 'label' => 'Terms', 'href' => route('terms'), 'guest' => true],
        ],
    ];
@endphp

<div class="pa-acct-hero">
    <span class="pa-acct-cut" aria-hidden="true"></span>
    @if ($user)
        <div class="relative flex items-center gap-3.5">
            <span class="pa-acct-avatar"><span class="pa-h2 text-white">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span></span>
            <div class="min-w-0 flex-1">
                <p class="pa-h2 truncate text-white">{{ $user->name }}</p>
                <p class="pa-small truncate text-white/75">{{ $user->email }}</p>
                @if ($user->isPlusMember())
                    <span class="mt-1.5 inline-flex items-center gap-1 rounded-full bg-[#E51B2B]/90 px-2 py-0.5 text-[11px] font-semibold text-white"><x-ui.icon name="sparkles" class="h-3.5 w-3.5" /> Plus member</span>
                @endif
            </div>
        </div>
    @else
        <div class="relative">
            <x-ui.logo class="h-6 text-white" />
            <p class="pa-h2 mt-4 text-white">Sign in for the full Panmotive</p>
            <p class="pa-small mt-1 text-white/75">Track orders, message sellers and earn cashback.</p>
            <div class="mt-4 flex gap-2.5">
                <a href="{{ route('login') }}" class="pa-btn pa-btn-primary flex-1">Sign in</a>
                <a href="{{ route('register') }}" class="pa-btn pa-btn-outline flex-1 border-white/30 text-white">Create account</a>
            </div>
        </div>
    @endif
</div>

@foreach ($groups as $title => $items)
    <div class="pa-gutter mt-[22px]">
        <p class="pa-tiny pa-muted mb-2 ml-1">{{ $title }}</p>
        <div class="overflow-hidden rounded-2xl border border-line bg-surface" x-data>
            @foreach ($items as $i => $it)
                @php
                    $locked = ! $user && empty($it['guest']);
                    $href = $locked ? route('login') : ($it['href'] ?? null);
                    $row = 'pa-acct-row' . ($i > 0 ? ' border-t border-line' : '');
                @endphp
                @if ($it['icon'] === 'theme')
                    <button type="button" @click="$store.theme.toggle()" class="{{ $row }} w-full text-left">
                        <span class="pa-acct-icon"><x-ui.icon name="moon" class="h-[18px] w-[18px] dark:hidden" /><x-ui.icon name="sun" class="hidden h-[18px] w-[18px] dark:block" /></span>
                        <span class="pa-body-s flex-1 truncate" x-text="$store.theme.dark ? 'Light mode' : 'Dark mode'">Dark mode</span>
                        <x-ui.icon name="chevron-right" class="h-4 w-4 text-muted" />
                    </button>
                @elseif (! empty($it['chat']))
                    <button type="button" @click="window.dispatchEvent(new Event('pm-chat-open'))" class="{{ $row }} w-full text-left">
                        <span class="pa-acct-icon"><x-ui.icon :name="$it['icon']" class="h-[18px] w-[18px]" /></span>
                        <span class="pa-body-s flex-1 truncate">{{ $it['label'] }}</span>
                        <x-ui.icon name="chevron-right" class="h-4 w-4 text-muted" />
                    </button>
                @else
                    <a href="{{ $href }}" class="{{ $row }}">
                        <span class="pa-acct-icon"><x-ui.icon :name="$it['icon']" class="h-[18px] w-[18px]" /></span>
                        <span class="pa-body-s flex-1 truncate">{{ $it['label'] }}</span>
                        @if (! empty($it['badge']))<span class="pa-acct-badge">{{ $it['badge'] }}</span>@endif
                        @if ($locked)<x-ui.icon name="user" class="h-3.5 w-3.5 text-muted" />@endif
                        <x-ui.icon name="chevron-right" class="h-4 w-4 text-muted" />
                    </a>
                @endif
            @endforeach
        </div>
    </div>
@endforeach

@if ($user)
    <div class="pa-gutter mt-6 flex flex-col gap-2.5">
        <form method="POST" action="{{ route('logout') }}" onsubmit="return confirm('Sign out? Your cart and saved parts stay on your account.')">
            @csrf
            <button type="submit" class="pa-btn pa-btn-outline w-full">Sign out</button>
        </form>
        <a href="{{ route('account.delete') }}" class="pa-btn pa-btn-ghost w-full">Delete account</a>
    </div>
@endif

<p class="pa-small pa-muted mt-6 pb-6 text-center text-[11px]">Panmotive · Independent sellers across the US</p>
