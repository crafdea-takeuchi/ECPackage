<?php

namespace App\Actions\Orders;

use App\Mail\OrderConfirmation;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

use function Illuminate\Support\defer;

class SendOrderConfirmation
{
    /**
     * 注文確認メールを応答を返した後に送る。送信がエラーになったときは config('mail.retry') の回数まで再送する。
     * 注文はすでに確定しているため、再送しても送れなかった場合はエラーを記録するだけにする。
     */
    public function handle(User $customer, Order $order): void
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
