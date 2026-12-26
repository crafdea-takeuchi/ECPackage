<?php

namespace App\Http\Controllers\Shop;

use App\Actions\Cart\LoadCart;
use App\Actions\Orders\BankTransferDetails;
use App\Actions\Orders\CalculateTaxes;
use App\Actions\Orders\CheckoutQuote;
use App\Actions\Orders\PlaceCustomerOrder;
use App\Actions\Orders\SendOrderConfirmation;
use App\Actions\Payments\StartCardPayment;
use App\Actions\Payments\StripeGateway;
use App\Http\Controllers\Controller;
use App\Http\Requests\CheckoutRequest;
use App\Models\Order;
use App\Models\OrderSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Stripe\Exception\ApiErrorException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class CheckoutController extends Controller
{
    public function create(Request $request, LoadCart $loadCart, CalculateTaxes $calculateTaxes, CheckoutQuote $quote): Response|RedirectResponse
    {
        abort_if($request->user()->canAccessAdmin(), 403);
        $cart = $loadCart->handle($request->session()->get('cart', []));
        if ($cart['errors'] !== []) {
            return to_route('cart.index')->withErrors(['cart' => implode(' ', $cart['errors'])]);
        }
        if ($cart['items']->isEmpty()) {
            return to_route('cart.index')->with('status', 'カートに商品を追加してください。');
        }
        $amounts = $calculateTaxes->handle($cart['items']->map(fn (array $item): array => [
            'tax_rate_name' => $item['product']->taxRate?->name,
            'tax_rate' => $item['product']->taxRate?->rate ?? '0',
            'amount' => $item['amount'],
        ]));

        $settings = OrderSetting::find(1);
        $bank = $settings?->bank_transfer;
        $bankTransfer = BankTransferDetails::registered($bank)
            ? array_intersect_key($bank, array_flip(['bank_name', 'branch_name', 'account_type', 'account_number', 'account_holder_kana', 'instructions']))
            : null;

        return Inertia::render('Checkout/Create', [
            'bankTransfer' => $bankTransfer,
            'items' => $cart['items'],
            'subtotal' => $amounts['subtotal'],
            'taxes' => $amounts['taxes'],
            'taxAmount' => $amounts['tax_amount'],
            'total' => $amounts['total'],
            'prefectures' => Order::PREFECTURES,
            'paymentWindowMinutes' => StripeGateway::PAYMENT_WINDOW_MINUTES,
            'paymentMethods' => ($settings?->acceptsCardPayments() ?? false) ? Order::PAYMENT_METHODS : array_diff_key(Order::PAYMENT_METHODS, ['card' => true]),
            ...$quote->handle($request->user(), $cart['items'], $amounts, $settings),
            'customerName' => $request->user()->name,
        ]);
    }

    public function store(CheckoutRequest $request, PlaceCustomerOrder $placeCustomerOrder, SendOrderConfirmation $sendOrderConfirmation, StartCardPayment $startCardPayment): SymfonyResponse
    {
        $order = $placeCustomerOrder->handle($request->user(), $request->session()->get('cart', []), $request->validated('notes'), $request->shippingAddress(), $request->validated('payment_method'), $request->validated('quote'));
        $request->session()->forget('cart');
        if ($order->payment_method !== 'card') {
            $sendOrderConfirmation->handle($request->user(), $order);

            return to_route('orders.show', $order)->with('status', 'ご注文を受け付けました。');
        }

        // カード決済の注文確認メールは、Stripeで支払いが確認できてから送る。
        try {
            return Inertia::location($startCardPayment->handle($order));
        } catch (ApiErrorException $exception) {
            report($exception);

            return to_route('orders.show', $order)->withErrors(['payment' => '決済ページを開けませんでした。少し時間をおいて「お支払いへ進む」からお手続きください。']);
        }
    }
}
