<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Shop\OrderDetail;
use Illuminate\Http\Request;

class TrackController extends Controller
{
    public function form()
    {
        return view('storefront.track.form');
    }

    public function lookup(Request $request)
    {
        $data = $request->validate([
            'order_number' => 'required|string|max:40',
            'email' => 'required|email|max:255',
        ]);

        $order = Order::where('order_number', strtoupper(trim($data['order_number'])))
            ->with('items')
            ->first();

        $email = strtolower(trim($data['email']));
        $ok = $order && strtolower((string) $order->contactEmail()) === $email;

        if (! $ok) {
            return back()->withErrors(['order_number' => 'We couldn\'t find an order matching that number and email.'])->withInput();
        }

        // The phone page shows the app's order screen. A guest looking it up gets it read-only:
        // returns, claims and messages need the signed-in buyer.
        $owner = auth()->check() && $order->buyer_id === auth()->id();
        $phone = OrderDetail::detail($order, $owner ? auth()->user() : null);
        if (! $owner) {
            $phone['pay_by'] = null;
            $phone['items'] = collect($phone['items'])->map(function (array $it) {
                $it['can'] = array_fill_keys(array_keys($it['can']), false);
                if ($it['return']) {
                    $it['return']['can_escalate'] = false;
                }

                return $it;
            })->all();
        }

        return view('storefront.track.show', compact('order', 'phone'));
    }
}
