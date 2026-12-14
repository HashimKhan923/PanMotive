{{-- Track an order = the app's (mobile/src/app/track.tsx). --}}
<form method="POST" action="{{ route('track.lookup') }}" class="pa-flow md:hidden">
    @csrf
    <p class="pa-body pa-muted mb-4">Enter the order number from your receipt email and the email you used at checkout.</p>

    <label class="mb-3 block">
        <span class="sr-only">Order number</span>
        <input name="order_number" value="{{ old('order_number') }}" required autocomplete="off" autocapitalize="characters"
               class="pa-input {{ $errors->has('order_number') ? 'is-error' : '' }}" placeholder="Order number, e.g. PM-AB12CD34EF">
        @error('order_number')<span class="pa-err">{{ $message }}</span>@enderror
    </label>
    <label class="mb-3 block">
        <span class="sr-only">Email</span>
        <input name="email" type="email" value="{{ old('email', auth()->user()?->email) }}" required autocomplete="email" inputmode="email"
               class="pa-input {{ $errors->has('email') ? 'is-error' : '' }}" placeholder="Email">
        @error('email')<span class="pa-err">{{ $message }}</span>@enderror
    </label>

    <p class="pa-small pa-muted">
        Have an account? Your orders are under
        @auth
            <a href="{{ route('orders.index') }}" class="underline">Account → Orders</a>.
        @else
            Account → Orders.
        @endauth
    </p>

    <div class="pa-paybar md:hidden">
        <button class="pa-btn pa-btn-primary pa-btn-lg w-full">Find my order</button>
    </div>
</form>
