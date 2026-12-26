<?php

namespace App\Http\Controllers\Shop;

use App\Actions\Orders\CalculateTaxes;
use App\Actions\Products\CatalogOffers;
use App\Actions\Products\ListShopCategories;
use App\Actions\Products\ListShopProductGroups;
use App\Actions\Products\Prices;
use App\Actions\Products\ProductSchedule;
use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ShopController extends Controller
{
    public function index(Request $request, ListShopProductGroups $listProducts, ListShopCategories $listCategories): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')],
            'availability' => ['nullable', Rule::in(['available', 'sold_out', 'backorder'])],
            'attribute' => ['nullable', 'string', 'max:150'],
        ]);

        $categoryTree = $listCategories->handle();

        return Inertia::render('Shop/Index', [
            'products' => $listProducts->handle($filters),
            'filters' => $filters,
            'categories' => $listCategories->options($categoryTree),
            'categoryTree' => $categoryTree,
        ]);
    }

    public function show(string $product, CalculateTaxes $calculateTaxes, CatalogOffers $offers): Response
    {
        if (preg_match('/^g(\d+)(?:-\d+)?$/D', $product, $matches)) {
            $entry = $offers->entries([(int) $matches[1]])->first();
            abort_unless($entry, 404);
            $variants = $offers->members($entry);
            $selected = $variants->firstWhere('id', $product);
            abort_unless($selected && ProductSchedule::visible($selected), 404);
            Prices::apply($variants, auth()->user());
            foreach ($variants as $variant) {
                $variant->price_including_tax = $calculateTaxes->handle([['tax_rate_name' => $variant->taxRate?->name, 'tax_rate' => $variant->taxRate?->rate ?? '0', 'amount' => $variant->default_sale_price]])['total'];
            }

            return Inertia::render('Shop/Show', ['product' => $selected, 'variants' => $variants]);
        }
        abort_unless(ctype_digit($product), 404);
        $product = Product::publiclyVisible()->findOrFail($product);
        if ($product->catalogEntry?->display_name) {
            $product->name = $product->catalogEntry->display_name;
        }
        if ($product->product_group_id && $product->catalogEntry?->is_visible) {
            $product->product_group_id = null;
        }
        $product->unsetRelation('catalogEntry');

        $product->load($this->detailRelations());

        $this->sortAttributeValues($product);

        $variants = collect();
        if ($product->product_group_id !== null) {
            $variants = Product::query()
                ->where('product_group_id', $product->product_group_id)
                ->publiclyVisible()
                ->with($this->detailRelations())
                ->orderBy('name')->orderBy('id')
                ->get()
                ->sortByDesc(fn (Product $variant): bool => $variant->is($product))
                ->values()
                ->each(function (Product $variant): void {
                    $this->sortAttributeValues($variant);
                });
        }

        Prices::apply(collect([$product])->concat($variants), auth()->user());
        foreach (collect([$product])->concat($variants) as $member) {
            $this->addShopAttributes($member, $calculateTaxes);
        }

        return Inertia::render('Shop/Show', [
            'product' => $product,
            'variants' => $variants,
        ]);
    }

    /** @return array<int, string> */
    private function detailRelations(): array
    {
        return [
            'images',
            'inventoryLots',
            'unit:id,name,code,quantity_scale',
            'taxRate:id,name,rate',
            'categories:id,name',
            'group:id,name,description',
            'group.images',
            'attributeValues.definition:id,name,sort_order,status',
            'bundleComponents.componentProduct.images',
            'bundleComponents.componentProduct.inventoryLots',
            'bundleComponents.componentProduct.unit:id,name,quantity_scale',
        ];
    }

    private function addShopAttributes(Product $product, CalculateTaxes $calculateTaxes): Product
    {
        $quantity = $product->kind !== 'bundle' && $product->relationLoaded('inventoryLots')
            ? $product->inventoryLots->where('current_quantity', '>', 0)->sum('current_quantity')
            : $product->availableQuantity();
        $product->unsetRelation('inventoryLots');
        if ($product->images->isEmpty() && $product->group?->images->isNotEmpty()) {
            $product->setRelation('images', $product->group->images);
        }

        return $product
            ->setAttribute('available_quantity', $quantity)
            ->setAttribute('price_including_tax', $calculateTaxes->handle([[
                'tax_rate_name' => $product->taxRate?->name,
                'tax_rate' => $product->taxRate?->rate ?? '0',
                'amount' => $product->default_sale_price,
            ]])['total']);
    }

    private function sortAttributeValues(Product $product): void
    {
        $product->setRelation(
            'attributeValues',
            $product->attributeValues
                ->sortBy(fn ($value) => [$value->definition?->sort_order ?? PHP_INT_MAX, $value->id])
                ->values(),
        );
    }
}
