@extends('layouts.storefront')

@section('title', 'Help & support | ' . config('app.name'))
@section('meta_description', 'Ask about orders, shipping, returns or fitment and get an answer right away, or leave your email and a person from our support team replies.')

@section('content')
    <livewire:storefront.support-chat :page="true" />
@endsection
