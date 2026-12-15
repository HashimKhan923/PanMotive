@extends('layouts.storefront')

@section('title', 'Account | ' . config('app.name'))

@section('content')
@include('storefront.phone.partials.account-body')
@endsection
