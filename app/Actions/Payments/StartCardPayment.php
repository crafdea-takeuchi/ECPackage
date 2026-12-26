<?php

namespace App\Actions\Payments;

use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * カード注文の決済ページ（Stripe Checkout）のURLを返す。
 * 作成済みの Session がまだ使えるならそれを使い、なければ作って ID をすぐ保存する。
 */
class StartCardPayment
{
    public function __construct(private StripeGateway $gateway, private ApplyCheckoutSession $applyCheckoutSession) {}

    public function handle(Order $order): string
    {
        if ($order->payment_method !== 'card' || $order->payment_status !== 'pending' || $order->cancelled_at !== null) {
            throw ValidationException::withMessages(['payment' => 'この注文はお支払い手続きの対象ではありません。']);
        }

        if ($order->stripe_checkout_session_id !== null) {
            $session = $this->gateway->retrieveCheckoutSession($order->stripe_checkout_session_id);
            if ($session->status === 'open' && $session->url) {
                return $session->url;
            }
            $this->applyCheckoutSession->handle($order, $session);

            throw ValidationException::withMessages(['payment' => $session->status === 'expired'
                ? 'お支払いの期限が切れたため、ご注文を取り消しました。お手数ですが、もう一度ご注文ください。'
                : 'お支払い手続きは完了しています。お支払い状況が反映されるまでお待ちください。']);
        }

        $session = $this->gateway->createCheckoutSession($order);
        DB::transaction(function () use ($order, $session): void {
            $current = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($current->stripe_checkout_session_id === null) {
                $current->stripe_checkout_session_id = $session->id;
                $current->save();
            }
        });

        return $session->url;
    }
}
