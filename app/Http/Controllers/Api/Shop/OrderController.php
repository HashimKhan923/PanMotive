<?php

namespace App\Http\Controllers\Api\Shop;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\BuyerClaim;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ReturnRequest;
use App\Services\Buyer\OrderActionRefused;
use App\Services\Buyer\OrderActions;
use App\Services\FitGuarantee;
use App\Services\MessagingService;
use App\Services\Payments\CheckoutPaymentService;
use App\Services\Shop\OrderDetail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The buyer's orders in the app: list, detail + tracking timeline, pay now, delivery, returns, claims. */
class OrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        // Same filters + search as the website's order list.
        $filters = \App\Http\Controllers\Storefront\OrderController::FILTERS;
        $filter = array_key_exists((string) $request->input('filter'), $filters) ? (string) $request->input('filter') : 'all';
        $q = trim(mb_substr((string) $request->input('q', ''), 0, 100));

        $orders = Order::where('buyer_id', $request->user()->id)
            ->when($filter !== 'all', fn ($w) => $w->whereHas('items', fn ($i) => $i->whereIn('status', $filters[$filter][1])))
            ->when($q !== '', fn ($w) => $w->where(fn ($s) => $s->where('order_number', 'like', '%'.$q.'%')
                ->orWhereHas('items', fn ($i) => $i->where('product_title', 'like', '%'.$q.'%'))))
            ->with('items.product.media')->latest()
            ->paginate(15, ['*'], 'page', (int) $request->input('page', 1));

        return response()->json([
            'orders' => $orders->getCollection()->map(fn (Order $o) => OrderDetail::card($o))->values(),
            'meta' => \App\Http\Resources\Shop\ShopPresenter::page($orders),
        ]);
    }

    public function show(Request $request, string $number): JsonResponse
    {
        $order = $this->orderFor($request, $number);

        return response()->json(['order' => OrderDetail::detail($order, $request->user())]);
    }

    /** Polled by the app after the payment sheet, until Stripe has confirmed the payment. Guests send their access key. */
    public function status(Request $request, string $number): JsonResponse
    {
        $order = $this->orderFor($request, $number);

        // The app polls this after the pay sheet: ask Stripe ourselves, at most every few seconds.
        if ($order->status === OrderStatus::Placed && \Illuminate\Support\Facades\Cache::add("pay-sync:{$order->id}", 1, 4)) {
            app(\App\Services\Payments\OrderPaymentSync::class)->check($order);
        }

        return response()->json([
            'number' => $order->order_number,
            'status' => $order->status->value,
            'paid' => $order->status !== OrderStatus::Placed && $order->status !== OrderStatus::Cancelled,
            'total' => round((float) $order->total, 2),
        ]);
    }

    /** Pay for an order that's still awaiting payment (e.g. a Subscribe & Save order, or a payment sheet that was closed). */
    public function pay(Request $request, string $number, CheckoutPaymentService $payments): JsonResponse
    {
        $order = $this->orderFor($request, $number);
        if (app(\App\Services\Payments\OrderPaymentSync::class)->check($order) === 'processing') {
            return response()->json(['message' => 'Your payment is still processing.'], 422);
        }
        if ($order->status !== OrderStatus::Placed) {
            return response()->json(['message' => $order->status === OrderStatus::Cancelled ? 'This order was cancelled.' : 'This order is already paid.'], 422);
        }

        try {
            $intent = $payments->intentFor($order);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'Card payments aren\'t available right now — please try again shortly.'], 503);
        }

        return response()->json(['payment' => [
            'client_secret' => $intent->client_secret,
            'publishable_key' => config('services.stripe.key'),
            'merchant_name' => config('app.name'),
            'amount' => (int) round($order->total * 100),
        ]]);
    }

    public function confirmDelivery(Request $request, OrderItem $orderItem, OrderActions $actions): JsonResponse
    {
        $this->own($request, $orderItem);

        return $this->run(fn () => $actions->confirmDelivery($orderItem, $request->user()), 'Delivery confirmed — thanks!');
    }

    public function requestReturn(Request $request, OrderItem $orderItem, OrderActions $actions): JsonResponse
    {
        $this->own($request, $orderItem);
        $data = $request->validate(['reason' => 'required|string|max:120', 'detail' => 'nullable|string|max:2000']);

        return $this->run(function () use ($actions, $orderItem, $request, $data) {
            $rma = $actions->requestReturn($orderItem, $request->user(), $data['reason'], $data['detail'] ?? null);

            return "Return started — your RMA number is {$rma->rma_number}.";
        });
    }

    public function escalateReturn(Request $request, ReturnRequest $returnRequest, OrderActions $actions): JsonResponse
    {
        abort_unless($returnRequest->user_id === $request->user()->id, 403);
        $data = $request->validate(['note' => 'nullable|string|max:1000']);

        return $this->run(fn () => $actions->escalateReturn($returnRequest, $request->user(), $data['note'] ?? null),
            'Escalated — Panmotive support will review within 1 business day.');
    }

    public function claim(Request $request, OrderItem $orderItem, OrderActions $actions): JsonResponse
    {
        $this->own($request, $orderItem);
        $data = $request->validate([
            'reason' => 'required|in:'.implode(',', array_keys(BuyerClaim::REASONS)),
            'detail' => 'required|string|max:2000',
        ]);

        return $this->run(function () use ($actions, $orderItem, $request, $data) {
            $claim = $actions->fileClaim($orderItem, $request->user(), $data['reason'], $data['detail']);

            return "Claim {$claim->claim_number} filed. The seller has 72 hours to respond before Panmotive steps in.";
        });
    }

    /** Open (or reuse) a message thread with the seller of one line, tied to this order. */
    public function contactSeller(Request $request, OrderItem $orderItem, MessagingService $messaging): JsonResponse
    {
        $this->own($request, $orderItem);
        abort_unless($orderItem->seller, 404);
        $conversation = $messaging->threadFor($request->user(), $orderItem->seller, null, $orderItem->order);

        return response()->json(['conversation_id' => $conversation->id]);
    }

    /** Guest order lookup by order number + email, like the website's "Track an order". */
    public function track(Request $request): JsonResponse
    {
        $data = $request->validate(['number' => 'required|string|max:40', 'email' => 'required|email']);
        $order = Order::where('order_number', strtoupper(trim($data['number'])))->first();
        $email = strtolower(trim($data['email']));

        $matches = $order && (strtolower((string) $order->guest_email) === $email || strtolower((string) $order->buyer?->email) === $email);
        if (! $matches) {
            return response()->json(['message' => 'We couldn\'t find an order with that number and email.'], 404);
        }

        return response()->json(['number' => $order->order_number, 'access' => CartController::guestAccess($order)]);
    }

    /** The order for its buyer — or, for a guest, with the access key returned at checkout / by track. */
    private function orderFor(Request $request, string $number): Order
    {
        $order = Order::where('order_number', $number)->firstOrFail();
        $user = $request->user();
        $key = (string) $request->header('X-Order-Access', $request->query('access', ''));

        $allowed = ($user && $order->buyer_id === $user->id)
            || ($key !== '' && hash_equals(CartController::guestAccess($order), $key));
        abort_unless($allowed, 404);

        return $order;
    }

    private function own(Request $request, OrderItem $item): void
    {
        abort_unless($item->order && $item->order->buyer_id === $request->user()->id, 403);
    }

    private function run(callable $action, ?string $message = null): JsonResponse
    {
        try {
            $result = $action();
        } catch (OrderActionRefused $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => [$e->field => [$e->getMessage()]]], 422);
        }

        return response()->json(['message' => is_string($result) ? $result : $message]);
    }
}
