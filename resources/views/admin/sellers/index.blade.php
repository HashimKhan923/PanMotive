@extends('layouts.admin')

@section('title', 'Sellers')

@section('content')
<x-admin.header title="Sellers" subtitle="Approve applications, set commission, hold payouts, and suspend stores." />

<x-admin.tabs :tabs="$tabs" :current="$status" />

<x-admin.filters :search="request('q', '')" placeholder="Store name or email">
    @if ($status)<input type="hidden" name="status" value="{{ $status }}">@endif
    <select name="tier" class="input h-9 !w-auto !py-0 text-sm" aria-label="Tier">
        <option value="">All tiers</option>
        @foreach ($tiers as $key => $t)<option value="{{ $key }}" @selected(request('tier') === $key)>{{ $t['label'] }}</option>@endforeach
    </select>
</x-admin.filters>

<x-admin.card flush>
    @if ($sellers->isEmpty())
        <x-admin.empty icon="store" title="No sellers here" text="Nothing matches this tab and search." />
    @else
        <table class="adm-table">
            <thead><tr><th>Store</th><th>Status</th><th>Setup</th><th>Tier</th><th class="num">Commission</th><th class="num">Live listings</th><th class="num">Sales</th><th>Applied</th><th></th></tr></thead>
            <tbody>
                @foreach ($sellers as $s)
                    <tr>
                        <td>
                            <a href="{{ route('admin.sellers.show', $s) }}" class="font-medium hover:text-accent">{{ $s->business_name }}</a>
                            <p class="text-xs text-muted">{{ $s->user?->email }}</p>
                        </td>
                        <td class="whitespace-nowrap">
                            <x-admin.status :value="$s->status" />
                            @if ($s->payouts_held)<x-admin.status value="held" label="Payouts held" />@endif
                        </td>
                        @php($stepLabels = ['Just signed up', 'Business details done', 'Shipping done', 'Payouts connected'])
                        @php($noPayoutAccount = (int) $s->setup_step >= 3 && (! $s->stripe_account_id || $s->hasDemoPayoutAccount()))
                        <td class="whitespace-nowrap text-xs {{ (int) $s->setup_step >= 3 && ! $noPayoutAccount ? 'text-emerald-600' : 'text-muted' }}">
                            {{ min(3, (int) $s->setup_step) }}/3 · {{ $noPayoutAccount ? 'No payout account yet' : $stepLabels[min(3, (int) $s->setup_step)] }}
                            @if ($s->user?->seller_signup_reminded_at)<p>Reminded {{ $s->user->seller_signup_reminded_at->format('M j') }}</p>@endif
                        </td>
                        <td class="whitespace-nowrap text-muted">{{ $s->tierLabel() }}</td>
                        <td class="num">{{ rtrim(rtrim(number_format($s->commissionRate(), 2), '0'), '.') }}%@if ($s->commission_rate_override !== null)<span class="text-accent" title="Set just for this store"> *</span>@endif</td>
                        <td class="num">{{ number_format($listings[$s->user_id] ?? 0) }}</td>
                        <td class="num">${{ number_format((float) ($sales[$s->user_id] ?? 0), 2) }}</td>
                        <td class="whitespace-nowrap text-muted">{{ $s->created_at->format('M j, Y') }}</td>
                        <td class="text-right">
                            @if ($s->status === 'pending')
                                @if ((int) $s->setup_step < 2 && $s->user)
                                    <x-admin.action :url="route('admin.sellers.remind-signup', $s->user)" label="Remind" size="xs" :title="'Remind '.$s->user->email" body="We email them a link to finish setting up their store." confirm="Send" />
                                @endif
                                <x-admin.action :url="route('admin.sellers.approve', $s)" label="Approve" tone="primary" size="xs" :body="(int) $s->setup_step < 1 ? 'They haven\'t entered their business details yet. Approve '.$s->business_name.' anyway?' : 'Approve '.$s->business_name.' to sell on Panmotive?'" />
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</x-admin.card>
<div class="mt-4">{{ $sellers->links() }}</div>
@endsection
