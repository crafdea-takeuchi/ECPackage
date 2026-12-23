<?php

namespace App\Http\Controllers\Shop;

use App\Actions\Cart\LoadCart;
use App\Actions\Orders\CalculateTaxes;
use App\Actions\Products\ProductSchedule;
use App\Http\Controllers\Controller;
use App\Http\Requests\CartItemRequest;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CartController extends Controller
{
    public function index(LoadCart $loadCart, CalculateTaxes $calculateTaxes): Response
    {
        $cart = $loadCart->handle(session('cart', []));
        $amounts = $calculateTaxes->handle($cart['items']->map(fn (array $item): array => [
            'tax_rate_name' => $item['product']->taxRate?->name,
            'tax_rate' => $item['product']->taxRate?->rate ?? '0',
            'amount' => $item['amount'],
        ]));

        return Inertia::render('Cart/Index', [
            'items' => $cart['items'],
            'missing' => $cart['missing'],
            'cartErrors' => $cart['errors'],
            'subtotal' => $amounts['subtotal'],
            'taxes' => $amounts['taxes'],
            'taxAmount' => $amounts['tax_amount'],
            'total' => $amounts['total'],
        ]);
    }

    public function store(CartItemRequest $request): RedirectResponse
    {
        $product = $request->offer;
        $cart = session('cart', []);
        if (array_key_exists($product->id, $cart)) {
            return back()->with('status', 'この商品はすでにカートに入っています。数量はカート画面で変更してください。');
        }
        $quantity = bcadd((string) $request->validated('quantity'), '0', 4);
        $this->ensureAvailable($product, $quantity);
        $cart[$product->id] = $quantity;
        session(['cart' => $cart]);

        return back()->with('status', 'カートに追加しました。');
    }

    public function update(CartItemRequest $request, string $product): RedirectResponse
    {
        $product = $request->offer;
        $quantity = (string) $request->validated('quantity');
        $this->ensureAvailable($product, $quantity);
        $cart = session('cart', []);
        $cart[$product->id] = $quantity;
        session(['cart' => $cart]);

        return back()->with('status', 'カートの数量を変更しました。');
    }

    public function destroy(string $product): RedirectResponse
    {
        $cart = session('cart', []);
        unset($cart[$product]);
        session(['cart' => $cart]);

        return back()->with('status', 'カートから商品を削除しました。');
    }

    private function ensureAvailable(Product $product, string $quantity): void
    {
        ProductSchedule::ensurePurchasable($product, 'product_id');
        $available = $product->available_quantity;
        if ($product->shortage_policy !== 'backorder' && bccomp($quantity, $available, 4) === 1) {
            throw ValidationException::withMessages(['quantity' => "在庫数（{$available}）を超える数量はカートに入れられません。"]);
        }
    }
}
