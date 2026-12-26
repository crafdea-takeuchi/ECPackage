<?php

namespace App\Actions\Products;

use App\Models\CatalogEntry;
use App\Models\Product;
use App\Models\ProductBundleComponent;
use App\Models\SaleGroup;
use App\Models\Unit;
use Illuminate\Support\Collection;

class CatalogOffers
{
    /** @return Collection<int,CatalogEntry> */
    public function entries(array $ids, bool $lock = false): Collection
    {
        if (! $ids) {
            return collect();
        }
        $entries = CatalogEntry::whereIn('sale_group_id', $ids)->when($lock, fn ($q) => $q->sharedLock())->get();
        $groups = SaleGroup::whereKey($ids)->when($lock, fn ($q) => $q->sharedLock())->get()->keyBy('id');
        $groups->load(['images', 'taxRate', 'legacyProduct.images', 'legacyGroup.images', 'items.assignedOptions', 'dimensions.options']);
        $products = Product::whereKey($groups->flatMap->items->pluck('product_id'))->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->withSum(['inventoryLots as available_quantity' => fn ($q) => $q->where('current_quantity', '>', 0)], 'current_quantity')->with(['images', 'unit', 'taxRate'])->get()->keyBy('id');
        $entries->load('categories:id,name');
        foreach ($entries as $entry) {
            $group = $groups[$entry->sale_group_id];
            foreach ($group->items as $item) {
                $item->setRelation('product', $products[$item->product_id]);
            }
            $entry->setRelation('saleGroup', $group);
        }

        return $entries->keyBy('sale_group_id');
    }

    /** Transient products keep checkout and card presentation compatible with legacy rows. */
    public function members(CatalogEntry $entry): Collection
    {
        $group = $entry->saleGroup;
        $set = $group->type === 'set';
        $items = $group->items;
        $attributes = VariationAttributes::definitions($group);
        $selections = $items->mapWithKeys(fn ($item) => [$item->id => VariationAttributes::selections($group, $item)]);
        $complete = $attributes && $items->every(fn ($item) => count(array_filter($selections[$item->id], fn ($v) => $v !== null && $v !== '')) === count($attributes));
        $enabled = $entry->is_visible && ! $group->legacy_live && $group->status === 'active' && $items->count() >= ($set ? 1 : 2) && $items->every(fn ($i) => ! $i->product->sale_stopped && $i->product->kind === 'single' && $i->product->registration_status === 'confirmed' && $i->product->default_sale_price !== null);
        $images = $group->images->isNotEmpty() ? $group->images : ($group->legacyProduct?->images ?? $group->legacyGroup?->images ?? collect());
        $name = $entry->display_name ?? $group->name;
        $result = collect();
        foreach ($items as $item) {
            if ($set) {
                $p = new Product(['name' => $name, 'sku' => $group->code, 'kind' => 'bundle', 'default_sale_price' => $group->regular_price, 'description' => $group->description, 'shortage_policy' => $group->shortage_policy, 'registration_status' => 'confirmed']);
                $p->setRelation('unit', new Unit(['name' => 'セット', 'quantity_scale' => 0]))->setRelation('taxRate', $group->taxRate);
                $components = $items->map(function ($row) {
                    $component = new ProductBundleComponent(['quantity' => $row->quantity, 'component_product_id' => $row->product_id]);
                    $component->id = $row->id;

                    return $component->setRelation('componentProduct', clone $row->product);
                });
                $p->setRelation('bundleComponents', $components);
                $p->setRelation('images', $images);
            } else {
                $p = clone $item->product;
                $p->setRelation('bundleComponents', collect());
                if ($p->images->isEmpty()) {
                    $p->setRelation('images', $images);
                }
            }
            $p->sale_group_id = $group->id;
            $p->source_product_id = $set ? null : $item->product_id;
            $p->setKeyType('string');
            $p->id = 'g'.$group->id.($set ? '' : '-'.$item->product_id);
            $p->publication_status = $enabled ? 'public' : 'private';
            $p->display_order = $entry->display_order;
            foreach (ProductSchedule::FIELDS as $field => $label) {
                $p->$field = $entry->$field;
            }
            $p->setRelation('categories', $entry->categories);
            $p->setRelation('group', $set ? null : (new SaleGroup(['name' => $name, 'description' => $group->description]))->setRelation('images', $images));
            $values = collect();
            if (! $set && $complete) {
                foreach ($attributes as $i => $attribute) {
                    $values->push((object) ['id' => $i, 'product_attribute_definition_id' => $i, 'definition' => (object) ['id' => $i, 'name' => $attribute['name'], 'status' => 'active', 'sort_order' => $i], 'value' => $selections[$item->id][$i]]);
                }
            }
            $p->setRelation('attributeValues', $values);
            $p->selector_names = ! $set && $complete ? array_column($attributes, 'name') : [];
            $p->available_quantity = $set ? $items->min(fn ($row) => (int) bcdiv((string) ($row->product->available_quantity ?? 0), (string) $row->quantity, 0)) : ($p->available_quantity ?? 0) + 0;
            $p->unsetRelation('inventoryLots');
            $result->push($p);
            if ($set) {
                break;
            }
        }

        return $result;
    }

    public function products(array $keys, bool $lock = false): Collection
    {
        $ids = [];
        $groups = [];
        foreach ($keys as $key) {
            if (ctype_digit((string) $key)) {
                $ids[] = $key;
            } elseif (preg_match('/^g([0-9]+)(?:-[0-9]+)?$/D', $key, $m)) {
                $groups[] = (int) $m[1];
            }
        }
        $products = Product::whereKey($ids)->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())
            ->withSum(['inventoryLots as available_quantity' => fn ($q) => $q->where('current_quantity', '>', 0)], 'current_quantity')
            ->with(['images', 'unit', 'taxRate', 'categories:id,name', 'bundleComponents.componentProduct.inventoryLots', 'catalogEntry'])->get()->toBase();
        $visible = Product::publiclyVisible()->whereKey($ids)->pluck('id')->all();
        foreach ($products as $product) {
            if (! in_array($product->id, $visible, true) && ProductSchedule::visible($product)) {
                $product->publication_status = 'private';
            }
            if ($product->catalogEntry?->display_name) {
                $product->name = $product->catalogEntry->display_name;
            }
            $product->unsetRelation('catalogEntry');
            $product->available_quantity = $product->kind === 'bundle' ? $product->availableQuantity() : ($product->available_quantity ?? 0) + 0;
        }

        return $products->concat($this->entries($groups, $lock)->flatMap(fn ($e) => $this->members($e)))->keyBy('id')->only($keys);
    }
}
