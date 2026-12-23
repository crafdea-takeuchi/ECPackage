<?php

namespace App\Http\Controllers\Shop;

use App\Actions\Payments\StartCardPayment;
use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Stripe\Exception\ApiErrorException;
use Symfony\Component\HttpFoundation\Response;

class CardPaymentController extends Controller
{
    /**
     * お支払い待ちのカード注文を、Stripeの決済ページへ案内する。
     */
    public function store(Request $request, Order $order, StartCardPayment $startCardPayment): Response
    {
        abort_if($request->user()->canAccessAdmin(), 403);
        abort_unless($order->customer_id === $request->user()->id, 404);

        try {
            return Inertia::location($startCardPayment->handle($order));
        } catch (ApiErrorException $exception) {
            report($exception);

            return to_route('orders.show', $order)->withErrors(['payment' => '決済ページを開けませんでした。少し時間をおいてもう一度お試しください。']);
        }
    }
}
