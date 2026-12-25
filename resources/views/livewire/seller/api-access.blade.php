<div class="mx-auto max-w-3xl">
    <h1 class="text-2xl font-bold">API &amp; webhooks</h1>
    <p class="mt-1 text-sm text-muted">Connect your own inventory or order system. Base URL <code class="rounded bg-surface-2 px-1">{{ $baseUrl }}</code>.</p>

    {{-- Shopify --}}
    <section class="card mt-6 p-6" data-reveal @if (in_array($shopify?->sync_status, ['running', 'checking'], true)) wire:poll.3s @endif>
        <div class="flex items-start justify-between gap-3">
            <div>
                <h2 class="font-bold">Shopify</h2>
                <p class="mt-1 text-sm text-muted">Sell your Shopify products here too. Products you add, change or delete in Shopify — price, stock, photos, options — update here automatically.</p>
            </div>
            @if ($shopify?->isConnected())
                <span class="shrink-0 rounded-full bg-emerald-500/10 px-2.5 py-1 text-xs font-semibold text-emerald-600 dark:text-emerald-400">Connected</span>
            @elseif ($shopify?->status === 'error')
                <span class="shrink-0 rounded-full bg-rose-500/10 px-2.5 py-1 text-xs font-semibold text-rose-600">Needs reconnecting</span>
            @endif
        </div>

        @if ($shopify?->isConnected())
            <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-3">
                <div><dt class="text-xs text-muted">Store</dt><dd class="font-medium">{{ $shopify->shop_name ?: $shopify->shop_domain }}</dd><dd class="text-xs text-muted">{{ $shopify->shop_domain }}</dd></div>
                <div><dt class="text-xs text-muted">Products linked</dt><dd class="font-medium tabular-nums">{{ number_format($shopify->links_count) }}</dd></div>
                <div><dt class="text-xs text-muted">Last update from Shopify</dt><dd class="font-medium">{{ $shopify->last_event_at?->diffForHumans() ?? ($shopify->last_full_sync_at?->diffForHumans() ?? '—') }}</dd></div>
            </dl>

            @if ($shopify->sync_status === 'running')
                @php $sp = $shopify->sync_total > 0 ? (int) floor(100 * min($shopify->sync_done, $shopify->sync_total) / $shopify->sync_total) : 0; @endphp
                <div class="mt-4">
                    <div class="flex items-center justify-between text-xs text-muted">
                        <span>{{ $shopify->sync_total > 0 ? 'Importing products — '.number_format(min($shopify->sync_done, $shopify->sync_total)).' of '.number_format($shopify->sync_total) : 'Reading your Shopify store…' }}</span>
                        <span class="tabular-nums">{{ $sp }}%</span>
                    </div>
                    <div class="mt-1 h-2 overflow-hidden rounded-full bg-surface-2" role="progressbar" aria-label="Shopify import progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $sp }}">
                        <div class="h-full rounded-full bg-accent transition-[width] duration-700 ease-out" style="width: {{ $sp }}%"></div>
                    </div>
                    <p class="mt-1 text-xs text-muted">Photos download in the background after each product. You can leave this page.</p>
                </div>
            @endif

            @if (! $shopify->approved_at)
                @if ($shopify->sync_status === 'checking')
                    <p class="mt-4 rounded-lg bg-surface-2 px-3 py-2 text-sm" role="status">Comparing your Shopify store with your listings. This takes a minute or two. Nothing is changed.</p>
                @elseif ($pv = $shopify->preview)
                    <div class="mt-4 rounded-xl border border-line p-4">
                        <h3 class="font-semibold">What will happen when you start</h3>
                        <ul class="mt-2 space-y-1 text-sm">
                            <li><b class="tabular-nums">{{ number_format($pv['matched']) }}</b> of your listings match a Shopify product. They are updated, not added twice.</li>
                            <li><b class="tabular-nums">{{ number_format($pv['new_live']) }}</b> new products go live, and <b class="tabular-nums">{{ number_format($pv['new_hidden']) }}</b> are added but hidden (draft or archived in Shopify, or no price).</li>
                            @if ($pv['goes_live'] || $pv['goes_hidden'])
                                <li><b class="tabular-nums">{{ number_format($pv['goes_live']) }}</b> hidden listings go live and <b class="tabular-nums">{{ number_format($pv['goes_hidden']) }}</b> live listings are hidden, to match Shopify.</li>
                            @endif
                            @if ($pv['not_parts'])
                                <li><b class="tabular-nums">{{ number_format($pv['not_parts']) }}</b> are left out because they aren't parts (gift cards, shipping protection).</li>
                            @endif
                            @if ($pv['only_here'])
                                <li><b class="tabular-nums">{{ number_format($pv['only_here']) }}</b> of your listings aren't in Shopify. They stay as they are.</li>
                            @endif
                        </ul>
                        <p class="mt-3 text-xs text-muted">Title, description, brand, price, stock, weight, options, photos and live/hidden status will follow Shopify. Category and vehicle fit stay as you set them here.</p>
                    </div>
                @endif
            @endif

            @if ($shopify->approved_at)
                <div class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-line p-4">
                    <div class="min-w-0 flex-1 basis-60">
                        <h3 class="text-sm font-semibold">Panmotive sales lower your Shopify stock: {{ $shopify->canWriteStock() ? 'On' : 'Off' }}</h3>
                        <p class="mt-1 text-xs text-muted">
                            @if ($shopify->canWriteStock())
                                When an order here is paid, the same quantity comes off in Shopify. If you cancel it, or put a return back in stock, it is added again. Change prices, stock and photos in Shopify, not here.
                                @if (\App\Services\Shopify\ShopifyStockPusher::testPayments())
                                    <span class="mt-1 block text-amber-700 dark:text-amber-400">Payments on Panmotive are still in test mode, so orders don't change your Shopify stock until live payments are on.</span>
                                @endif
                            @else
                                Right now a sale here doesn't change your Shopify stock, so the last one could sell in both places. Allow it once in Shopify to turn this on.
                            @endif
                        </p>
                    </div>
                    @unless ($shopify->canWriteStock())
                        <a href="{{ route('seller.shopify.connect', ['shop' => $shopify->shop_domain]) }}" class="btn-accent btn-sm shrink-0">Allow stock updates</a>
                    @endunless
                </div>

                <div class="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-line p-4">
                    <div class="min-w-0 flex-1 basis-60">
                        <h3 class="text-sm font-semibold">Keep my own weights on Panmotive: {{ $shopify->keep_own_weights ? 'On' : 'Off' }}</h3>
                        <p class="mt-1 text-xs text-muted">
                            @if ($shopify->keep_own_weights)
                                Weights here stay as you set them, and Shopify doesn't change them. Everything else still follows Shopify. A new Shopify product starts with its Shopify weight. Change weights in the product form or with
                                <a href="{{ route('seller.products.bulk-update') }}" class="underline">Update by spreadsheet</a>.
                            @else
                                Weights are copied from Shopify. Turn this on if your Shopify weights are set for something else, like international shipping. Weights set the price of shipping labels and return labels here.
                            @endif
                        </p>
                    </div>
                    <button wire:click="shopifyKeepWeights({{ $shopify->keep_own_weights ? 'false' : 'true' }})"
                        @if ($shopify->keep_own_weights) wire:confirm="Copy weights from Shopify again? Weights you set here will be replaced." @endif
                        class="{{ $shopify->keep_own_weights ? 'btn-outline' : 'btn-accent' }} btn-sm shrink-0">{{ $shopify->keep_own_weights ? 'Use Shopify weights' : 'Turn on' }}</button>
                </div>
            @endif

            @if ($shopify->last_error)
                <p class="mt-3 rounded-lg bg-amber-500/10 px-3 py-2 text-xs text-amber-700 dark:text-amber-400">{{ $shopify->last_error }}</p>
            @endif

            <div class="mt-5 flex flex-wrap gap-2">
                @if ($shopify->approved_at)
                    <button wire:click="shopifySyncNow" class="btn-outline btn-sm" @disabled($shopify->sync_status === 'running')>Sync all products now</button>
                @elseif ($shopify->sync_status !== 'checking')
                    @if ($shopify->preview)
                        <button wire:click="shopifyStart" wire:loading.attr="disabled" class="btn-accent btn-sm">Start syncing</button>
                    @endif
                    <button wire:click="shopifyCheckAgain" class="btn-outline btn-sm">Check again</button>
                @endif
                <a href="{{ route('seller.products.index') }}" class="btn-ghost btn-sm">View products</a>
                <button wire:click="shopifyDisconnect" wire:confirm="Stop syncing with Shopify? Your products stay on Panmotive, but changes in Shopify won't show here any more." class="btn-ghost btn-sm text-rose-600">Disconnect</button>
            </div>
        @elseif (! $shopifyReady)
            <p class="mt-4 rounded-lg bg-surface-2 px-3 py-2 text-sm text-muted">Shopify connection is coming soon.</p>
        @else
            @if ($shopify?->last_error)
                <p class="mt-3 rounded-lg bg-amber-500/10 px-3 py-2 text-xs text-amber-700 dark:text-amber-400">{{ $shopify->last_error }}</p>
            @endif
            <form method="GET" action="{{ route('seller.shopify.connect') }}" class="mt-4 flex flex-wrap items-end gap-3">
                <div class="min-w-[220px] flex-1">
                    <label class="label" for="shopify-shop">Your Shopify store address</label>
                    <input id="shopify-shop" name="shop" required class="input h-10 text-sm" placeholder="your-store.myshopify.com" value="{{ $shopify?->shop_domain }}">
                </div>
                <button class="btn-accent">{{ $shopify ? 'Connect again' : 'Connect Shopify' }}</button>
            </form>
            <p class="mt-2 text-xs text-muted">In Shopify you'll allow us to read your products and to change stock. The only thing we change there is the stock of parts you sell here.</p>
        @endif
    </section>

    {{-- Tokens --}}
    <section class="card mt-6 p-6" data-reveal>
        <h2 class="font-bold">Access tokens</h2>

        @if ($freshToken)
            <div class="mt-3 rounded-xl border border-accent/40 bg-accent/5 p-3">
                <p class="text-xs font-semibold text-accent">Copy this now — it won't be shown again</p>
                <div class="mt-1 flex items-center gap-2" x-data="{ c: false }">
                    <code class="flex-1 overflow-x-auto rounded bg-surface-2 px-2 py-1 text-xs">{{ $freshToken }}</code>
                    <button @click="navigator.clipboard.writeText('{{ $freshToken }}'); c = true; setTimeout(() => c = false, 1500)" class="btn-outline btn-sm" x-text="c ? 'Copied' : 'Copy'"></button>
                </div>
            </div>
        @endif

        <form wire:submit="createToken" class="mt-4 flex flex-wrap items-end gap-3">
            <div class="min-w-[180px] flex-1">
                <label class="label" for="tk-name">Name</label>
                <input id="tk-name" wire:model="tokenName" class="input h-10 text-sm" placeholder="Warehouse sync">
                @error('tokenName') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
            </div>
            <div>
                <span class="label">Scopes</span>
                <div class="flex flex-wrap gap-2 text-xs">
                    @foreach ($abilities as $a)
                        <label class="inline-flex items-center gap-1"><input type="checkbox" value="{{ $a }}" wire:model="tokenAbilities" class="rounded border-line text-accent focus:ring-accent"> {{ $a }}</label>
                    @endforeach
                </div>
            </div>
            <button class="btn-accent btn-sm">Create token</button>
        </form>

        <table class="mt-4 w-full text-sm">
            <tbody class="divide-y divide-line">
                @forelse ($tokens as $t)
                    <tr class="{{ $t->revoked_at ? 'opacity-50' : '' }}">
                        <td class="py-2">
                            <p class="font-medium">{{ $t->name }}</p>
                            <p class="text-xs text-muted">{{ $t->preview }}… · {{ implode(', ', $t->abilities) }}</p>
                        </td>
                        <td class="py-2 text-xs text-muted">{{ $t->last_used_at ? 'used '.$t->last_used_at->diffForHumans() : 'never used' }}</td>
                        <td class="py-2 text-right">
                            @if ($t->revoked_at)
                                <span class="text-xs text-muted">revoked</span>
                            @else
                                <button wire:click="revokeToken({{ $t->id }})" wire:confirm="Revoke this token?" class="text-xs text-muted hover:text-rose-500">Revoke</button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td class="py-4 text-sm text-muted">No tokens yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>

    {{-- Webhooks --}}
    <section class="card mt-6 p-6" data-reveal>
        <h2 class="font-bold">Webhook endpoints</h2>
        <p class="mt-1 text-xs text-muted">We POST signed JSON to https URLs. Check <code>X-Panmotive-Signature</code> = HMAC-SHA256 of the raw body using the endpoint's secret, and reply 2xx within 8 seconds. Failed deliveries retry 4 times.</p>

        <form wire:submit="addEndpoint" class="mt-4 flex flex-wrap items-end gap-3">
            <div class="min-w-[220px] flex-1">
                <label class="label" for="wh-url">Endpoint URL</label>
                <input id="wh-url" wire:model="hookUrl" class="input h-10 text-sm" placeholder="https://my-erp.example.com/panmotive">
                @error('hookUrl') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
            </div>
            <div>
                <span class="label">Events</span>
                <div class="flex flex-wrap gap-2 text-xs">
                    @foreach ($events as $e)
                        <label class="inline-flex items-center gap-1"><input type="checkbox" value="{{ $e }}" wire:model="hookEvents" class="rounded border-line text-accent focus:ring-accent"> {{ $e }}</label>
                    @endforeach
                </div>
            </div>
            <button class="btn-accent btn-sm">Add</button>
        </form>
        @error('hookEvents') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror

        <div class="mt-4 space-y-2">
            @forelse ($endpoints as $ep)
                <div class="rounded-xl border border-line p-3 {{ $ep->is_active ? '' : 'opacity-60' }}">
                    <div class="flex items-center justify-between gap-3">
                        <code class="truncate text-xs">{{ $ep->url }}</code>
                        <div class="flex shrink-0 items-center gap-3 text-xs">
                            <span class="text-muted">{{ $ep->last_status ?? 'never fired' }}</span>
                            <button wire:click="sendTest({{ $ep->id }})" wire:loading.attr="disabled" wire:target="sendTest({{ $ep->id }})" class="font-medium text-accent">Send test</button>
                            <button wire:click="toggleEndpoint({{ $ep->id }})" class="font-medium text-accent">{{ $ep->is_active ? 'Pause' : 'Resume' }}</button>
                            <button wire:click="deleteEndpoint({{ $ep->id }})" wire:confirm="Delete this endpoint?" class="text-muted hover:text-rose-500" aria-label="Delete endpoint"><x-ui.icon name="trash" class="w-4 h-4" /></button>
                        </div>
                    </div>
                    <p class="mt-1 text-xs text-muted">{{ implode(', ', $ep->events) }}</p>
                    <div class="mt-2 flex flex-wrap items-center gap-2 text-xs" x-data="{ copied: false }">
                        <span class="text-muted">Signing secret</span>
                        <code class="rounded bg-surface-2 px-1.5 py-0.5">{{ $revealedId === $ep->id ? $ep->secret : 'whsec_••••••••••••' }}</code>
                        <button wire:click="reveal({{ $ep->id }})" class="font-medium text-accent">{{ $revealedId === $ep->id ? 'Hide' : 'Reveal' }}</button>
                        @if ($revealedId === $ep->id)
                            <button type="button" @click="navigator.clipboard.writeText(@js($ep->secret)); copied = true; setTimeout(() => copied = false, 1500)" class="font-medium text-accent" x-text="copied ? 'Copied!' : 'Copy'"></button>
                        @endif
                        <button wire:click="rotateSecret({{ $ep->id }})" wire:confirm="Create a new secret? The old one stops working right away." class="text-muted hover:text-fg">Rotate</button>
                    </div>
                    @if ($ep->deliveries->isNotEmpty())
                        <details class="mt-2 text-xs">
                            <summary class="cursor-pointer text-muted">Recent deliveries</summary>
                            <ul class="mt-1 divide-y divide-line">
                                @foreach ($ep->deliveries as $d)
                                    <li class="flex justify-between gap-2 py-1">
                                        <span><span class="{{ $d->success ? 'text-emerald-600' : 'text-rose-500' }}">{{ $d->success ? '✓' : '✗' }} {{ $d->status }}</span> · {{ $d->event }}{{ $d->error ? ' · '.Str::limit($d->error, 60) : '' }}</span>
                                        <span class="shrink-0 text-muted">{{ $d->created_at->diffForHumans() }}{{ $d->duration_ms !== null ? ' · '.$d->duration_ms.'ms' : '' }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </details>
                    @endif
                </div>
            @empty
                <p class="text-sm text-muted">No endpoints yet.</p>
            @endforelse
        </div>
    </section>
</div>
