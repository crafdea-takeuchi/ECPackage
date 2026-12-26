<?php

namespace Tests\Feature;

use App\Actions\Payments\StripeGateway;
use App\Models\Order;
use App\Models\OrderSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Tests\TestCase;

class StripeGatewayTest extends TestCase
{
    use LazilyRefreshDatabase;

    /** @var list<array{method: string, url: string, headers: array<int, string>, params: array<string, mixed>}> */
    private array $requests = [];

    protected function setUp(): void
    {
        parent::setUp();
        $test = $this;
        ApiRequestor::setHttpClient(new class($test) implements ClientInterface
        {
            public function __construct(private StripeGatewayTest $test) {}

            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
            {
                $this->test->record(['method' => $method, 'url' => $absUrl, 'headers' => $headers, 'params' => $params]);

                return [json_encode(['id' => 'cs_test_123', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_123', 'status' => 'open']), 200, []];
            }
        });
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
        parent::tearDown();
    }

    /**
     * @param  array{method: string, url: string, headers: array<int, string>, params: array<string, mixed>}  $request
     */
    public function record(array $request): void
    {
        $this->requests[] = $request;
    }

    public function test_checkout_session_uses_server_total_in_yen_with_order_idempotency_key(): void
    {
        $settings = OrderSetting::current();
        $settings->stripe_secret_key = 'sk_test_51AbcDEFghiJKLmnoPQRstu';
        $settings->save();
        $order = Order::factory()->for(User::factory()->create(['email' => 'buyer@example.com']), 'customer')->create(['payment_method' => 'card', 'total' => '1980.0000', 'order_number' => 'ORD-0001']);

        $this->freezeSecond();
        $session = app(StripeGateway::class)->createCheckoutSession($order);

        $this->assertSame('cs_test_123', $session->id);
        $this->assertCount(1, $this->requests);
        $request = $this->requests[0];
        $this->assertSame('post', $request['method']);
        $this->assertStringEndsWith('/v1/checkout/sessions', $request['url']);
        $this->assertContains('Idempotency-Key: order-'.$order->id.'-checkout-1-'.$request['params']['expires_at'], $request['headers']);
        $this->assertContains('Authorization: Bearer sk_test_51AbcDEFghiJKLmnoPQRstu', $request['headers']);
        $this->assertSame('payment', $request['params']['mode']);
        $this->assertSame(['quantity' => 1, 'price_data' => ['currency' => 'jpy', 'unit_amount' => 1980, 'product_data' => ['name' => 'ご注文 ORD-0001']]], $request['params']['line_items'][0]);
        $this->assertSame((string) $order->id, $request['params']['metadata']['order_id']);
        $this->assertSame('buyer@example.com', $request['params']['customer_email']);
        $this->assertSame(route('orders.show', ['order' => $order, 'checkout' => 'success']), $request['params']['success_url']);
        $this->assertSame((string) now()->addMinutes(31)->getTimestamp(), (string) $request['params']['expires_at'], '30 minutes plus a margin, because Stripe rejects shorter expiries');
    }
}
