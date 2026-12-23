<?php

namespace App\Actions\Products;

use App\Models\Product;
use App\Models\SaleGroup;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeleteCatalogItem
{
    public function __construct(private StoreProductImageFile $imageFiles) {}

    public function handle(Product|SaleGroup $item, int $lockVersion): void
    {
        try {
            DB::transaction(function () use ($item, $lockVersion): void {
                $current = $item->newQuery()->lockForUpdate()->findOrFail($item->getKey());
                if ((int) $current->lock_version !== $lockVersion) {
                    $this->reject('登録内容が変更されています。画面を再読み込みして確認してください。');
                }

                $reasons = $this->blockedReasons($current);
                if ($reasons !== []) {
                    $this->reject('削除できません。'.implode('', $reasons).'販売停止をご利用ください。');
                }

                $id = $current->getKey();
                if ($current instanceof Product) {
                    $current->categories()->detach();
                    $current->catalogEntry()->delete();
                    $priceOwner = 'product_id';
                } else {
                    $current->entry()->delete();
                    DB::table('sale_group_items')->where('sale_group_id', $id)->delete();
                    $current->dimensions()->delete();
                    $priceOwner = 'sale_group_id';
                }

                DB::table('rank_prices')->where($priceOwner, $id)->delete();
                DB::table('sale_price_rules')->where($priceOwner, $id)->delete();
                $images = $current->images()->lockForUpdate()->get(['disk', 'path', 'thumbnail_path']);
                $current->images()->delete();
                $current->delete();

                DB::afterCommit(function () use ($images): void {
                    foreach ($images as $image) {
                        $this->imageFiles->delete($image->disk, $image->path, $image->thumbnail_path);
                    }
                });
            }, 3);
        } catch (QueryException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) === 1451) {
                $this->reject('関連データから参照されているため、削除できません。');
            }

            throw $exception;
        }
    }

    /** @return list<string> */
    public function blockedReasons(Product|SaleGroup $item): array
    {
        return $item instanceof Product
            ? $this->productBlockedReasons($item)
            : $this->saleGroupBlockedReasons($item);
    }

    /** @return list<string> */
    private function productBlockedReasons(Product $product): array
    {
        $reasons = [];
        if ($product->kind !== 'single') {
            $reasons[] = '旧セット商品です。';
        }

        $references = [
            ['order_lines', 'product_id', '注文履歴'],
            ['order_line_components', 'component_product_id', 'セットの注文履歴'],
            ['order_backorders', 'stock_product_id', '取り寄せ履歴'],
            ['purchase_receipt_lines', 'product_id', '入庫履歴'],
            ['inventory_lots', 'product_id', '在庫ロット'],
            ['stock_operation_lines', 'product_id', '出庫・在庫調整履歴'],
            ['sale_group_items', 'product_id', '販売形態の構成データ'],
            ['sale_groups', 'legacy_product_id', '移行後の販売形態'],
            ['product_bundle_components', 'component_product_id', '旧セットの構成データ'],
            ['product_suppliers', 'product_id', '仕入先設定'],
            ['products', 'merged_into_id', '統合元の商品'],
        ];

        foreach ($references as [$table, $column, $label]) {
            if (DB::table($table)->where($column, $product->getKey())->exists()) {
                $reasons[] = $label.'から参照されています。';
            }
        }

        return $reasons;
    }

    /** @return list<string> */
    private function saleGroupBlockedReasons(SaleGroup $group): array
    {
        $reasons = [];
        if (DB::table('order_lines')->where('sale_group_id', $group->getKey())->exists()) {
            $reasons[] = '注文履歴から参照されています。';
        }

        if ($group->legacy_product_id !== null || $group->legacy_group_id !== null) {
            $reasons[] = '旧商品や旧基本商品から移行された販売形態です。';
        }

        return $reasons;
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['delete' => $message]);
    }
}
