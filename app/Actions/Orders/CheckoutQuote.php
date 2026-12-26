<?php

namespace App\Actions\Orders;

use App\Models\OrderSetting;
use App\Models\User;
use Illuminate\Support\Collection;

class CheckoutQuote
{
    public function __construct(private CalculateShippingFee $shipping) {}

    /** Sign all delivery choices because the customer chooses the address on this page. */
    public function handle(User $customer, Collection $items, array $amounts, ?OrderSetting $settings): array
    {
        $lines = [];
        foreach ($items as $item) {
            $p = $item['product'];
            $components = $p->bundleComponents->map(fn ($c) => [$c->component_product_id, $c->quantity])->values()->all();
            $lines[(string) $p->id] = [(string) $item['quantity'], $p->default_sale_price, $p->taxRate?->rate, $components];
        }
        ksort($lines);
        $postal = $this->shipping->forAllGroupPostalCodes($amounts['total']);
        ksort($postal);
        $fees = ['shippingFees' => $this->shipping->forAllPrefectures($settings, $amounts['total']), 'postalCodeShippingFees' => $postal, 'paymentFees' => ['cash_on_delivery' => $settings?->cash_on_delivery_fee ?? '0.0000']];
        $payload = json_encode([$customer->id, $lines, $amounts['total'], $fees], JSON_THROW_ON_ERROR);

        return [...$fees, 'quote' => hash_hmac('sha256', $payload, config('app.key'))];
    }
}
