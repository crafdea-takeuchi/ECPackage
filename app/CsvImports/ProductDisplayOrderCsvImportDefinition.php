<?php

namespace App\CsvImports;

use App\Contracts\CsvImportDefinition;
use App\Exceptions\CsvImportFormatException;
use App\Models\CsvImport;
use App\Models\Product;
use App\Models\ProductGroup;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ProductDisplayOrderCsvImportDefinition implements CsvImportDefinition
{
    private const TARGET_TYPE = '対象種別';

    private const TARGET_ID = '対象ID';

    private const SKU = '商品コード';

    private const NAME = '商品名';

    private const DISPLAY_ORDER = '表示順';

    private const LOCK_VERSION = '更新番号';

    private const GROUP = '基本商品';

    private const PRODUCT = '販売商品';

    /** @var array<string, true> */
    private array $seenTargets = [];

    public function type(): string
    {
        return 'product_display_orders';
    }

    public function requiredHeaders(): array
    {
        return [self::TARGET_TYPE, self::TARGET_ID, self::SKU, self::NAME, self::DISPLAY_ORDER, self::LOCK_VERSION];
    }

    public function validateRow(array $row, int $rowNumber): array
    {
        $errors = [];
        $type = $this->value($row, self::TARGET_TYPE);
        $id = $this->positiveInteger($this->value($row, self::TARGET_ID));
        $displayOrder = $this->value($row, self::DISPLAY_ORDER);
        $lockVersion = $this->nonNegativeInteger($this->value($row, self::LOCK_VERSION));

        if (! in_array($type, [self::GROUP, self::PRODUCT], true)) {
            $this->error($errors, self::TARGET_TYPE, '対象種別は「基本商品」または「販売商品」を入力してください。');
        }
        if ($id === null) {
            $this->error($errors, self::TARGET_ID, '対象IDは1以上の整数で入力してください。');
        }
        if ($displayOrder !== '' && $this->positiveInteger($displayOrder, 999999) === null) {
            $this->error($errors, self::DISPLAY_ORDER, '表示順は空欄、または1〜999999の整数で入力してください。');
        }
        if ($lockVersion === null) {
            $this->error($errors, self::LOCK_VERSION, '更新番号は0以上の整数で入力してください。');
        }

        if (in_array($type, [self::GROUP, self::PRODUCT], true) && $id !== null) {
            $key = $type.':'.$id;
            if (isset($this->seenTargets[$key])) {
                $this->error($errors, self::TARGET_ID, 'CSV内で同じ対象が重複しています。');
            }
            $this->seenTargets[$key] = true;
            $target = $this->findTarget($type, $id);
            if ($target === null) {
                $message = $type === self::GROUP ? '基本商品が見つかりません。' : '基本商品に属していない販売商品が見つかりません。';
                $this->error($errors, self::TARGET_ID, $message);
            } else {
                $this->validateConfirmationFields($row, $type, $target, $lockVersion, $errors);
            }
        }

        return $errors;
    }

    public function importRows(array $rows, User $user, CsvImport $import): int
    {
        $groupIds = [];
        $productIds = [];
        foreach ($rows as $row) {
            $id = (int) $this->value($row, self::TARGET_ID);
            if ($this->value($row, self::TARGET_TYPE) === self::GROUP) {
                $groupIds[] = $id;
            } else {
                $productIds[] = $id;
            }
        }

        $groups = ProductGroup::query()->whereKey($groupIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $products = Product::query()->whereKey($productIds)->whereNull('product_group_id')->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        foreach ($rows as $row) {
            $type = $this->value($row, self::TARGET_TYPE);
            $id = (int) $this->value($row, self::TARGET_ID);
            $target = $type === self::GROUP ? $groups->get($id) : $products->get($id);
            $errors = [];
            if (! $target instanceof Model) {
                throw new CsvImportFormatException("対象が見つからないか、基本商品との所属が変更されています（対象種別: {$type}、対象ID: {$id}）。");
            }
            $this->validateConfirmationFields($row, $type, $target, $this->nonNegativeInteger($this->value($row, self::LOCK_VERSION)), $errors);
            if ($errors !== []) {
                throw new CsvImportFormatException("表示順の再検証に失敗しました（対象種別: {$type}、対象ID: {$id}）: ".implode(' ', array_column($errors, 'message')));
            }
            $value = $this->value($row, self::DISPLAY_ORDER);
            if ($value !== '' && $this->positiveInteger($value, 999999) === null) {
                throw new CsvImportFormatException('表示順は空欄、または1〜999999の整数で入力してください。');
            }
            $target->display_order = $value === '' ? null : (int) $value;
            $target->lock_version++;
            $target->save();
        }

        return count($rows);
    }

    public function templateRows(): array
    {
        $groups = ProductGroup::query()
            ->orderByRaw('display_order IS NULL')->orderBy('display_order')->orderBy('name')->orderBy('id')
            ->get(['id', 'name', 'display_order', 'lock_version'])
            ->map(fn (ProductGroup $group): array => $this->templateRow(self::GROUP, $group, ''));

        $products = Product::query()
            ->whereNull('product_group_id')
            ->orderByRaw('display_order IS NULL')->orderBy('display_order')->orderBy('name')->orderBy('id')
            ->get(['id', 'sku', 'name', 'display_order', 'lock_version'])
            ->map(fn (Product $product): array => $this->templateRow(self::PRODUCT, $product, $product->sku));

        return $groups->concat($products)->sort(function (array $left, array $right): int {
            return [
                $left[self::DISPLAY_ORDER] === '' ? 1 : 0,
                (int) $left[self::DISPLAY_ORDER],
                $left[self::NAME],
                (int) $left[self::TARGET_ID],
            ] <=> [
                $right[self::DISPLAY_ORDER] === '' ? 1 : 0,
                (int) $right[self::DISPLAY_ORDER],
                $right[self::NAME],
                (int) $right[self::TARGET_ID],
            ];
        })->values()->all();
    }

    private function validateConfirmationFields(array $row, string $type, Model $target, ?int $lockVersion, array &$errors): void
    {
        if ($this->value($row, self::NAME) !== (string) $target->name) {
            $this->error($errors, self::NAME, '現在の商品名と一致しません。最新のCSVをダウンロードしてください。');
        }
        $sku = $this->value($row, self::SKU);
        if ($type === self::GROUP && $sku !== '') {
            $this->error($errors, self::SKU, '基本商品の商品コードは空欄にしてください。');
        } elseif ($type === self::PRODUCT && $sku !== (string) $target->sku) {
            $this->error($errors, self::SKU, '現在の商品コードと一致しません。最新のCSVをダウンロードしてください。');
        }
        if ($lockVersion !== null && $lockVersion !== (int) $target->lock_version) {
            $this->error($errors, self::LOCK_VERSION, '別の画面で更新されています。最新のCSVをダウンロードしてください。');
        }
    }

    private function findTarget(string $type, int $id): ?Model
    {
        return $type === self::GROUP
            ? ProductGroup::find($id)
            : Product::query()->whereKey($id)->whereNull('product_group_id')->first();
    }

    private function templateRow(string $type, Model $target, string $sku): array
    {
        return [
            self::TARGET_TYPE => $type,
            self::TARGET_ID => (string) $target->id,
            self::SKU => $sku,
            self::NAME => (string) $target->name,
            self::DISPLAY_ORDER => $target->display_order === null ? '' : (string) $target->display_order,
            self::LOCK_VERSION => (string) $target->lock_version,
        ];
    }

    private function value(array $row, string $key): string
    {
        return trim((string) ($row[$key] ?? ''));
    }

    private function positiveInteger(string $value, int $max = PHP_INT_MAX): ?int
    {
        $validated = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $max]]);

        return $validated === false ? null : $validated;
    }

    private function nonNegativeInteger(string $value, int $max = PHP_INT_MAX): ?int
    {
        $validated = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => $max]]);

        return $validated === false ? null : $validated;
    }

    private function error(array &$errors, string $column, string $message): void
    {
        $errors[] = ['column' => $column, 'message' => $message];
    }
}
