<?php

namespace App\Http\Controllers\Shop;

use App\Actions\Cart\LoadCart;
use App\Actions\Orders\BankTransferDetails;
use App\Actions\Orders\CalculateShippingFee;
use App\Actions\Orders\CalculateTaxes;
use App\Actions\Orders\PlaceCustomerOrder;
use App\Http\Controllers\Controller;
use App\Http\Requests\CheckoutRequest;
use App\Mail\OrderConfirmation;
use App\Models\Order;
use App\Models\OrderSetting;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

use function Illuminate\Support\defer;

class CheckoutController extends Controller
{
    public function create(Request $request, LoadCart $loadCart, CalculateTaxes $calculateTaxes, CalculateShippingFee $calculateShippingFee): Response|RedirectResponse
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
            'paymentMethods' => Order::PAYMENT_METHODS,
            'shippingFees' => $calculateShippingFee->forAllPrefectures($settings, $amounts['total']),
            'postalCodeShippingFees' => $calculateShippingFee->forAllGroupPostalCodes($amounts['total']),
            'paymentFees' => ['cash_on_delivery' => $settings?->cash_on_delivery_fee ?? '0.0000'],
            'customerName' => $request->user()->name,
        ]);
    }

    public function store(CheckoutRequest $request, PlaceCustomerOrder $placeCustomerOrder): RedirectResponse
    {
        $order = $placeCustomerOrder->handle($request->user(), $request->session()->get('cart', []), $request->validated('notes'), $request->shippingAddress(), $request->validated('payment_method'));
        $request->session()->forget('cart');
        $this->sendOrderConfirmation($request->user(), $order);

        return to_route('orders.show', $order)->with('status', 'ご注文を受け付けました。');
    }

    /**
     * 注文確認メールを完了画面を返した後に送る。送信がエラーになったときは config('mail.retry') の回数まで再送する。
     * 注文はすでに確定しているため、再送しても送れなかった場合はエラーを記録するだけにする。
     */
    private function sendOrderConfirmation(User $customer, Order $order): void
    {
        defer(function () use ($customer, $order): void {
            try {
                retry(
                    max(0, (int) config('mail.retry.times')) + 1,
                    function (int $attempt) use ($customer, $order): void {
                        try {
                            Mail::to($customer)->send(new OrderConfirmation($order));
                        } catch (Throwable $exception) {
                            Log::warning('注文確認メールの送信に失敗しました。', ['order_number' => $order->order_number, 'attempt' => $attempt, 'error' => $exception->getMessage()]);

                            throw $exception;
                        }
                    },
                    max(0, (int) config('mail.retry.sleep_milliseconds')),
                );
            } catch (Throwable $exception) {
                report($exception);
            }
        });
    }
}
