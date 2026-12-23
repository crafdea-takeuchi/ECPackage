<?php

namespace App\Actions\Products;

use App\Models\CatalogEntry;
use App\Models\Product;
use App\Models\ProductGroup;
use App\Models\SaleGroup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ImportLegacyCatalog
{
    public function handle(): void
    {
        DB::transaction(function () {
            Product::with(['categories', 'bundleComponents'])->chunkById(200, function ($products) {
                foreach ($products as $product) {
                    if ($product->kind === 'single') {
                        $entry = CatalogEntry::firstOrCreate(['product_id' => $product->id], self::fields($product));
                    } else {
                        $group = SaleGroup::firstOrNew(['legacy_product_id' => $product->id]);
                        if ($group->exists) {
                            continue;
                        }
                        $group->forceFill(['legacy_product_id' => $product->id, 'legacy_live' => true, 'type' => 'set', 'code' => $product->sku, 'name' => $product->name, 'description' => $product->description, 'regular_price' => $product->default_sale_price, 'tax_rate_id' => $product->tax_rate_id, 'shortage_policy' => $product->shortage_policy])->save();
                        foreach ($product->bundleComponents as $part) {
                            $group->items()->create(['product_id' => $part->component_product_id, 'quantity' => $part->quantity, 'sort_order' => $part->sort_order]);
                        }
                        $entry = $group->entry()->create([...self::fields($product), 'is_visible' => false]);
                    }
                    if ($entry->wasRecentlyCreated) {
                        $entry->categories()->sync($product->categories->modelKeys());
                    }
                }
            });
            ProductGroup::with(['definitions', 'products.categories', 'products.attributeValues'])->chunkById(100, function ($groups) {
                foreach ($groups as $old) {
                    if (SaleGroup::where('legacy_group_id', $old->id)->exists()) {
                        continue;
                    }
                    $products = $old->products->where('kind', 'single');
                    $defs = $old->definitions->where('status', 'active')->values();
                    $attributes = $defs->map(function ($def) use ($products) {
                        $values = $products->flatMap->attributeValues->where('product_attribute_definition_id', $def->id)->pluck('value');

                        return ['code' => $def->code, 'name' => $def->name, 'options' => collect($def->options ?? [])->merge($values)->uniqueStrict()->values()->all()];
                    });
                    $group = new SaleGroup(['type' => 'variation', 'name' => $old->name, 'description' => $old->description, 'status' => $old->status]);
                    // The original catalog migration runs before the normalized tables exist.
                    $normalized = Schema::hasTable('sale_group_attributes');
                    if (! $normalized) {
                        $group->attributes = $attributes->all();
                    }
                    $assignments = [];
                    $group->legacy_group_id = $old->id;
                    $group->legacy_live = true;
                    $group->save();
                    $seen = [];
                    foreach ($products->values() as $i => $p) {
                        $values = $defs->map(fn ($d) => $p->attributeValues->firstWhere('product_attribute_definition_id', $d->id)?->value)->all();
                        $key = json_encode($values);
                        $assignments[$p->id] = isset($seen[$key]) && ! in_array(null, $values, true) ? array_fill(0, count($values), null) : $values;
                        $item = $group->items()->make(['product_id' => $p->id, 'quantity' => 1, 'sort_order' => $i]);
                        if (! $normalized) {
                            $item->selections = $assignments[$p->id];
                        }
                        $item->save();
                        $seen[$key] = true;
                    }
                    if ($normalized) {
                        VariationAttributes::sync($group, $attributes->all(), $assignments);
                    }
                    $entry = $group->entry()->create(['is_visible' => false, 'display_order' => $old->display_order]);
                    $entry->categories()->sync($products->flatMap->categories->pluck('id')->unique()->all());
                }
            });
        });
    }

    public static function fields(Product $product): array
    {
        return ['is_visible' => $product->publication_status === 'public' && ! $product->product_group_id, 'display_order' => $product->display_order, ...$product->only(array_keys(ProductSchedule::FIELDS))];
    }
}
