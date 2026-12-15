<?php

namespace App\Http\Controllers\Storefront;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;

class OrderController extends Controller
{
    /** Filters on the orders list: key => [label, item statuses that put an order in it]. */
    public const FILTERS = [
        'open' => ['In progress', ['placed', 'paid', 'seller_accepted', 'shipped', 'out_for_delivery']],
        'delivered' => ['Delivered', ['delivered', 'payout_released']],
        'returns' => ['Returns', ['return_requested', 'return_approved', 'refunded', 'disputed']],
        'cancelled' => ['Cancelled', ['cancelled']],
    ];

    public function index(\Illuminate\Http\Request $request)
    {
        $filter = array_key_exists((string) $request->query('filter'), self::FILTERS) ? (string) $request->query('filter') : 'all';
        $q = trim(mb_substr((string) $request->query('q', ''), 0, 100));

        $orders = Order::where('buyer_id', auth()->id())
            ->when($filter !== 'all', fn ($w) => $w->whereHas('items', fn ($i) => $i->whereIn('status', self::FILTERS[$filter][1])))
            ->when($q !== '', fn ($w) => $w->where(fn ($s) => $s->where('order_number', 'like', '%'.$q.'%')
                ->orWhereHas('items', fn ($i) => $i->where('product_title', 'like', '%'.$q.'%'))))
            ->with('items.product.media', 'items.seller.sellerProfile')
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('storefront.orders.index', compact('orders', 'filter', 'q'));
    }

    /** A printable receipt for the whole order. */
    public function receipt(Order $order)
    {
        abort_unless($order->buyer_id === auth()->id(), 403);
        $order->load('items.seller.sellerProfile');

        return view('storefront.orders.receipt', ['order' => $order]);
    }

    public function show(Order $order)
    {
        abort_unless($order->buyer_id === auth()->id(), 403);

        $order->load('items');

        return view('storefront.orders.show', ['order' => $order, 'phone' => \App\Services\Shop\OrderDetail::detail($order, auth()->user())]);
    }

    /** Open (or reuse) a message thread with the seller of one line, tied to this order. */
    public function contactSeller(\App\Models\OrderItem $orderItem, \App\Services\MessagingService $messaging)
    {
        $order = $orderItem->order;
        abort_unless($order->buyer_id === auth()->id(), 403);
        abort_unless($orderItem->seller, 404);

        $conversation = $messaging->threadFor(auth()->user(), $orderItem->seller, null, $order);

        return redirect()->route('messages.index', ['c' => $conversation->id]);
    }

    /** Finish paying an order that's still awaiting payment (e.g. a Subscribe & Save order). */
    public function pay(Order $order, \App\Services\Payments\CheckoutPaymentService $payments)
    {
        abort_unless($order->buyer_id === auth()->id(), 403);

        // Never offer a second payment for an order Stripe has already been paid for.
        if (app(\App\Services\Payments\OrderPaymentSync::class)->check($order) === 'processing') {
            return redirect()->route('orders.show', $order)->with('status', 'Your payment is still processing. We\'ll email you when it clears.');
        }

        if ($order->status !== OrderStatus::Placed) {
            return redirect()->route('orders.show', $order)
                ->with('status', $order->status === OrderStatus::Cancelled ? 'This order was cancelled.' : 'This order is already paid.');
        }

        try {
            $intent = $payments->intentFor($order);
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('orders.show', $order)->withErrors(['pay' => 'Card payments aren\'t available right now — please try again shortly.']);
        }

        session(['checkout.last_order' => $order->order_number]);

        return view('storefront.checkout.pay', ['order' => $order, 'clientSecret' => $intent->client_secret]);
    }

    public function confirmDelivery(OrderItem $orderItem, \App\Services\Buyer\OrderActions $actions)
    {
        abort_unless($orderItem->order->buyer_id === auth()->id(), 403);

        try {
            $actions->confirmDelivery($orderItem, auth()->user());
        } catch (\App\Services\Buyer\OrderActionRefused $e) {
            abort($e->status, $e->getMessage());
        }

        return back()->with('success', 'Delivery confirmed — thanks!');
    }
}
