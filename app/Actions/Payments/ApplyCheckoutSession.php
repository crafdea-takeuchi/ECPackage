<?php

namespace App\Actions\Payments;

use App\Actions\Orders\CancelOrder;
use App\Actions\Orders\SendOrderConfirmation;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Stripe\Checkout\Session;

/**
 * Stripeから取り直した Checkout Session の状態を注文へ反映する。
 * Webhookと決済ページからの戻りのどちらから呼んでも、同じ結果になるようにする。
 */
class ApplyCheckoutSession
{
    public function __construct(private CancelOrder $cancelOrder, private SendOrderConfirmation $sendOrderConfirmation) {}

    /**
     * @throws ValidationException 注文と Checkout Session が一致しないとき
     */
    public function handle(Order $order, Session $session): Order
    {
        $paidNow = false;
        $order = DB::transaction(function () use ($order, $session, &$paidNow): Order {
            $current = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->ensureMatches($current, $session);
            if ($current->stripe_checkout_session_id === null) {
                $current->stripe_checkout_session_id = $session->id;
            }

            // 支払い済み・失敗・期限切れは最終状態。古い通知や重複した通知で上書きしない。
            if ($current->payment_status !== 'pending') {
                $current->save();

                return $current;
            }

            if ($session->payment_status === 'paid') {
                $current->payment_status = 'paid';
                $current->paid_at = now();
                $current->stripe_payment_intent_id = is_string($session->payment_intent) ? $session->payment_intent : $session->payment_intent?->id;
                $current->save();
                $paidNow = true;

                return $current;
            }

            $failed = $session->status === 'expired' ? 'expired' : ($session->status === 'complete' && $session->payment_status === 'unpaid' && $this->asyncPaymentFailed($session) ? 'failed' : null);
            if ($failed === null) {
                $current->save();

                return $current;
            }

            $current->payment_status = $failed;
            $current->save();
            $this->cancel($current, $failed);

            return $current->refresh();
        }, 3);

        if ($paidNow) {
            $this->sendOrderConfirmation->handle($order->customer, $order);
        }

        return $order;
    }

    /**
     * 別の注文の決済結果を取り込まないよう、注文番号・Session ID・金額・通貨を照合する。
     */
    private function ensureMatches(Order $order, Session $session): void
    {
        $matches = $order->payment_method === 'card'
            && ($session->metadata['order_id'] ?? null) === (string) $order->id
            && ($order->stripe_checkout_session_id === null || $order->stripe_checkout_session_id === $session->id)
            && $session->currency === 'jpy'
            && (int) $session->amount_total === StripeGateway::amountInYen($order);
        if (! $matches) {
            Log::warning('Stripe Checkout Session が注文と一致しません。', ['order_number' => $order->order_number, 'session_id' => $session->id]);

            throw ValidationException::withMessages(['payment' => '決済情報が注文と一致しません。']);
        }
    }

    /**
     * 完了した Session が未払いのままなのは、銀行振込などの後払い型の支払いが失敗したときだけ。
     */
    private function asyncPaymentFailed(Session $session): bool
    {
        $intent = $session->payment_intent;

        return is_object($intent) && in_array($intent->status ?? null, ['canceled', 'requires_payment_method'], true);
    }

    /**
     * 支払われなかった注文は取り消して在庫を戻す。注文の状態が進んでいて取り消せないときは記録だけ残す。
     */
    private function cancel(Order $order, string $reason): void
    {
        try {
            $this->cancelOrder->handle($order, $order->customer, $reason === 'expired' ? 'クレジットカードのお支払い期限切れ' : 'クレジットカードのお支払い失敗');
        } catch (ValidationException $exception) {
            Log::warning('支払われなかったカード注文を自動で取り消せませんでした。', ['order_number' => $order->order_number, 'errors' => $exception->errors()]);
        }
    }
}
