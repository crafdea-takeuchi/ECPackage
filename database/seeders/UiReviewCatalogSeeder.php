<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\CustomerRank;
use App\Models\InventoryLot;
use App\Models\OrderSetting;
use App\Models\Product;
use App\Models\ProductSupplier;
use App\Models\PurchaseReceipt;
use App\Models\PurchaseReceiptLine;
use App\Models\SaleGroup;
use App\Models\SaleGroupItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Repeatable, opt-in sample data for reviewing the new catalog screens. */
class UiReviewCatalogSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('画面確認用データは本番環境に登録できません。');
        }

        $admin = User::where('role', 'admin')->whereNotNull('email_verified_at')->first();
        $unit = Unit::where('code', 'piece')->first();
        if (! $admin || ! $unit) {
            throw new RuntimeException('DatabaseSeederを先に実行してください。');
        }

        DB::transaction(function () use ($admin, $unit): void {
            $root = Category::updateOrCreate(
                ['name' => '【画面確認】商品', 'parent_id' => null],
                ['status' => 'active', 'sort_order' => 800]
            );
            $supplier = Supplier::updateOrCreate(
                ['code' => 'UI-REVIEW-SUPPLIER'],
                ['name' => '【画面確認】仕入先', 'status' => 'active']
            );
            $receipt = PurchaseReceipt::firstOrCreate(
                ['receipt_number' => 'UI-REVIEW-RECEIPT'],
                ['supplier_id' => $supplier->id, 'received_on' => now()->toDateString(),
                    'status' => 'posted', 'created_by' => $admin->id,
                    'posted_by' => $admin->id, 'posted_at' => now()]
            );

            $families = [
                'GUMMY' => ['果汁グミ', 'お菓子', ['ぶどう', 'りんご', 'みかん', '桃'], ['小袋', '大袋'], ['味', 'サイズ'], 180, [224, 119, 139]],
                'TEA' => ['フレーバーティー', '飲み物', ['アールグレイ', 'アップル', 'ピーチ', 'ミント'], ['10包', '30包'], ['風味', '入数'], 480, [166, 130, 91]],
                'SOAP' => ['ハンドソープ', '日用品', ['無香料', 'シトラス', 'ラベンダー'], ['本体', '詰替'], ['香り', '形態'], 680, [92, 165, 184]],
                'MUG' => ['陶器マグカップ', 'キッチン', ['白', '青', '緑', '黒'], ['小', '大'], ['色', 'サイズ'], 1400, [94, 147, 139]],
            ];
            $products = [];
            $categories = [];
            foreach ($families as $code => [$title, $categoryName, $first, $second, $labels, $base, $color]) {
                $categories[$code] = Category::updateOrCreate(
                    ['name' => '【画面確認】'.$categoryName, 'parent_id' => $root->id],
                    ['status' => 'active', 'sort_order' => count($categories) * 10 + 10]
                );
                $products[$code] = [];
                foreach ($first as $a => $valueA) {
                    foreach ($second as $b => $valueB) {
                        $number = $a * count($second) + $b;
                        $product = $this->product(
                            $admin, $unit, $supplier, $receipt, $categories[$code],
                            sprintf('UI-REVIEW-%s-%02d', $code, $number + 1),
                            sprintf('【画面確認】%s %s・%s', $title, $valueA, $valueB),
                            $base + $a * 75 + $b * 240,
                            $number % 3 === 0,
                            $number % 6 === 0 ? 0 : ($number % 4 === 0 ? 2 : 20),
                            $number + 1
                        );
                        $products[$code][] = [$product, $valueA, $valueB];
                        if ($number % 3 === 0) {
                            $this->image($product->id, null, strtolower($code).'-'.$number, $color);
                        }
                    }
                }
                $group = $this->group(
                    'UI-REVIEW-VAR-'.$code,
                    '【画面確認】'.$title.'のバリエーション',
                    'variation', $products[$code], $labels, $categories[$code], null
                );
                $this->image(null, $group->id, 'variation-'.strtolower($code), $color);
            }

            $extras = ['片手鍋', 'フライパン', '保存容器', 'カトラリーセット',
                'ふきん', 'キッチンブラシ', '収納ボックス', 'タオル'];
            $products['EXTRA'] = [];
            foreach ($extras as $index => $name) {
                $product = $this->product(
                    $admin, $unit, $supplier, $receipt, $categories['MUG'],
                    sprintf('UI-REVIEW-EXTRA-%02d', $index + 1),
                    '【画面確認】'.$name, 350 + $index * 390,
                    $index % 2 === 0, $index % 3 === 0 ? 0 : 12, $index + 40
                );
                $products['EXTRA'][] = [$product];
                if ($index % 2 === 0) {
                    $this->image($product->id, null, 'extra-'.$index, [173, 154, 129]);
                }
            }

            $this->group(
                'UI-REVIEW-VAR-INCOMPLETE', '【画面確認】項目未割り当ての例',
                'variation', array_slice($products['GUMMY'], 0, 3),
                ['味', 'サイズ'], $categories['GUMMY'], null, true
            );
            $this->group(
                'UI-REVIEW-SET-SNACK', '【画面確認】おやつ詰め合わせ',
                'set', [$products['GUMMY'][1], $products['GUMMY'][3], $products['TEA'][1]],
                [], $categories['GUMMY'], 1280
            );
            $this->group(
                'UI-REVIEW-SET-KITCHEN', '【画面確認】キッチン入門セット',
                'set', [$products['EXTRA'][1], $products['EXTRA'][2], $products['EXTRA'][4]], [], $categories['MUG'], 3980
            );
            $this->group(
                'UI-REVIEW-SET-GIFT', '【画面確認】ギフトセット',
                'set', [$products['SOAP'][0], $products['MUG'][0]], [], $categories['SOAP'], 2480
            );

            $ranks = [];
            foreach (['ブロンズ', 'シルバー', 'ゴールド'] as $index => $name) {
                $ranks[] = CustomerRank::updateOrCreate(
                    ['code' => 'UI-REVIEW-RANK-'.($index + 1)],
                    ['name' => '【画面確認】'.$name, 'sort_order' => $index + 1, 'status' => 'active']
                );
            }
            $setting = OrderSetting::current();
            $setting->member_pricing_enabled = true;
            $setting->default_customer_rank_id = $ranks[0]->id;
            $setting->save();
            foreach (['GUMMY', 'TEA', 'SOAP', 'MUG'] as $code) {
                foreach (array_slice($products[$code], 0, 3) as [$product]) {
                    foreach ($ranks as $index => $rank) {
                        DB::table('rank_prices')->updateOrInsert(
                            ['product_id' => $product->id, 'customer_rank_id' => $rank->id],
                            ['sale_group_id' => null,
                                'price' => max(0, (int) $product->default_sale_price - ($index + 1) * 30),
                                'created_at' => now(), 'updated_at' => now()]
                        );
                    }
                }
            }
        }, 3);

        $this->command?->info('画面確認用: 単体商品38件、販売形態8件、会員ランク3件を登録しました。');
    }

    private function product(
        User $admin, Unit $unit, Supplier $supplier, PurchaseReceipt $receipt,
        Category $category, string $sku, string $name, int $price,
        bool $visible, int $quantity, int $sortOrder
    ): Product {
        $product = Product::firstOrNew(['sku' => $sku]);
        $product->forceFill([
            'name' => $name, 'description' => '画面確認のために登録した見本商品です。',
            'kind' => 'single', 'unit_id' => $unit->id, 'registration_status' => 'confirmed',
            'publication_status' => $visible ? 'public' : 'private',
            'default_sale_price' => $price, 'shortage_policy' => 'reject',
            'created_by' => $admin->id, 'confirmed_by' => $admin->id,
            'confirmed_at' => $product->confirmed_at ?? now(),
        ])->save();
        $product->categories()->syncWithoutDetaching([$category->id]);
        $entry = $product->catalogEntry()->firstOrCreate();
        $entry->forceFill(['is_visible' => $visible, 'display_order' => $sortOrder])->save();
        $entry->categories()->sync([$category->id]);

        $setting = ProductSupplier::updateOrCreate(
            ['supplier_id' => $supplier->id, 'product_id' => $product->id], ['status' => 'active']
        );
        $line = PurchaseReceiptLine::firstOrCreate(
            ['purchase_receipt_id' => $receipt->id, 'product_id' => $product->id],
            ['line_number' => (int) (PurchaseReceiptLine::where('purchase_receipt_id', $receipt->id)
                ->max('line_number') ?? 0) + 1,
                'product_supplier_id' => $setting->id, 'lot_number' => $sku,
                'quantity' => max(1, $quantity), 'unit_purchase_price' => 100,
                'purchase_amount' => max(1, $quantity) * 100]
        );
        $lot = InventoryLot::updateOrCreate(
            ['purchase_receipt_line_id' => $line->id],
            ['product_id' => $product->id, 'supplier_id' => $supplier->id,
                'lot_number' => $sku, 'received_on' => now()->toDateString(),
                'initial_quantity' => max(1, $quantity), 'current_quantity' => $quantity,
                'unit_purchase_price' => 100, 'status' => 'active']
        );
        StockMovement::firstOrCreate(
            ['source_type' => 'purchase_receipt_line', 'source_id' => $line->id],
            ['product_id' => $product->id, 'inventory_lot_id' => $lot->id,
                'movement_type' => 'inbound', 'occurred_on' => now()->toDateString(),
                'quantity_delta' => max(1, $quantity), 'unit_cost' => 100,
                'notes' => '画面確認用の入庫', 'created_by' => $admin->id]
        );
        if ($quantity === 0) {
            StockMovement::firstOrCreate(
                ['source_type' => 'ui_review_consumed', 'source_id' => $line->id],
                ['product_id' => $product->id, 'inventory_lot_id' => $lot->id,
                    'movement_type' => 'adjustment', 'occurred_on' => now()->toDateString(),
                    'quantity_delta' => -1, 'unit_cost' => 100,
                    'notes' => '画面確認用の在庫切れ', 'created_by' => $admin->id]
            );
        }

        return $product;
    }

    private function group(
        string $sku, string $name, string $type, array $members,
        array $labels, Category $category, ?int $price, bool $incomplete = false
    ): SaleGroup {
        $group = SaleGroup::updateOrCreate(
            ['code' => $sku],
            ['name' => $name, 'description' => '画面確認用の販売形態です。',
                'type' => $type, 'regular_price' => $price,
                'status' => 'active', 'shortage_policy' => 'reject', 'legacy_live' => false]
        );
        $group->items()->update(['excluded' => true]);
        $items = [];
        foreach ($members as $position => $member) {
            $item = SaleGroupItem::where('sale_group_id', $group->id)
                ->where('product_id', $member[0]->id)->first() ?? new SaleGroupItem;
            $item->forceFill([
                'sale_group_id' => $group->id, 'product_id' => $member[0]->id,
                'quantity' => $type === 'set' && $position === 0 ? 2 : 1,
                'sort_order' => $position, 'excluded' => false,
            ])->save();
            $items[] = $item;
        }
        foreach ($labels as $position => $label) {
            $attribute = $group->dimensions()->updateOrCreate(
                ['code' => 'option-'.($position + 1)],
                ['name' => $label, 'sort_order' => $position]
            );
            $choices = [];
            foreach ($members as $member) {
                $choices[$member[$position + 1]] = true;
            }
            $optionIds = [];
            $order = 0;
            foreach (array_keys($choices) as $choice) {
                $option = $attribute->options()->updateOrCreate(
                    ['label' => $choice], ['sort_order' => $order++]
                );
                $optionIds[$choice] = $option->id;
            }
            foreach ($members as $index => $member) {
                if ($incomplete && $index === count($members) - 1 && $position === count($labels) - 1) {
                    continue;
                }
                DB::table('sale_group_item_attribute_options')->updateOrInsert(
                    ['sale_group_item_id' => $items[$index]->id,
                        'sale_group_attribute_id' => $attribute->id],
                    ['sale_group_attribute_option_id' => $optionIds[$member[$position + 1]]]
                );
            }
        }
        $entry = $group->entry()->firstOrCreate();
        $entry->forceFill(['is_visible' => true, 'display_order' => $type === 'set' ? 15 : 5])->save();
        $entry->categories()->sync([$category->id]);

        return $group;
    }

    private function image(?int $productId, ?int $groupId, string $key, array $color): void
    {
        foreach ([['ui-review/'.$key.'.webp', 600], ['ui-review/'.$key.'-thumb.webp', 300]] as [$path, $size]) {
            if (! Storage::disk('public')->exists($path)) {
                $image = imagecreatetruecolor($size, $size);
                imagefilledrectangle($image, 0, 0, $size, $size,
                    imagecolorallocate($image, ...$color));
                imagefilledellipse($image, (int) ($size / 2), (int) ($size / 2),
                    (int) ($size * .66), (int) ($size * .66),
                    imagecolorallocate($image, 255, 255, 255));
                ob_start();
                imagewebp($image, null, 84);
                $bytes = ob_get_clean();
                imagedestroy($image);
                Storage::disk('public')->put($path, $bytes);
            }
        }
        $path = 'ui-review/'.$key.'.webp';
        DB::table('product_images')->updateOrInsert(
            ['product_id' => $productId, 'sale_group_id' => $groupId, 'sort_order' => 0],
            ['disk' => 'public', 'path' => $path,
                'thumbnail_path' => 'ui-review/'.$key.'-thumb.webp',
                'alt_text' => '画面確認用の仮画像', 'mime_type' => 'image/webp',
                'size_bytes' => Storage::disk('public')->size($path),
                'width' => 600, 'height' => 600,
                'created_at' => now(), 'updated_at' => now()]
        );
    }
}
