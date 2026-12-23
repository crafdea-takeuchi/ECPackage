<?php

namespace App\Actions\Products;

use App\Models\SaleGroup;
use App\Models\SaleGroupItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class VariationAttributes
{
    public static function definitions(SaleGroup $group): array
    {
        $group->loadMissing('dimensions.options');

        return $group->dimensions->map(fn ($a) => ['id' => $a->id, 'name' => $a->name, 'options' => $a->options->pluck('label')->all()])->all();
    }

    public static function selections(SaleGroup $group, SaleGroupItem $item): array
    {
        $labels = $item->assignedOptions->pluck('label', 'sale_group_attribute_id');

        return $group->dimensions->map(fn ($a) => $labels->get($a->id))->all();
    }

    // Caller holds the group lock. Resolve labels strictly within each dimension.
    public static function sync(SaleGroup $group, array $definitions, array $byProduct): void
    {
        $group->loadMissing('dimensions.options');
        $choices = [];
        $keep = [];
        foreach ($definitions as $index => $definition) {
            $attribute = isset($definition['id']) ? $group->dimensions->find($definition['id']) : $group->dimensions->first(fn ($a) => $a->name === $definition['name']);
            if ((isset($definition['id']) && ! $attribute) || ($attribute && in_array($attribute->id, $keep, true))) {
                throw ValidationException::withMessages(['attributes' => '選択項目を確認してください。']);
            }
            $attribute ??= $group->dimensions()->make(['code' => $definition['code'] ?? (string) Str::ulid()]);
            $attribute->fill(['name' => $definition['name'], 'sort_order' => $index])->save();
            $keep[] = $attribute->id;
            $options = $attribute->options->keyBy('label');
            $ids = [];
            foreach ($definition['options'] as $order => $label) {
                $option = $options->get($label) ?? $attribute->options()->make(['label' => $label]);
                $option->sort_order = $order;
                $option->save();
                $ids[$label] = $option->id;
            }
            $attribute->options()->whereNotIn('id', array_values($ids))->delete();
            $choices[] = [$attribute->id, $ids];
        }
        $group->dimensions()->whereNotIn('id', $keep)->delete();
        $items = SaleGroupItem::where('sale_group_id', $group->id)->whereIn('product_id', array_keys($byProduct))->get();
        $pivot = 'sale_group_item_attribute_options';
        DB::table($pivot)->whereIn('sale_group_item_id', $items->modelKeys())->delete();
        $rows = [];
        foreach ($items as $item) {
            foreach ($choices as $j => [$attributeId, $ids]) {
                $label = $byProduct[$item->product_id][$j] ?? null;
                if ($label !== null && $label !== '') {
                    $rows[] = ['sale_group_item_id' => $item->id, 'sale_group_attribute_id' => $attributeId, 'sale_group_attribute_option_id' => $ids[$label]];
                }
            }
        }
        foreach (array_chunk($rows, 250) as $batch) {
            DB::table($pivot)->insert($batch);
        }
        $group->unsetRelation('dimensions')->unsetRelation('items');
    }

    public static function backfill(): void
    {
        SaleGroup::where('type', 'variation')->whereDoesntHave('dimensions')->with('legacyGroup.definitions')->chunkById(100, function ($groups) {
            foreach ($groups as $group) {
                $definitions = $group->attributes ?? [];
                if (! $definitions) {
                    continue;
                }
                $legacy = $group->legacyGroup?->definitions->where('status', 'active')->values();
                foreach ($definitions as $j => $definition) {
                    $source = $legacy?->get($j);
                    $definitions[$j]['code'] ??= $source?->name === $definition['name'] ? $source->code : $legacy?->firstWhere('name', $definition['name'])?->code;
                }
                $values = [];
                foreach (SaleGroupItem::where('sale_group_id', $group->id)->get() as $item) {
                    // Excluded items may reference options deleted after removal. Preserve
                    // their raw snapshots without restoring obsolete choices to the UI.
                    $values[$item->product_id] = [];
                    foreach ($item->selections ?? [] as $index => $label) {
                        if ($label === null || $label === '' || ! isset($definitions[$index])) {
                            continue;
                        }
                        if (! in_array($label, $definitions[$index]['options'], true)) {
                            if ($item->excluded) {
                                continue;
                            }
                            $definitions[$index]['options'][] = $label;
                        }
                        $values[$item->product_id][$index] = $label;
                    }
                }
                DB::transaction(fn () => self::sync($group, $definitions, $values));
            }
        });
    }

    public static function exportSnapshots(): void
    {
        SaleGroup::where('type', 'variation')->with('dimensions.options')->chunkById(100, function ($groups) {
            foreach ($groups as $group) {
                $group->attributes = $group->dimensions->map(fn ($a) => ['name' => $a->name, 'options' => $a->options->pluck('label')->all()])->all();
                $group->save();
                foreach (SaleGroupItem::where('sale_group_id', $group->id)->with('assignedOptions')->get() as $item) {
                    $item->selections = self::selections($group, $item);
                    $item->save();
                }
            }
        });
    }
}
