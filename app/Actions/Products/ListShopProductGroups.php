<?php

namespace App\Actions\Products;

use App\Actions\Orders\CalculateTaxes;
use App\Models\CatalogEntry;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ListShopProductGroups
{
    public function __construct(private CalculateTaxes $calculateTaxes) {}

    /** @param array{q?: ?string, category_id?: ?int, availability?: ?string, attribute?: ?string} $filters */
    public function handle(array $filters): LengthAwarePaginator
    {
        $matching = $this->query();
        $entries = CatalogEntry::visibleGroups()->join('sale_groups', 'sale_groups.id', '=', 'catalog_entries.sale_group_id');
        $term = trim((string) ($filters['q'] ?? ''));
        if ($term !== '') {
            $entries->where(fn ($q) => $q->where('display_name', 'like', "%$term%")->orWhere('sale_groups.name', 'like', "%$term%")->orWhere('sale_groups.code', 'like', "%$term%")->orWhereHas('saleGroup.items.product', fn ($p) => $p->where('name', 'like', "%$term%")->orWhere('sku', 'like', "%$term%")));
            $matching->where(fn (Builder $query) => $query->where('cards.display_name', 'like', "%$term%")->orWhere('products.name', 'like', '%'.$term.'%')
                ->orWhere('products.sku', 'like', '%'.$term.'%')
                ->orWhereHas('group', fn (Builder $group) => $group->where('name', 'like', '%'.$term.'%')));
        }
        if ($filters['category_id'] ?? null) {
            $nodes = Category::query()->get(['id', 'name', 'parent_id', 'sort_order', 'status']);
            $subtreeIds = Category::subtreeIds((int) $filters['category_id'], $nodes);
            $activeIds = collect(Category::treeOptions($nodes))
                ->where('effective_active', true)
                ->whereIn('id', $subtreeIds)
                ->pluck('id');
            $entries->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $activeIds));
            $matching->whereHas('categories', fn (Builder $category) => $category->whereIn('categories.id', $activeIds));
        }
        if ($attribute = trim((string) ($filters['attribute'] ?? ''))) {
            $entries->where('sale_groups.type', 'variation')->whereHas('saleGroup.items.assignedOptions', fn ($q) => $q->where('label', 'like', "%$attribute%"));
            $matching->whereHas('attributeValues', fn (Builder $value) => $value->where('value', 'like', '%'.$attribute.'%')
                ->whereHas('definition', fn (Builder $definition) => $definition->where('status', 'active')));
        }
        $stock = "CASE WHEN products.kind = 'bundle' THEN COALESCE(bundle_stock.quantity, 0) ELSE COALESCE(stock.quantity, 0) END";
        if (($filters['availability'] ?? null) === 'available') {
            $matching->whereRaw($stock.' > 0');
        } elseif (($filters['availability'] ?? null) === 'sold_out') {
            $matching->whereRaw($stock.' <= 0');
        } elseif (($filters['availability'] ?? null) === 'backorder') {
            $matching->whereRaw($stock.' <= 0')->where('products.shortage_policy', 'backorder');
        }

        if ($availability = $filters['availability'] ?? null) {
            $stockByGroup = DB::table('sale_group_items as i')->where('i.excluded', false)->leftJoinSub(DB::table('inventory_lots')->select('product_id')->selectRaw('SUM(current_quantity) AS qty')->where('current_quantity', '>', 0)->groupBy('product_id'), 'lots', 'lots.product_id', '=', 'i.product_id')
                ->select('i.sale_group_id as stock_group')->selectRaw('MIN(COALESCE(qty,0)/i.quantity) as sets_available, MAX(COALESCE(qty,0)) as units_available')->groupBy('i.sale_group_id');
            $entries->joinSub($stockByGroup, 'availability', 'stock_group', '=', 'catalog_entries.sale_group_id')
                ->whereRaw("(CASE WHEN sale_groups.type='set' THEN FLOOR(sets_available) ELSE units_available END) ".($availability === 'available' ? '> 0' : '<= 0'));
            if ($availability === 'backorder') {
                $entries->where(fn ($q) => $q->where('sale_groups.shortage_policy', 'backorder')->orWhere(fn ($v) => $v->where('sale_groups.type', 'variation')->whereHas('saleGroup.items.product', fn ($p) => $p->where('shortage_policy', 'backorder'))));
            }
        }
        $standalone = 'CASE WHEN product_groups.id IS NULL THEN products.id ELSE NULL END';
        $displayOrder = 'CASE WHEN product_groups.id IS NULL THEN products.display_order ELSE product_groups.display_order END';
        $page = (clone $matching)->select('product_groups.id as product_group_id')->selectRaw($standalone.' AS standalone_id')
            ->selectRaw('MIN('.$displayOrder.') AS effective_display_order')
            ->selectRaw('MIN(products.name) AS sort_name, MIN(products.id) AS sort_id')
            ->selectRaw('NULL AS sale_group_id')->groupBy('product_groups.id')->groupByRaw($standalone);
        $entries->selectRaw('NULL AS product_group_id,NULL AS standalone_id,catalog_entries.display_order AS effective_display_order,COALESCE(display_name,sale_groups.name) AS sort_name,catalog_entries.id AS sort_id,catalog_entries.sale_group_id');
        $page = DB::query()->fromSub($page->toBase()->unionAll($entries->toBase()), 'cards')
            ->orderByRaw('effective_display_order IS NULL')->orderByRaw('effective_display_order')
            ->orderBy('sort_name')->orderBy('sort_id')->paginate(12)->withQueryString();
        if ($page->isEmpty()) {
            return $page;
        }

        $groupIds = $page->getCollection()->pluck('product_group_id')->filter()->all();
        $singleIds = $page->getCollection()->pluck('standalone_id')->filter()->all();
        $members = (clone $matching)->where(fn (Builder $query) => $query->whereIn('product_groups.id', $groupIds)->orWhereIn('products.id', $singleIds))
            ->with(['group:id,name,display_order', 'group.images', 'images', 'taxRate:id,name,rate', 'unit:id,name,code,quantity_scale', 'categories:id,name',
                'attributeValues.definition:id,name,sort_order,status', 'bundleComponents.componentProduct.unit:id,name,quantity_scale'])
            ->orderBy('products.name')->orderBy('products.id')->get()->toBase();
        foreach ($members as $product) {
            if ($product->card_name) {
                $product->name = $product->card_name;
            }
        }
        $offers = app(CatalogOffers::class);
        $groups = $offers->entries($page->getCollection()->pluck('sale_group_id')->filter()->all())->map(fn ($e) => $offers->members($e));
        Prices::apply($members->concat($groups->flatten(1)), auth()->user());
        $members = $members->groupBy(fn (Product $p) => $this->key($p->product_group_id, $p->id));
        $page->setCollection($page->getCollection()->map(function ($row) use ($groups, $members) {
            if ($row->sale_group_id) {
                return [...$this->card($groups[$row->sale_group_id]), 'group_key' => 'sale:'.$row->sale_group_id];
            }

            return $this->card($members->get($this->key($row->product_group_id, $row->standalone_id)));
        }));

        return $page;
    }

    private function query(): Builder
    {
        $stock = DB::table('inventory_lots')->select('product_id')->selectRaw('SUM(current_quantity) AS quantity')->where('current_quantity', '>', 0)->groupBy('product_id');
        $bundles = DB::table('product_bundle_components as component')->leftJoinSub(clone $stock, 'component_stock', 'component_stock.product_id', '=', 'component.component_product_id')
            ->select('component.bundle_product_id')->selectRaw('MIN(FLOOR(COALESCE(component_stock.quantity, 0) / component.quantity)) AS quantity')->groupBy('component.bundle_product_id');

        return Product::query()->publiclyVisible()
            ->leftJoin('catalog_entries as cards', 'cards.product_id', '=', 'products.id')
            ->leftJoin('product_groups', fn ($join) => $join->on('product_groups.id', '=', 'products.product_group_id')->whereNotIn('product_groups.id', DB::table('sale_groups')->whereNotNull('legacy_group_id')->where('legacy_live', false)->select('legacy_group_id')))
            ->leftJoinSub($stock, 'stock', 'stock.product_id', '=', 'products.id')
            ->leftJoinSub($bundles, 'bundle_stock', 'bundle_stock.bundle_product_id', '=', 'products.id')
            ->select('products.*', 'product_groups.id as product_group_id', 'cards.display_name as card_name')->selectRaw("CASE WHEN products.kind = 'bundle' THEN COALESCE(bundle_stock.quantity, 0) ELSE COALESCE(stock.quantity, 0) END AS available_quantity");
    }

    private function key(?int $groupId, int|string|null $productId): string
    {
        return $groupId === null ? 'product:'.$productId : 'group:'.$groupId;
    }

    /** @param Collection<int, Product> $members */
    private function card(Collection $members): array
    {
        $first = $members->first();
        $variantPrices = $members->mapWithKeys(fn (Product $product): array => [$product->id => $this->calculateTaxes->handle([[
            'tax_rate_name' => $product->taxRate?->name,
            'tax_rate' => $product->taxRate?->rate ?? '0',
            'amount' => $product->default_sale_price,
        ]])['total']]);
        $prices = $variantPrices->values()->sort(fn (string $a, string $b): int => bccomp($a, $b, 4))->values();
        $hasStock = $members->contains(fn (Product $product): bool => bccomp((string) $product->available_quantity, '0', 4) === 1);
        $backorder = $members->contains(fn (Product $product): bool => $product->shortage_policy === 'backorder');
        $imageProduct = $members->first(fn (Product $product): bool => $product->images->isNotEmpty());
        $definitions = $members->flatMap->attributeValues->filter(fn ($value): bool => $value->definition?->status === 'active')
            ->sortBy(fn ($value): array => [$value->definition->sort_order, $value->definition->id])->groupBy('product_attribute_definition_id');
        $attributes = $definitions->take(2)->map(fn (Collection $values): array => [
            'name' => $values->first()->definition->name,
            'values' => $values->pluck('value')->unique()->take(4)->values()->all(),
            'has_more' => $values->pluck('value')->unique()->count() > 4,
        ])->values()->all();

        return array_merge($first->toArray(), [
            'group_key' => $first->sale_group_id ? 'sale:'.$first->sale_group_id : $this->key($first->product_group_id, $first->id),
            'name' => trim((string) $first->group?->name) !== '' ? $first->group->name : $first->name,
            'display_order' => $first->group?->display_order ?? $first->display_order,
            'variant_count' => $members->count(),
            'variants' => $members->map(fn (Product $product): array => [
                'id' => $product->id, 'selector_names' => $product->selector_names,
                'name' => $product->name,
                'sku' => $product->sku,
                'sale_status' => $product->sale_status,
                'purchase_unavailable_reason' => $product->purchase_unavailable_reason,
                'unit' => $product->unit->toArray(),
                'available_quantity' => $product->available_quantity + 0,
                'shortage_policy' => $product->shortage_policy,
                'price_including_tax' => $variantPrices->get($product->id),
                'images' => $product->images->take(1)->values()->toArray(),
                'attribute_values' => $product->attributeValues->filter(fn ($value): bool => $value->definition?->status === 'active')
                    ->sortBy(fn ($value): array => [$value->definition->sort_order, $value->definition->id])
                    ->map(fn ($value): array => ['value' => $value->value])->values()->all(),
            ])->values()->all(),
            'price_including_tax' => $prices->first(),
            'max_price_including_tax' => $prices->last(),
            'has_price_range' => bccomp($prices->first(), $prices->last(), 4) !== 0,
            'images' => $first->group?->images->isNotEmpty() ? $first->group->images->toArray() : ($imageProduct?->images->toArray() ?? []),
            'available_quantity' => $first->available_quantity + 0,
            'stock_status' => $hasStock ? 'available' : ($backorder ? 'backorder' : 'sold_out'),
            'can_backorder' => $backorder,
            'attribute_summary' => $attributes,
            'categories' => $members->flatMap->categories->unique('id')->values()->toArray(),
        ]);
    }
}
