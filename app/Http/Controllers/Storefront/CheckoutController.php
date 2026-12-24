<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Cart\CartService;
use App\Services\Marketing\CouponService;
use App\Services\Orders\CheckoutAttribution;
use App\Services\Orders\CheckoutProblem;
use App\Services\Orders\CheckoutService;
use App\Services\Shipping\ShippingEstimateService;
use App\Services\Shop\CartSummary;
use App\Services\Tax\SalesTaxService;
use Illuminate\Http\Request;

class CheckoutController extends Controller
{
    public function index(CartService $cart, CouponService $coupons, ShippingEstimateService $shipping, CheckoutService $checkout)
    {
        $lines = $cart->lines();
        $subtotal = (float) $lines->sum('line_total');

        $discount = 0.0;
        if ($code = session('checkout.coupon_code')) {
            $result = $coupons->validate($code, auth()->user(), $subtotal, $lines);
            $discount = $result['valid'] ? $result['discount'] : 0.0;
        }

        $ship = $shipping->estimate($lines, auth()->user(), null, (array) session('checkout.speeds', []));
        $bundle = $cart->bundleDiscount();

        return view('storefront.checkout.index', [
            'phone' => CartSummary::build($cart, $checkout, auth()->user(), session('checkout.coupon_code')),
            'lines' => $lines,
            'grouped' => CheckoutService::groupBySeller($lines),
            'subtotal' => $subtotal,
            'discount' => $discount,
            'bundleSavings' => $bundle['total'],
            'bundlesApplied' => $bundle['applied'],
            'shipping' => $ship['shipping'],
            'shippingFree' => $ship['free'],
            'shipOptions' => $ship['options'],
            'shipSpeeds' => $ship['speeds'],
            'shipPer' => $ship['per_seller'],
            'couponCode' => session('checkout.coupon_code'),
            'taxCollecting' => app(SalesTaxService::class)->enabled(),
            'fit' => app(\App\Services\FitGuarantee::class)->check($lines),
            'start' => CheckoutService::startingAddress(auth()->user()),
        ]);
    }

    public function applyCoupon(Request $request, CouponService $coupons, CartService $cart)
    {
        $request->validate(['code' => 'required|string|max:64']);

        $result = $coupons->validate($request->code, auth()->user(), $cart->subtotal(), $cart->lines());

        if ($request->expectsJson()) {
            if (! $result['valid']) {
                return response()->json(['message' => $result['message']], 422);
            }
            session(['checkout.coupon_code' => strtoupper($request->code)]);

            return response()->json(['code' => strtoupper($request->code), 'discount' => round((float) $result['discount'], 2)]);
        }

        if (! $result['valid']) {
            return back()->withErrors(['coupon' => $result['message']]);
        }

        session(['checkout.coupon_code' => strtoupper($request->code)]);

        return back()->with('success', 'Coupon applied!');
    }

    public function removeCoupon()
    {
        session()->forget('checkout.coupon_code');

        return response()->json(['ok' => true]);
    }

    /** The buyer picks a delivery speed for one store's parcel; remembered for this checkout. */
    public function speed(Request $request, CartService $cart, CheckoutService $checkout)
    {
        $data = $request->validate([
            'seller_id' => 'required|integer',
            'speed' => 'required|in:'.implode(',', array_keys(\App\Models\ShippingPolicy::SPEEDS)),
            'state' => 'nullable|string|max:2',
        ]);
        session(['checkout.speeds' => [(int) $data['seller_id'] => $data['speed']] + (array) session('checkout.speeds', [])]);

        return response()->json(CartSummary::build($cart, $checkout, auth()->user(), session('checkout.coupon_code'), $data['state'] ?? null));
    }

    /** The phone checkout re-prices as the state or coupon changes, like the app. */
    public function quote(Request $request, CartService $cart, CheckoutService $checkout)
    {
        $data = $request->validate(['state' => 'nullable|string|max:2']);

        return response()->json(CartSummary::build($cart, $checkout, auth()->user(), session('checkout.coupon_code'), $data['state'] ?? null));
    }

    public function store(Request $request, CartService $cart, CheckoutService $checkout)
    {
        if ($cart->isEmpty()) {
            return redirect()->route('cart.index')->with('status', 'Your cart is empty.');
        }

        $data = $request->validate(
            CheckoutService::addressRules(guest: ! auth()->check()) + CheckoutService::billingRules(),
            CheckoutService::addressMessages() + CheckoutService::billingMessages(),
        );

        try {
            $order = $checkout->place(
                $cart, auth()->user(), $data, session('checkout.coupon_code'),
                auth()->check() && $request->boolean('use_credits'),
                CheckoutAttribution::cookiesFrom($request),
                CheckoutService::billingFrom($data),
                (array) session('checkout.speeds', []),
            );
        } catch (CheckoutProblem $problem) {
            return $problem->field === 'cart'
                ? redirect()->route('cart.index')->with('status', $problem->getMessage())
                : back()->withInput()->withErrors([$problem->field => $problem->getMessage()]);
        }

        session()->forget(['checkout.coupon_code', 'checkout.speeds']);

        $paymentIntent = $checkout->pay($order);
        if (! $paymentIntent) {
            return redirect()->route('checkout.confirmation', $order->order_number)
                ->with('success', 'Order placed — fully covered by your credits.');
        }

        session(['checkout.last_order' => $order->order_number]);

        return view('storefront.checkout.pay', [
            'order' => $order,
            'clientSecret' => $paymentIntent->client_secret,
        ]);
    }

    public function confirmation(string $orderNumber)
    {
        $order = Order::query()
            ->where('order_number', $orderNumber)
            ->with('items')
            ->firstOrFail();

        // Guests may only see the confirmation right after placing (session hint).
        abort_unless(
            $order->buyer_id === auth()->id()
            || session('checkout.last_order') === $order->order_number
            || (auth()->check() && auth()->user()->hasAnyRole(['super_admin', 'support_agent'])),
            403
        );

        // The buyer is usually back before Stripe's webhook: confirm the payment now.
        app(\App\Services\Payments\OrderPaymentSync::class)->check($order);

        return view('storefront.checkout.confirmation', compact('order'));
    }

    /** "(555) 123-4567" → "+15551234567"; other countries keep their own digits with a "+". */
    public static function cleanPhone(string $phone): string
    {
        return CheckoutService::cleanPhone($phone);
    }
}
