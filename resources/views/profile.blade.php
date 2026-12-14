@extends('layouts.storefront')

@section('title', 'Profile & password | ' . config('app.name'))

@section('content')
    {{-- Phones: the app's Profile & password screen. --}}
    <livewire:storefront.phone-profile />

    <div class="hidden md:block">
        <header class="border-b border-line bg-surface">
            <div class="container-x py-6">
                <h1 class="text-xl font-bold">{{ __('Profile') }}</h1>
                <p class="mt-1 text-sm text-muted">Manage how you sign in and how we reach you.</p>
            </div>
        </header>

        <div class="container-x max-w-3xl space-y-6 py-10">
            <div class="card p-6 sm:p-8" data-reveal>
                <div class="max-w-xl">
                    <livewire:profile.update-profile-information-form />
                </div>
            </div>

            <div class="card p-6 sm:p-8" data-reveal>
                <div class="max-w-xl">
                    <livewire:profile.update-password-form />
                </div>
            </div>

            <div class="card p-6 sm:p-8" data-reveal>
                <div class="max-w-xl">
                    <livewire:profile.delete-user-form />
                </div>
            </div>
        </div>
    </div>
@endsection
