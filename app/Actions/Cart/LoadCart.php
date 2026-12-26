<?php

namespace App\Actions\Cart;

use App\Actions\Products\CatalogOffers;
use App\Actions\Products\Prices;
use App\Actions\Products\ProductSchedule;
use App\Models\Product;
use Illuminate\Support\Collection;

class LoadCart
{
    /** @param array<int|string, string|int|float> $cart @return array{items: Collection<int, array{product: Product, quantity: string, amount: string}>, total: string} */
    public function handle(array $cart): array
    {
        $products = app(CatalogOffers::class)->products(array_keys($cart));
        Prices::apply($products, auth()->user());
        $errors = [];
        $total = '0';
        $items = collect($cart)->map(function ($quantity, $productId) use ($products, &$total, &$errors): ?array {
            $product = $products->get($productId);
            if (! $product) {
                $errors[] = '商品（ID: '.$productId.'）が見つかりません。カートを確認してください。';

                return null;
            }

            $reason = ProductSchedule::reason($product);
            if ($reason) {
                $errors[] = $product->name.'：'.$reason;
            }
            $amount = $product->default_sale_price === null ? '0.0000' : bcmul((string) $quantity, (string) $product->default_sale_price, 4);
            $total = bcadd($total, $amount, 4);

            return ['product' => $product, 'quantity' => (string) $quantity, 'amount' => $amount, 'purchase_error' => $reason];
        })->filter()->values();

        $missing = array_values(array_diff(array_keys($cart), $products->keys()->all()));

        return compact('items', 'total', 'errors', 'missing');
    }
}
