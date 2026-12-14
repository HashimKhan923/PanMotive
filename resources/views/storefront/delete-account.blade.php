@extends('layouts.storefront')

@section('title', 'Delete account | ' . config('app.name'))

@section('content')
    <div class="md:container-x md:max-w-lg md:py-10">
        <h1 class="mb-4 hidden text-2xl font-bold md:block">Delete account</h1>
        <livewire:storefront.phone-delete-account />
    </div>
@endsection
