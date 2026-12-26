<?php

namespace Tests\Feature;

use App\Actions\Payments\StripeGateway;
use App\Mail\OrderConfirmation;
use App\Models\InventoryLot;
use App\Models\Order;
use App\Models\OrderSetting;
use App\Models\Product;
use App\Models\StripeWebhookEvent;
use App\Models\TaxRate;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use Mockery\MockInterface;
use Stripe\Checkout\Session;
use Stripe\Exception\ApiConnectionException;
use Tests\TestCase;

class CardPaymentTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const WEBHOOK_SECRET = 'whsec_TestWebhookSecret123456';

    private MockInterface $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gateway = Mockery::mock(StripeGateway::class)->makePartial();
        $this->app->instance(StripeGateway::class, $this->gateway);
    }

    /**
     * @return array{customer: User, product: Product, lot: InventoryLot}
     */
    private function context(bool $configured = true): array
    {
        if ($configured) {
            $settings = OrderSetting::current();
            $settings->stripe_secret_key = 'sk_test_51AbcDEFghiJKLmnoPQRstu';
            $settings->stripe_webhook_secret = self::WEBHOOK_SECRET;
            $settings->save();
        }
        $taxRate = TaxRate::factory()->create(['name' => '標準税率', 'rate' => '10.00']);
        $product = Product::factory()->create([
            'registration_status' => 'confirmed', 'publication_status' => 'public',
            'default_sale_price' => 100, 'shortage_policy' => 'reject', 'tax_rate_id' => $taxRate->id,
        ]);
        $lot = InventoryLot::factory()->create(['product_id' => $product->id, 'initial_quantity' => 10, 'current_quantity' => 10]);

        return ['customer' => User::factory()->create(), 'product' => $product, 'lot' => $lot];
    }

    /**
     * @return array<string, string|null>
     */
    private function checkoutInput(string $paymentMethod = 'card'): array
    {
        return [
            'notes' => null, 'payment_method' => $paymentMethod, 'shipping_name' => '購入者',
            'shipping_postal_code' => '100-0001', 'shipping_prefecture' => '東京都',
            'shipping_address_line1' => '千代田区1-1', 'shipping_address_line2' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function checkoutSession(Order $order, array $overrides = []): Session
    {
        return Session::constructFrom([
            'id' => 'cs_test_order'.$order->id, 'object' => 'checkout.session', 'status' => 'open', 'payment_status' => 'unpaid',
            'url' => 'https://checkout.stripe.com/c/pay/cs_test_order'.$order->id, 'currency' => 'jpy',
            'amount_total' => (int) $order->total, 'metadata' => ['order_id' => (string) $order->id], 'payment_intent' => null,
            ...$overrides,
        ]);
    }

    private function placeCardOrder(array $context): Order
    {
        $this->gateway->shouldReceive('createCheckoutSession')->once()->andReturnUsing(fn (Order $order): Session => $this->checkoutSession($order));
        $this->actingAs($context['customer'])->withSession(['cart' => [$context['product']->id => '2']])
            ->submitCheckout($this->checkoutInput())
            ->assertSessionHasNoErrors()
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_order'.Order::sole()->id);

        return Order::sole();
    }

    private function postWebhook(string $type, Order $order, string $eventId = 'evt_1', ?string $secret = null)
    {
        $payload = json_encode([
            'id' => $eventId, 'object' => 'event', 'type' => $type,
            'data' => ['object' => ['id' => 'cs_test_order'.$order->id, 'object' => 'checkout.session', 'metadata' => ['order_id' => (string) $order->id]]],
        ]);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, $secret ?? self::WEBHOOK_SECRET);

        return $this->call('POST', '/stripe/webhook', [], [], [], ['HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}", 'CONTENT_TYPE' => 'application/json'], $payload);
    }

    public function test_card_is_offered_only_when_secret_key_and_webhook_secret_are_registered(): void
    {
        $context = $this->context(false);
        $this->actingAs($context['customer'])->withSession(['cart' => [$context['product']->id => '1']]);

        $this->get('/checkout')->assertInertia(fn (Assert $page) => $page->missing('paymentMethods.card'));
        $this->post('/checkout', [...$this->checkoutInput(), 'quote' => $this->get('/checkout')->inertiaProps('quote')])
            ->assertSessionHasErrors('payment_method');
        $this->assertSame(0, Order::count());

        $settings = OrderSetting::current();
        $settings->stripe_secret_key = 'sk_test_51AbcDEFghiJKLmnoPQRstu';
        $settings->stripe_webhook_secret = self::WEBHOOK_SECRET;
        $settings->save();
        $this->get('/checkout')->assertInertia(fn (Assert $page) => $page->where('paymentMethods.card', 'クレジットカード')->where('paymentWindowMinutes', 30));
    }

    public function test_card_order_reserves_stock_and_redirects_to_stripe_checkout_without_sending_mail_yet(): void
    {
        Mail::fake();
        $context = $this->context();
        $this->gateway->shouldReceive('createCheckoutSession')->once()->withArgs(fn (Order $order, int $attempt = 1): bool => $order->payment_method === 'card' && StripeGateway::amountInYen($order) === 220)
            ->andReturnUsing(fn (Order $order): Session => $this->checkoutSession($order));

        $this->actingAs($context['customer'])->withSession(['cart' => [$context['product']->id => '2']])
            ->submitCheckout($this->checkoutInput())
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_order'.Order::sole()->id)
            ->assertSessionMissing('cart');

        $order = Order::sole();
        $this->assertSame('confirmed', $order->status);
        $this->assertSame('pending', $order->payment_status);
        $this->assertSame('cs_test_order'.$order->id, $order->stripe_checkout_session_id);
        $this->assertSame('8.0000', $context['lot']->fresh()->current_quantity);
        Mail::assertNothingSent();
    }

    public function test_order_history_receives_payment_status_so_unpaid_card_orders_show_awaiting_payment(): void
    {
        $order = $this->placeCardOrder($this->context());

        $this->get(route('orders.index'))->assertInertia(fn (Assert $page) => $page
            ->component('Orders/Index')
            ->where('orders.data.0.id', $order->id)
            ->where('orders.data.0.status', 'confirmed')
            ->where('orders.data.0.payment_status', 'pending'));
    }

    public function test_completed_webhook_marks_order_paid_once_and_sends_confirmation(): void
    {
        Mail::fake();
        $context = $this->context();
        $order = $this->placeCardOrder($context);
        $this->gateway->shouldReceive('retrieveCheckoutSession')->once()->with($order->stripe_checkout_session_id)
            ->andReturn($this->checkoutSession($order, ['status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => 'pi_test_1']));

        $this->postWebhook('checkout.session.completed', $order)->assertOk();
        $this->postWebhook('checkout.session.completed', $order)->assertOk();

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('pi_test_1', $order->stripe_payment_intent_id);
        $this->assertNotNull($order->paid_at);
        $this->assertSame(1, StripeWebhookEvent::count());
        Mail::assertSent(OrderConfirmation::class, 1);
    }

    public function test_webhook_with_invalid_signature_is_rejected(): void
    {
        $context = $this->context();
        $order = $this->placeCardOrder($context);
        $this->gateway->shouldNotReceive('retrieveCheckoutSession');

        $this->postWebhook('checkout.session.completed', $order, secret: 'whsec_WrongSecret12345678')->assertStatus(400);
        $this->assertSame('pending', $order->fresh()->payment_status);
    }

    public function test_expired_checkout_cancels_order_and_returns_stock_but_never_overrides_payment(): void
    {
        $context = $this->context();
        $order = $this->placeCardOrder($context);
        $this->gateway->shouldReceive('retrieveCheckoutSession')->once()->andReturn($this->checkoutSession($order, ['status' => 'expired']));

        $this->postWebhook('checkout.session.expired', $order)->assertOk();

        $order->refresh();
        $this->assertSame('expired', $order->payment_status);
        $this->assertSame('cancelled', $order->status);
        $this->assertSame('10.0000', $context['lot']->fresh()->current_quantity);
    }

    public function test_late_event_after_payment_does_not_cancel_the_order(): void
    {
        $context = $this->context();
        $order = $this->placeCardOrder($context);
        $this->gateway->shouldReceive('retrieveCheckoutSession')->twice()->andReturn(
            $this->checkoutSession($order, ['status' => 'complete', 'payment_status' => 'paid']),
            $this->checkoutSession($order, ['status' => 'expired']),
        );

        $this->postWebhook('checkout.session.completed', $order, 'evt_paid')->assertOk();
        $this->postWebhook('checkout.session.expired', $order, 'evt_old')->assertOk();

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('confirmed', $order->status);
    }

    public function test_session_with_a_different_amount_is_rejected(): void
    {
        $context = $this->context();
        $order = $this->placeCardOrder($context);
        $this->gateway->shouldReceive('retrieveCheckoutSession')->once()
            ->andReturn($this->checkoutSession($order, ['status' => 'complete', 'payment_status' => 'paid', 'amount_total' => 1]));

        $this->postWebhook('checkout.session.completed', $order)->assertStatus(422);

        $this->assertSame('pending', $order->fresh()->payment_status);
        $this->assertSame(0, StripeWebhookEvent::count(), 'rejected events can be retried by Stripe');
    }

    public function test_webhook_arriving_before_the_session_id_is_saved_attaches_it(): void
    {
        $context = $this->context();
        $order = $this->placeCardOrder($context);
        $order->forceFill(['stripe_checkout_session_id' => null])->save();
        $this->gateway->shouldReceive('retrieveCheckoutSession')->once()
            ->andReturn($this->checkoutSession($order, ['status' => 'complete', 'payment_status' => 'paid']));

        $this->postWebhook('checkout.session.completed', $order)->assertOk();

        $order->refresh();
        $this->assertSame('cs_test_order'.$order->id, $order->stripe_checkout_session_id);
        $this->assertSame('paid', $order->payment_status);
    }

    public function test_returning_from_checkout_refreshes_payment_status(): void
    {
        $context = $this->context();
        $order = $this->placeCardOrder($context);
        $this->gateway->shouldReceive('retrieveCheckoutSession')->once()
            ->andReturn($this->checkoutSession($order, ['status' => 'complete', 'payment_status' => 'paid']));

        $this->get('/orders/'.$order->id.'?checkout=success')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('order.payment_status', 'paid')
            ->where('paymentStatusLabel', 'お支払い済み')
            ->where('paymentUrl', null)
            ->missing('order.stripe_checkout_session_id'));
    }

    public function test_pending_order_can_resume_payment_with_the_same_open_session(): void
    {
        $context = $this->context();
        $order = $this->placeCardOrder($context);
        $this->gateway->shouldReceive('retrieveCheckoutSession')->once()->andReturn($this->checkoutSession($order));

        $this->get('/orders/'.$order->id.'?checkout=cancelled')->assertInertia(fn (Assert $page) => $page
            ->where('paymentStatusLabel', 'お支払い待ち')
            ->where('paymentUrl', '/orders/'.$order->id.'/payment'));
        $this->post('/orders/'.$order->id.'/payment')->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_order'.$order->id);

        $this->actingAs(User::factory()->create())->post('/orders/'.$order->id.'/payment')->assertNotFound();
    }

    public function test_stripe_outage_keeps_the_order_pending_and_lets_the_customer_retry(): void
    {
        $context = $this->context();
        $this->gateway->shouldReceive('createCheckoutSession')->twice()->andReturnUsing(
            fn () => throw new ApiConnectionException('timeout'),
            fn (Order $order): Session => $this->checkoutSession($order),
        );

        $this->actingAs($context['customer'])->withSession(['cart' => [$context['product']->id => '1']])
            ->submitCheckout($this->checkoutInput());
        $order = Order::sole();
        $this->assertSame('pending', $order->payment_status);
        $this->assertNull($order->stripe_checkout_session_id);

        $this->post('/orders/'.$order->id.'/payment')->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_order'.$order->id);
        $this->assertSame('cs_test_order'.$order->id, $order->fresh()->stripe_checkout_session_id);
    }

    public function test_card_order_total_with_fractional_yen_cannot_use_card(): void
    {
        $context = $this->context();
        $context['product']->update(['default_sale_price' => '100.5']);
        $this->gateway->shouldNotReceive('createCheckoutSession');

        $this->actingAs($context['customer'])->withSession(['cart' => [$context['product']->id => '1']])
            ->submitCheckout($this->checkoutInput())
            ->assertSessionHasErrors('payment_method');
        $this->assertSame(0, Order::count());
    }
}
