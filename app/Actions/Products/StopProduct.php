<?php

namespace App\Actions\Products;

use App\Models\Product;
use App\Models\SaleGroup;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StopProduct
{
    public function impact(Product $product, bool $lock = false): array
    {
        $groups = SaleGroup::whereHas('items', fn ($q) => $q->where('product_id', $product->id))->where('status', 'active')->where('legacy_live', false)
            ->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->with(['entry', 'items.product.catalogEntry'])->get();
        $changes = [];
        $versions = [$product->lock_version];
        foreach ($groups as $group) {
            $versions[] = [$group->lock_version, $group->entry->lock_version];
            $others = $group->items->where('product_id', '!=', $product->id);
            $transfer = $group->type === 'variation' && $others->count() === 1 && $group->entry->is_visible;
            if ($transfer) {
                $remaining = $others->first()->product;
                $versions[] = [$remaining->lock_version, $remaining->catalogEntry->lock_version];
            }
            $changes[] = $group->name.'：'.match (true) {
                $group->type === 'set' => 'セットを停止し、非公開にします。',
                $others->count() > 1 => 'この商品を選択肢から外します。',
                $transfer => '掲載を終了し、'.$remaining->name.'を単品掲載します。公開済みの単品設定は維持します。',
                default => '販売形態を停止します。'
            };
        }

        return ['groups' => $groups, 'changes' => $changes, 'version' => hash('sha256', json_encode([$changes, $versions]))];
    }

    public function handle(Product $product, string $version): void
    {
        DB::transaction(function () use ($product, $version) {
            $product = Product::where('kind', 'single')->lockForUpdate()->findOrFail($product->id);
            $impact = $this->impact($product, true);
            if ($product->sale_stopped || $version !== $impact['version']) {
                throw ValidationException::withMessages(['stop' => '商品または掲載状況が変わりました。再確認してください。']);
            }
            if (SaleGroup::where('legacy_live', true)->whereHas('items', fn ($q) => $q->where('product_id', $product->id))->exists()) {
                throw ValidationException::withMessages(['stop' => '旧掲載を使用中です。先に販売形態を確認し、掲載管理で切り替えてください。']);
            }
            foreach ($impact['groups'] as $group) {
                $entry = $group->entry;
                $others = $group->items->where('product_id', '!=', $product->id);
                if ($group->type === 'variation' && $others->count() > 1) {
                    $group->items()->where('product_id', $product->id)->update(['excluded' => true]);
                } else {
                    if ($group->type === 'variation' && $entry->is_visible && $others->count() === 1) {
                        $remaining = Product::lockForUpdate()->findOrFail($others->first()->product_id);
                        $single = $remaining->catalogEntry()->lockForUpdate()->firstOrFail();
                        if (! $single->is_visible) {
                            if ($remaining->sale_stopped || $remaining->registration_status !== 'confirmed' || ($remaining->product_group_id && ! SaleGroup::where('legacy_live', false)->where('legacy_group_id', $remaining->product_group_id)->exists())) {
                                throw ValidationException::withMessages(['stop' => '残る商品の掲載を確認してください。']);
                            }
                            $fields = $entry->only(['display_order', ...array_keys(ProductSchedule::FIELDS)]);
                            $single->update([...$fields, 'is_visible' => true, 'lock_version' => $single->lock_version + 1]);
                            $remaining->fill([...$fields, 'publication_status' => 'public']);
                            $remaining->lock_version++;
                            $remaining->saveQuietly();
                            $ids = $entry->categories()->pluck('categories.id');
                            $remaining->categories()->sync($ids);
                            $single->categories()->sync($ids);
                        }
                    }
                    $entry->update(['is_visible' => false, 'lock_version' => $entry->lock_version + 1]);
                    $group->status = 'inactive';
                }
                $group->lock_version++;
                $group->save();
            }
            $product->sale_stopped = true;
            $product->publication_status = 'private';
            $product->lock_version++;
            $product->save();
        }, 3);
    }
}
