<?php

namespace App\Actions\Payments;

use App\Models\Order;
use App\Models\OrderSetting;
use Illuminate\Validation\ValidationException;
use Stripe\Checkout\Session;
use Stripe\Event;
use Stripe\StripeClient;
use Stripe\Webhook;

/**
 * Stripe APIの呼び出しをまとめる。キーは管理画面で暗号化して保存したものを使い、ログや画面には出さない。
 */
class StripeGateway
{
    /**
     * お客様に案内する支払い期限（分）。この時間を過ぎるとStripeが決済ページを閉じ、Webhookで注文を取り消す。
     */
    public const PAYMENT_WINDOW_MINUTES = 30;

    /**
     * Stripeは作成から30分未満の期限を受け付けないため、通信の遅れや時計のずれに備えて少しだけ余裕を持たせる。
     */
    private const EXPIRY_MARGIN_SECONDS = 60;

    /**
     * 注文の合計金額で Checkout Session（Stripeの決済ページ）を作る。
     * 冪等キーには期限も含め、SDKの自動リトライは同じ内容で送り、後からの再作成は別のリクエストとして扱う。
     */
    public function createCheckoutSession(Order $order, int $attempt = 1): Session
    {
        $expiresAt = now()->addMinutes(self::PAYMENT_WINDOW_MINUTES)->addSeconds(self::EXPIRY_MARGIN_SECONDS)->getTimestamp();

        return $this->client()->checkout->sessions->create([
            'mode' => 'payment',
            'client_reference_id' => (string) $order->id,
            'metadata' => ['order_id' => (string) $order->id, 'order_number' => $order->order_number],
            'payment_intent_data' => ['metadata' => ['order_id' => (string) $order->id, 'order_number' => $order->order_number]],
            'customer_email' => $order->customer?->email,
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => 'jpy',
                    'unit_amount' => self::amountInYen($order),
                    'product_data' => ['name' => 'ご注文 '.$order->order_number],
                ],
            ]],
            'success_url' => route('orders.show', ['order' => $order, 'checkout' => 'success']),
            'cancel_url' => route('orders.show', ['order' => $order, 'checkout' => 'cancelled']),
            'expires_at' => $expiresAt,
        ], ['idempotency_key' => 'order-'.$order->id.'-checkout-'.$attempt.'-'.$expiresAt]);
    }

    public function retrieveCheckoutSession(string $sessionId): Session
    {
        return $this->client()->checkout->sessions->retrieve($sessionId, ['expand' => ['payment_intent']]);
    }

    /**
     * Webhookの署名を生のリクエスト本文で確認してからイベントを返す。
     */
    public function constructEvent(string $payload, string $signature): Event
    {
        $secret = OrderSetting::find(1)?->stripe_webhook_secret;
        if ($secret === null) {
            throw new \UnexpectedValueException('Webhook署名シークレットが登録されていません。');
        }

        return Webhook::constructEvent($payload, $signature, $secret);
    }

    /**
     * 円はStripeで小数のない通貨のため、1円未満の端数がある合計は決済に使えない。
     */
    public static function amountInYen(Order $order): int
    {
        $total = (string) $order->total;
        if (bccomp($total, bcadd($total, '0', 0), 4) !== 0 || bccomp($total, '50', 0) === -1) {
            throw ValidationException::withMessages(['payment_method' => 'この注文の合計金額ではクレジットカード決済を利用できません。']);
        }

        return (int) bcadd($total, '0', 0);
    }

    private function client(): StripeClient
    {
        $secret = OrderSetting::find(1)?->stripe_secret_key;
        if ($secret === null) {
            throw ValidationException::withMessages(['payment_method' => 'クレジットカード決済は現在ご利用いただけません。']);
        }

        return new StripeClient(['api_key' => $secret, 'max_network_retries' => 2]);
    }
}
