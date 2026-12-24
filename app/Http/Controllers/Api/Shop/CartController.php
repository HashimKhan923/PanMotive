<?php

namespace App\Http\Controllers\Api\Shop;

use App\Http\Controllers\Controller;
use App\Models\Bundle;
use App\Models\Order;
use App\Models\Product;
use App\Services\Cart\CartService;
use App\Services\Marketing\CouponService;
use App\Services\Orders\CheckoutProblem;
use App\Services\Orders\CheckoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * The cart and checkout in the shopping app. Guests' carts live on the phone's device id; signing in
 * moves the cart into the account. Placing an order uses the same CheckoutService as the website, then
 * the app takes the card / Apple Pay / Google Pay payment with Stripe's payment sheet.
 */
class CartController extends Controller
{
    /** The cart with everything the cart and checkout screens show. Optional ?coupon= and ?state=. */
    public function show(Request $request, CartService $cart, CheckoutService $checkout): JsonResponse
    {
        $request->validate(['coupon' => 'nullable|string|max:64', 'state' => 'nullable|string|max:120']);

        return response()->json($this->summary($cart, $checkout, $request->input('coupon'), $request->input('state')));
    }

    public function add(Request $request, CartService $cart, CheckoutService $checkout): JsonResponse
    {
        $data = $request->validate([
            'product_id' => 'required|integer|exists:products,id',
            'variant_id' => 'nullable|integer|exists:product_variants,id',
            'quantity' => 'nullable|integer|min:1|max:99',
        ]);

        $product = Product::where('id', $data['product_id'])->listed()->firstOrFail();
        if ($product->seller?->sellerProfile?->salesPaused()) {
            return $this->problem('This seller is away and not taking orders right now.');
        }

        $variantId = null;
        if ($product->hasVariants()) {
            $variant = $product->activeVariants()->find($data['variant_id'] ?? null);
            if (! $variant) {
                return $this->problem('Please choose an option.');
            }
            if ((int) $variant->quantity < 1) {
                return $this->problem('Sorry — that option just sold out.');
            }
            $variantId = $variant->id;
        } elseif ((int) $product->quantity < 1) {
            return $this->problem('Sorry — that part just sold out.');
        }

        $cart->add($product->id, (int) ($data['quantity'] ?? 1), $variantId);

        return response()->json(['message' => 'Added to cart'] + $this->summary($cart, $checkout));
    }

    public function update(Request $request, CartService $cart, CheckoutService $checkout): JsonResponse
    {
        $data = $request->validate([
            'product_id' => 'required|integer',
            'variant_id' => 'nullable|integer',
            'quantity' => 'required|integer|min:0|max:99',
        ]);

        // Never more than what's in stock.
        $product = Product::find($data['product_id']);
        $max = $data['variant_id'] ?? null
            ? (int) ($product?->variants()->whereKey($data['variant_id'])->value('quantity') ?? 0)
            : (int) ($product?->quantity ?? 0);
        $cart->setQuantity($data['product_id'], min($data['quantity'], max(0, $max)), $data['variant_id'] ?? null);

        return response()->json($this->summary($cart, $checkout, $request->input('coupon'), $request->input('state')));
    }

    public function remove(Request $request, CartService $cart, CheckoutService $checkout): JsonResponse
    {
        $data = $request->validate(['product_id' => 'required|integer', 'variant_id' => 'nullable|integer']);
        $cart->remove($data['product_id'], $data['variant_id'] ?? null);

        return response()->json($this->summary($cart, $checkout, $request->input('coupon'), $request->input('state')));
    }

    /** "Save for later": like the website's cart, the part moves to saved items and leaves the cart. */
    public function saveForLater(Request $request, CartService $cart, CheckoutService $checkout, \App\Services\Cart\WishlistService $wishlist): JsonResponse
    {
        $data = $request->validate(['product_id' => 'required|integer|exists:products,id', 'variant_id' => 'nullable|integer']);
        if (! $wishlist->has((int) $data['product_id'])) {
            $wishlist->toggle((int) $data['product_id']);
        }
        $cart->remove($data['product_id'], $data['variant_id'] ?? null);

        return response()->json($this->summary($cart, $checkout, $request->input('coupon'), $request->input('state')));
    }

    /** Put every item of a seller's bundle in the cart so the bundle discount applies. */
    public function addBundle(Bundle $bundle, CartService $cart, CheckoutService $checkout): JsonResponse
    {
        $bundle->load('products');
        abort_unless($bundle->is_active && $bundle->isAvailable(), 404);
        if ($bundle->products->contains(fn ($p) => $p->hasVariants())) {
            return $this->problem('Some items in this bundle have options — add each one from its listing to choose.');
        }
        foreach ($bundle->products as $product) {
            $cart->add($product->id, (int) $product->pivot->quantity);
        }

        return response()->json([
            'message' => "\"{$bundle->title}\" added — you're saving \$".number_format($bundle->savings(), 2).'.',
        ] + $this->summary($cart, $checkout));
    }

    /** Check a coupon code before checkout (the app keeps the code and sends it with the order). */
    public function coupon(Request $request, CartService $cart, CouponService $coupons): JsonResponse
    {
        $request->validate(['code' => 'required|string|max:64']);
        $result = $coupons->validate((string) $request->code, $request->user(), $cart->subtotal(), $cart->lines());

        return $result['valid']
            ? response()->json(['valid' => true, 'code' => strtoupper((string) $request->code), 'discount' => round((float) $result['discount'], 2), 'message' => 'Coupon applied!'])
            : response()->json(['valid' => false, 'message' => $result['message']], 422);
    }

    /** Where the buyer's last order went, so checkout starts filled in like the website's. */
    public function startingAddress(Request $request): JsonResponse
    {
        return response()->json(['address' => (object) CheckoutService::startingAddress($request->user())]);
    }

    /**
     * Place the order. Returns the order and, unless store credit covered it all, the Stripe payment
     * for the app's payment sheet. The order is paid once Stripe confirms (webhook) — the app then
     * polls GET /orders/{number}/status.
     */
    public function checkout(Request $request, CartService $cart, CheckoutService $checkout): JsonResponse
    {
        if (! config('marketplace.platform.checkout_enabled', true)) {
            return $this->problem('Checkout is paused for a short time. Your cart is saved.', 'checkout_paused', 503);
        }
        $user = $request->user();
        $data = $request->validate(
            CheckoutService::addressRules(guest: ! $user) + CheckoutService::billingRules() + ['coupon' => 'nullable|string|max:64', 'use_credits' => 'nullable|boolean'] + self::speedRules(),
            CheckoutService::addressMessages() + CheckoutService::billingMessages(),
        );

        try {
            $order = $checkout->place(
                $cart, $user,
                collect($data)->only(['name', 'line1', 'line2', 'city', 'state', 'postal_code', 'country', 'phone', 'email'])->all(),
                $data['coupon'] ?? null,
                $user && (bool) ($data['use_credits'] ?? false),
                [],
                CheckoutService::billingFrom($data),
                (array) ($data['speeds'] ?? []),
            );
        } catch (CheckoutProblem $problem) {
            return response()->json(['message' => $problem->getMessage(), 'errors' => [$problem->field => [$problem->getMessage()]]], 422);
        }

        $intent = $checkout->pay($order);

        return response()->json([
            'order' => [
                'number' => $order->order_number,
                'total' => round((float) $order->total, 2),
                'status' => $order->fresh()->status->value,
                'access' => $user ? null : self::guestAccess($order),
            ],
            'payment' => $intent ? [
                'client_secret' => $intent->client_secret,
                'publishable_key' => config('services.stripe.key'),
                'merchant_name' => config('app.name'),
                'amount' => (int) round($order->total * 100),
            ] : null,
        ], 201);
    }

    /** A guest's order can't be looked up by number alone: this signed key proves they placed it. */
    public static function guestAccess(Order $order): string
    {
        return hash_hmac('sha256', 'app-order:'.$order->order_number, (string) config('app.key'));
    }

    /** @return array<string, mixed> */
    private function summary(CartService $cart, CheckoutService $checkout, ?string $coupon = null, ?string $state = null): array
    {
        // The app sends the delivery speed per store as speeds[<seller_id>]=expedited.
        $speeds = request()->validate(self::speedRules())['speeds'] ?? [];

        return \App\Services\Shop\CartSummary::build($cart, $checkout, request()->user(), $coupon, $state, (array) $speeds);
    }

    /** @return array<string, string> */
    public static function speedRules(): array
    {
        return ['speeds' => 'nullable|array', 'speeds.*' => 'in:'.implode(',', array_keys(\App\Models\ShippingPolicy::SPEEDS))];
    }

    private function problem(string $message, string $code = 'cart', int $status = 422): JsonResponse
    {
        return response()->json(['message' => $message, 'code' => $code], $status);
    }
}
