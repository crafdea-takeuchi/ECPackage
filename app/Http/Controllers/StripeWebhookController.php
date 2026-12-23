<?php

namespace App\Http\Controllers;

use App\Actions\Payments\ApplyCheckoutSession;
use App\Actions\Payments\StripeGateway;
use App\Models\Order;
use App\Models\StripeWebhookEvent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Stripe\Exception\SignatureVerificationException;
use UnexpectedValueException;

class StripeWebhookController extends Controller
{
    private const CHECKOUT_EVENTS = [
        'checkout.session.completed',
        'checkout.session.async_payment_succeeded',
        'checkout.session.async_payment_failed',
        'checkout.session.expired',
    ];

    /**
     * Stripeからの通知を受け取る。署名を確認し、イベントの中身ではなくStripeから取り直した Session で注文を更新する。
     * 注文がまだ見つからないなどで処理できないときはエラーを返し、Stripeに再送してもらう。
     */
    public function __invoke(Request $request, StripeGateway $gateway, ApplyCheckoutSession $applyCheckoutSession): Response
    {
        try {
            $event = $gateway->constructEvent($request->getContent(), (string) $request->header('Stripe-Signature'));
        } catch (SignatureVerificationException|UnexpectedValueException) {
            return response('Invalid signature', 400);
        }

        if (! in_array($event->type, self::CHECKOUT_EVENTS, true) || StripeWebhookEvent::where('event_id', $event->id)->exists()) {
            return response('OK');
        }

        $sessionId = $event->data->object->id;
        $orderId = $event->data->object->metadata['order_id'] ?? null;
        $order = $orderId === null ? null : Order::find($orderId);
        if ($order === null) {
            Log::warning('Stripe Webhookの注文が見つかりません。', ['event_id' => $event->id, 'session_id' => $sessionId]);

            return response('Order not found', 404);
        }

        try {
            DB::transaction(function () use ($event, $order, $sessionId, $gateway, $applyCheckoutSession): void {
                StripeWebhookEvent::create(['event_id' => $event->id, 'type' => $event->type, 'processed_at' => now()]);
                $applyCheckoutSession->handle($order, $gateway->retrieveCheckoutSession($sessionId));
            });
        } catch (UniqueConstraintViolationException) {
            return response('OK');
        } catch (ValidationException) {
            return response('Session does not match the order', 422);
        }

        return response('OK');
    }
}
