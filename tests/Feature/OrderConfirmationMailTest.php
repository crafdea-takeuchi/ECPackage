<?php

namespace Tests\Feature;

use App\Mail\OrderConfirmation;
use App\Models\InventoryLot;
use App\Models\Order;
use App\Models\OrderSetting;
use App\Models\Product;
use App\Models\TaxRate;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Mockery;
use RuntimeException;
use Tests\Fixtures\BankTransfer;
use Tests\TestCase;

class OrderConfirmationMailTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @return array{customer: User, product: Product}
     */
    private function context(): array
    {
        $taxRate = TaxRate::factory()->create(['name' => '標準税率', 'rate' => '10.00']);
        $product = Product::factory()->create([
            'name' => '有機ジャガイモ', 'sku' => 'POTATO-1',
            'registration_status' => 'confirmed', 'publication_status' => 'public',
            'default_sale_price' => 1200, 'shortage_policy' => 'reject', 'tax_rate_id' => $taxRate->id,
        ]);
        InventoryLot::factory()->create(['product_id' => $product->id, 'current_quantity' => 10]);

        return ['customer' => User::factory()->create(['email' => 'buyer@example.test']), 'product' => $product];
    }

    /**
     * @return array<string, string|null>
     */
    private function checkoutInput(string $paymentMethod): array
    {
        return [
            'notes' => '午前中に届けてください', 'payment_method' => $paymentMethod, 'shipping_name' => '購入 太郎',
            'shipping_postal_code' => '100-0001', 'shipping_prefecture' => '東京都',
            'shipping_address_line1' => '千代田区1-1', 'shipping_address_line2' => 'テストビル3階',
        ];
    }

    private function checkout(User $customer, Product $product, string $paymentMethod): Order
    {
        $this->actingAs($customer)->withSession(['cart' => [$product->id => '2']])
            ->post('/checkout', $this->checkoutInput($paymentMethod))
            ->assertSessionHasNoErrors();

        return Order::sole();
    }

    public function test_confirmed_purchase_sends_order_details_to_customer_email(): void
    {
        Mail::fake();
        BankTransfer::configure();
        $context = $this->context();

        $order = $this->checkout($context['customer'], $context['product'], 'bank_transfer');

        Mail::assertSent(OrderConfirmation::class, 1);
        Mail::assertSent(OrderConfirmation::class, function (OrderConfirmation $mail) use ($order): bool {
            $mail->assertHasSubject('注文確認メール　注文番号：'.$order->order_number);

            return $mail->hasTo('buyer@example.test') && $mail->order->is($order);
        });

        $body = (new OrderConfirmation($order->fresh()))->body();
        $this->assertStringStartsWith("ご購入頂きありがとうございました。\n以下の内容でご注文を受け付けました。\n\n■ 注文の詳細\n", $body);
        foreach ([
            '注文番号：'.$order->order_number,
            '注文日：'.$order->ordered_on->format('Y-m-d'),
            '状態：受付済み',
            '備考：午前中に届けてください',
            '有機ジャガイモ',
            'POTATO-1',
            '標準税率（10%）',
            '単価：1,200',
            '数量：2 ',
            '金額：2,400',
            '小計（税抜）：2,400 円',
            '標準税率（10%）対象 2,400 円：消費税 240 円',
            '送料（税込）：',
            'ご注文合計（税込）：',
            '■ お振込先',
            'テスト銀行　テスト支店',
            '普通　001234567890',
            '口座名義：テスト株式会社',
            '口座名義カナ：テスト（カ',
            '注文番号を振込名義へ添えてください。',
            'お振込みの際は、振込依頼人名の後ろに注文番号を付けてお振込みください。',
            '■ お届け先',
            '購入 太郎 様',
            '〒100-0001',
            '東京都千代田区1-1',
            'テストビル3階',
        ] as $text) {
            $this->assertStringContainsString($text, $body);
        }
        $this->assertStringNotContainsString('代引き手数料', $body);

        (new OrderConfirmation($order->fresh()))->assertSeeInText('ご購入頂きありがとうございました。');
    }

    public function test_cash_on_delivery_mail_includes_fee_and_omits_bank_details(): void
    {
        Mail::fake();
        $settings = OrderSetting::current();
        $settings->cash_on_delivery_fee = 330;
        $settings->save();
        $context = $this->context();

        $order = $this->checkout($context['customer'], $context['product'], 'cash_on_delivery');

        $body = (new OrderConfirmation($order->fresh()))->body();
        $this->assertStringContainsString('代引き手数料（税込）：330 円', $body);
        $this->assertStringNotContainsString('お振込先', $body);
    }

    public function test_failed_purchase_does_not_send_mail(): void
    {
        Mail::fake();
        $context = $this->context();

        $this->actingAs($context['customer'])->withSession(['cart' => [$context['product']->id => '99']])
            ->post('/checkout', $this->checkoutInput('cash_on_delivery'))
            ->assertSessionHasErrors();

        $this->assertSame(0, Order::count());
        Mail::assertNothingSent();
    }

    /**
     * 指定回数だけ送信エラーにし、その後は送信できるメール送信の代わりを用意する。
     *
     * @return object{attempts: int}
     */
    private function failingMailer(int $failures): object
    {
        $state = (object) ['attempts' => 0];
        $pending = Mockery::mock();
        $pending->shouldReceive('send')->andReturnUsing(function () use ($state, $failures): null {
            $state->attempts++;
            if ($state->attempts <= $failures) {
                throw new RuntimeException('SMTP unavailable');
            }

            return null;
        });
        Mail::shouldReceive('to')->andReturn($pending);

        return $state;
    }

    private function checkoutOneItem(): void
    {
        $context = $this->context();
        $this->actingAs($context['customer'])->withSession(['cart' => [$context['product']->id => '1']])
            ->post('/checkout', $this->checkoutInput('cash_on_delivery'))
            ->assertRedirect()
            ->assertSessionHas('status', 'ご注文を受け付けました。');
    }

    public function test_retry_count_defaults_to_ten(): void
    {
        $this->assertSame(10, config('mail.retry.times'));
    }

    public function test_mail_is_resent_after_send_errors(): void
    {
        config(['mail.retry.times' => 3, 'mail.retry.sleep_milliseconds' => 0]);
        $state = $this->failingMailer(2);

        $this->checkoutOneItem();

        $this->assertSame(3, $state->attempts);
        $this->assertSame('confirmed', Order::sole()->status);
    }

    public function test_mail_failure_after_all_retries_does_not_undo_confirmed_order(): void
    {
        config(['mail.retry.times' => 3, 'mail.retry.sleep_milliseconds' => 0]);
        $state = $this->failingMailer(99);

        $this->checkoutOneItem();

        $this->assertSame(4, $state->attempts);
        $this->assertSame('confirmed', Order::sole()->status);
    }

    public function test_zero_retries_sends_only_once(): void
    {
        config(['mail.retry.times' => 0, 'mail.retry.sleep_milliseconds' => 0]);
        $state = $this->failingMailer(99);

        $this->checkoutOneItem();

        $this->assertSame(1, $state->attempts);
    }
}
