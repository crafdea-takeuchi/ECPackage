<?php

namespace Tests\Feature;

use App\CsvImports\ProductDisplayOrderCsvImportDefinition;
use App\Enums\CsvImportStatus;
use App\Exceptions\CsvImportFormatException;
use App\Jobs\ValidateCsvImport;
use App\Models\CsvImport;
use App\Models\Product;
use App\Models\ProductGroup;
use App\Models\User;
use App\Services\Csv\CsvImportManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProductDisplayOrderCsvImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('csv_imports');
        config(['csv-imports.disk' => 'csv_imports']);
        $this->admin = User::factory()->admin()->create();
    }

    public function test_routes_require_verified_admin(): void
    {
        $url = '/admin/products/display-orders/csv-imports/create';

        $this->get($url)->assertRedirect('/admin/login');
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
        $this->actingAs(User::factory()->admin()->unverified()->create())->get($url)->assertRedirect('/email/verify');
    }

    public function test_upload_uses_dedicated_type_and_queues_validation(): void
    {
        Queue::fake();
        $headers = implode(',', app(ProductDisplayOrderCsvImportDefinition::class)->requiredHeaders());

        $response = $this->actingAs($this->admin)->post('/admin/products/display-orders/csv-imports', [
            'file' => UploadedFile::fake()->createWithContent('display-orders.csv', $headers."\n"),
        ]);

        $import = CsvImport::firstOrFail();
        $response->assertRedirect('/admin/products/display-orders/csv-imports/'.$import->id);
        $this->assertSame('product_display_orders', $import->type);
        Queue::assertPushed(ValidateCsvImport::class, fn (ValidateCsvImport $job): bool => $job->csvImportId === $import->id);
    }

    public function test_admin_can_open_dedicated_page_and_download_current_display_orders(): void
    {
        $group = ProductGroup::factory()->create(['name' => '基本フライパン', 'display_order' => 10, 'lock_version' => 2]);
        Product::factory()->create(['name' => '所属商品', 'sku' => 'GROUPED-001', 'product_group_id' => $group->id, 'display_order' => 1]);
        $standalone = Product::factory()->create(['name' => '単独商品', 'sku' => 'SINGLE-001', 'display_order' => 20, 'lock_version' => 3]);
        ProductGroup::factory()->create(['name' => '後の基本商品', 'display_order' => 30]);

        $this->assertSame(
            ['基本フライパン', '単独商品', '後の基本商品'],
            array_column(app(ProductDisplayOrderCsvImportDefinition::class)->templateRows(), '商品名'),
        );

        $this->actingAs($this->admin)
            ->get('/admin/products/display-orders/csv-imports/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Products/CsvImports/Create')
                ->where('context.type', 'product_display_orders')
                ->where('context.title', '商品表示順CSV変更')
                ->where('context.template_section_title', '現在の表示順CSV・項目説明')
                ->where('context.template_download_label', '現在の表示順CSVをダウンロード')
                ->has('context.fields', 6));

        $response = $this->actingAs($this->admin)->get('/admin/products/display-orders/csv-imports/template');

        $response->assertOk()->assertDownload('product_display_orders-template.csv');
        $content = substr($response->streamedContent(), 3);
        $this->assertStringContainsString("対象種別,対象ID,商品コード,商品名,表示順,更新番号\n", $content);
        $this->assertStringContainsString("基本商品,{$group->id},,基本フライパン,10,2\n", $content);
        $this->assertStringContainsString("販売商品,{$standalone->id},SINGLE-001,単独商品,20,3\n", $content);
        $this->assertStringNotContainsString('GROUPED-001', $content);
    }

    public function test_valid_csv_updates_group_and_standalone_order_and_blank_clears_order(): void
    {
        $group = ProductGroup::factory()->create(['name' => '基本商品', 'display_order' => null]);
        $grouped = Product::factory()->create(['name' => '所属商品', 'product_group_id' => $group->id, 'display_order' => 99]);
        $standalone = Product::factory()->create(['name' => '単独商品', 'sku' => 'SINGLE-001', 'display_order' => 30]);
        $import = $this->makeImport([
            $this->groupRow($group, '5'),
            $this->productRow($standalone, ''),
        ]);

        $manager = app(CsvImportManager::class);
        $manager->validate($import);
        $this->assertSame(CsvImportStatus::Ready, $import->fresh()->status, $import->errors()->get()->toJson(JSON_UNESCAPED_UNICODE));

        $manager->execute($import);

        $this->assertSame(CsvImportStatus::Completed, $import->fresh()->status);
        $this->assertSame(2, $import->fresh()->imported_rows);
        $this->assertSame(5, $group->fresh()->display_order);
        $this->assertSame(1, $group->fresh()->lock_version);
        $this->assertNull($standalone->fresh()->display_order);
        $this->assertSame(1, $standalone->fresh()->lock_version);
        $this->assertSame(99, $grouped->fresh()->display_order);
    }

    public function test_invalid_order_duplicate_target_and_grouped_product_are_rejected(): void
    {
        $group = ProductGroup::factory()->create(['name' => '基本商品']);
        $grouped = Product::factory()->create(['name' => '所属商品', 'sku' => 'GROUPED-001', 'product_group_id' => $group->id]);
        $import = $this->makeImport([
            $this->groupRow($group, '0'),
            $this->groupRow($group, '10'),
            $this->productRow($grouped, '20'),
        ]);

        app(CsvImportManager::class)->validate($import);

        $this->assertSame(CsvImportStatus::Invalid, $import->fresh()->status);
        $this->assertDatabaseHas('csv_import_errors', [
            'csv_import_id' => $import->id,
            'row_number' => 2,
            'column' => '表示順',
            'message' => '表示順は空欄、または1〜999999の整数で入力してください。',
        ]);
        $this->assertDatabaseHas('csv_import_errors', [
            'csv_import_id' => $import->id,
            'row_number' => 3,
            'column' => '対象ID',
            'message' => 'CSV内で同じ対象が重複しています。',
        ]);
        $this->assertDatabaseHas('csv_import_errors', [
            'csv_import_id' => $import->id,
            'row_number' => 4,
            'column' => '対象ID',
            'message' => '基本商品に属していない販売商品が見つかりません。',
        ]);
        $this->assertSame(0, $group->fresh()->lock_version);
    }

    public function test_confirmation_fields_are_checked(): void
    {
        $product = Product::factory()->create(['name' => '単独商品', 'sku' => 'SINGLE-001']);
        $row = $this->productRow($product, '10');
        $row['商品コード'] = 'OTHER';
        $row['商品名'] = '別商品';
        $row['更新番号'] = '99';
        $import = $this->makeImport([$row]);

        app(CsvImportManager::class)->validate($import);

        $this->assertSame(CsvImportStatus::Invalid, $import->fresh()->status);
        foreach (['商品コード', '商品名', '更新番号'] as $column) {
            $this->assertDatabaseHas('csv_import_errors', ['csv_import_id' => $import->id, 'column' => $column]);
        }
    }

    public function test_change_after_validation_rolls_back_every_row(): void
    {
        $group = ProductGroup::factory()->create(['name' => '基本商品']);
        $product = Product::factory()->create(['name' => '単独商品', 'sku' => 'SINGLE-001']);
        $import = $this->makeImport([
            $this->groupRow($group, '10'),
            $this->productRow($product, '20'),
        ]);
        $manager = app(CsvImportManager::class);
        $manager->validate($import);
        $this->assertSame(CsvImportStatus::Ready, $import->fresh()->status, $import->errors()->get()->toJson(JSON_UNESCAPED_UNICODE));

        $product->update(['name' => '更新後の商品名']);
        $product->increment('lock_version');

        try {
            $manager->execute($import);
            $this->fail('CSV execution should fail after target changes.');
        } catch (CsvImportFormatException) {
        }

        $this->assertSame(CsvImportStatus::Failed, $import->fresh()->status);
        $this->assertNull($group->fresh()->display_order);
        $this->assertNull($product->fresh()->display_order);
    }

    public function test_rows_not_in_csv_are_not_changed_when_positive_order_is_imported(): void
    {
        $updated = ProductGroup::factory()->create(['name' => '更新対象', 'display_order' => 50]);
        $unchanged = ProductGroup::factory()->create(['name' => '対象外', 'display_order' => 60]);
        $import = $this->makeImport([$this->groupRow($updated, '1')]);
        $manager = app(CsvImportManager::class);

        $manager->validate($import);
        $manager->execute($import);

        $this->assertSame(1, $updated->fresh()->display_order);
        $this->assertSame(60, $unchanged->fresh()->display_order);
    }

    private function groupRow(ProductGroup $group, string $displayOrder): array
    {
        return [
            '対象種別' => '基本商品',
            '対象ID' => (string) $group->id,
            '商品コード' => '',
            '商品名' => $group->name,
            '表示順' => $displayOrder,
            '更新番号' => (string) ($group->lock_version ?? 0),
        ];
    }

    private function productRow(Product $product, string $displayOrder): array
    {
        return [
            '対象種別' => '販売商品',
            '対象ID' => (string) $product->id,
            '商品コード' => $product->sku,
            '商品名' => $product->name,
            '表示順' => $displayOrder,
            '更新番号' => (string) ($product->lock_version ?? 0),
        ];
    }

    private function makeImport(array $rows): CsvImport
    {
        $headers = app(ProductDisplayOrderCsvImportDefinition::class)->requiredHeaders();
        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, $headers, ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($stream, array_map(fn (string $header): string => $row[$header] ?? '', $headers), ',', '"', '');
        }
        rewind($stream);
        $contents = stream_get_contents($stream);
        fclose($stream);

        $path = 'tests/product-display-orders-'.uniqid('', true).'.csv';
        Storage::disk('csv_imports')->put($path, $contents);

        return CsvImport::create([
            'type' => 'product_display_orders',
            'original_filename' => 'product-display-orders.csv',
            'disk' => 'csv_imports',
            'path' => $path,
            'file_hash' => hash('sha256', $contents),
            'status' => CsvImportStatus::Uploaded,
            'created_by' => $this->admin->id,
        ]);
    }
}
