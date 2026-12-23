<?php

namespace App\Http\Controllers\Shop;

use App\Actions\Orders\CalculateTaxes;
use App\Actions\Payments\ApplyCheckoutSession;
use App\Actions\Payments\StripeGateway;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderLine;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Stripe\Exception\ApiErrorException;

class CustomerOrderController extends Controller
{
    public function index(Request $request): Response
    {
        abort_if($request->user()->canAccessAdmin(), 403);

        return Inertia::render('Orders/Index', [
            'orders' => Order::whereBelongsTo($request->user(), 'customer')->withCount('lines')->latest('ordered_on')->latest('id')->paginate(20),
        ]);
    }

    public function show(Request $request, Order $order, CalculateTaxes $calculateTaxes, StripeGateway $gateway, ApplyCheckoutSession $applyCheckoutSession): Response
    {
        abort_if($request->user()->canAccessAdmin(), 403);
        abort_unless($order->customer_id === $request->user()->id, 404);
        if ($request->query('checkout') === 'success' && $order->payment_status === 'pending' && $order->stripe_checkout_session_id !== null) {
            $order = $this->refreshCardPayment($order, $gateway, $applyCheckoutSession);
        }
        if ($order->payment_method === 'bank_transfer') {
            $order->makeVisible('bank_transfer_snapshot');
        }
        $order->load(['lines.components', 'lines.backorders', 'shipments' => fn ($query) => $query->where('status', 'shipped')->with('lines')]);
        $amounts = $calculateTaxes->handle($order->lines->map(fn (OrderLine $line): array => [
            'tax_rate_name' => $line->tax_rate_name,
            'tax_rate' => $line->tax_rate,
            'amount' => $line->line_amount,
        ]));

        return Inertia::render('Orders/Show', [
            'order' => $order,
            'taxes' => $amounts['taxes'],
            'paymentMethodLabel' => Order::PAYMENT_METHODS[$order->payment_method] ?? null,
            'paymentStatusLabel' => Order::PAYMENT_STATUSES[$order->payment_status] ?? null,
            'paymentUrl' => $order->payment_status === 'pending' && $order->cancelled_at === null ? route('orders.payment', $order, false) : null,
            'paymentWindowMinutes' => StripeGateway::PAYMENT_WINDOW_MINUTES,
            'returnedFromCheckout' => in_array($request->query('checkout'), ['success', 'cancelled'], true) ? $request->query('checkout') : null,
        ]);
    }

    /**
     * Stripeの決済ページから戻ったときは、Webhookを待たずに支払い状況をStripeから取り直して反映する。
     * 取得できなくてもWebhookで反映されるため、画面はそのまま表示する。
     */
    private function refreshCardPayment(Order $order, StripeGateway $gateway, ApplyCheckoutSession $applyCheckoutSession): Order
    {
        try {
            return $applyCheckoutSession->handle($order, $gateway->retrieveCheckoutSession($order->stripe_checkout_session_id));
        } catch (ApiErrorException|ValidationException $exception) {
            report($exception);

            return $order;
        }
    }
}
