<?php

namespace Tests\Feature;

use App\Models\InventoryLot;
use App\Models\Product;
use App\Models\ProductAttributeDefinition;
use App\Models\ProductGroup;
use App\Models\ProductSupplier;
use App\Models\PurchaseReceiptLine;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BasicProductWorkspaceTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function admin(): User
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        return $admin;
    }

    private function definition(ProductGroup $group): ProductAttributeDefinition
    {
        return ProductAttributeDefinition::factory()->create([
            'product_group_id' => $group->id, 'name' => 'サイズ', 'code' => 'size',
            'input_type' => 'select', 'options' => ['20cm', '24cm', '26cm'], 'is_required' => true,
        ]);
    }

    private function input(ProductGroup $group, ProductAttributeDefinition $definition, array $overrides = []): array
    {
        return array_replace([
            'name' => '鉄フライパン20cm', 'sku' => '', 'product_group_id' => $group->id,
            'unit_id' => Unit::factory()->create()->id,
            'registration_status' => 'confirmed', 'publication_status' => 'public',
            'default_sale_price' => '3000', 'attribute_values' => [$definition->id => '20cm'],
        ], $overrides);
    }

    public function test_display_order_is_saved_and_invalid_values_are_rejected(): void
    {
        $this->admin();
        $productData = [
            'name' => '単独商品',
            'sku' => '',
            'product_group_id' => null,
            'display_order' => 15,
            'unit_id' => Unit::factory()->create()->id,
            'registration_status' => 'provisional',
            'publication_status' => 'private',
            'shortage_policy' => 'reject',
            'kind' => 'single',
            'bundle_components' => [],
            'images_present' => true,
            'images' => [],
            'category_ids' => [],
            'attribute_values' => [],
        ];

        $this->post(route('admin.products.store'), $productData)->assertSessionHasNoErrors();
        $product = Product::where('name', '単独商品')->firstOrFail();
        $this->assertSame(15, $product->display_order);

        $this->put(route('admin.products.update', $product), [
            ...$productData,
            'display_order' => '',
            'lock_version' => 0,
        ])->assertSessionHasNoErrors();
        $this->assertNull($product->fresh()->display_order);

        $this->post(route('admin.products.store'), [
            ...$productData,
            'name' => '不正な販売商品',
            'display_order' => 0,
        ])->assertSessionHasErrors(['display_order' => '表示順を指定する場合は1〜999999の整数で入力してください（空欄可）。']);
    }

    public function test_grouped_product_form_updates_basic_product_order_for_all_members(): void
    {
        $this->admin();
        $group = ProductGroup::factory()->create(['display_order' => 5]);
        $definition = $this->definition($group);
        $sibling = Product::factory()->create(['product_group_id' => $group->id, 'display_order' => 77]);
        $data = $this->input($group, $definition, [
            'display_order' => null,
            'group_display_order' => 12,
            'group_lock_version' => $group->fresh()->lock_version,
        ]);

        $this->post(route('admin.products.store'), $data)->assertSessionHasNoErrors();
        $product = Product::latest('id')->firstOrFail();
        $this->assertSame(12, $group->fresh()->display_order);
        $this->assertSame(12, $sibling->fresh()->group->display_order);
        $this->assertNull($product->display_order);
        $this->assertSame(1, $group->fresh()->lock_version);

        $this->put(route('admin.products.update', $product), [
            ...$data,
            'group_display_order' => '',
            'group_lock_version' => 1,
            'lock_version' => 0,
        ])->assertSessionHasNoErrors();
        $this->assertNull($group->fresh()->display_order);
        $this->assertSame(2, $group->fresh()->lock_version);
    }

    public function test_group_order_rejects_stale_edits_and_direct_child_order_changes(): void
    {
        $this->admin();
        $group = ProductGroup::factory()->create(['display_order' => 5]);
        $definition = $this->definition($group);
        $product = Product::factory()->create(['product_group_id' => $group->id, 'display_order' => 77]);
        $data = $this->input($group, $definition, [
            'name' => 'Updated product',
            'display_order' => null,
            'group_display_order' => 9,
            'group_lock_version' => $group->fresh()->lock_version,
            'lock_version' => $product->fresh()->lock_version,
        ]);

        $this->put(route('admin.products.update', $product), [...$data, 'display_order' => 4])
            ->assertSessionHasErrors('display_order');
        $this->assertSame(5, $group->fresh()->display_order);

        $group->increment('lock_version');
        $this->put(route('admin.products.update', $product), $data)
            ->assertSessionHasErrors('group_display_order');
        $this->assertSame(5, $group->fresh()->display_order);
        $this->assertSame(77, $product->fresh()->display_order);
        $this->assertNotSame('Updated product', $product->name);

        $this->put(route('admin.products.update', $product), [
            ...$data,
            'group_lock_version' => $group->fresh()->lock_version,
        ])->assertSessionHasNoErrors();
        $this->assertSame(9, $group->fresh()->display_order);
        $this->assertSame(77, $product->fresh()->display_order);
    }

    public function test_product_management_orders_by_effective_display_order_before_pagination(): void
    {
        $this->admin();
        $earlyGroup = ProductGroup::factory()->create(['name' => 'Group A', 'display_order' => 2]);
        $laterGroup = ProductGroup::factory()->create(['name' => 'Group B', 'display_order' => 5]);
        $early = Product::factory()->create(['name' => 'Early group product', 'product_group_id' => $earlyGroup->id, 'display_order' => 99]);
        $standalone = Product::factory()->create(['name' => 'Standalone product', 'display_order' => 3]);
        $laterA = Product::factory()->create(['name' => 'Later A', 'product_group_id' => $laterGroup->id, 'display_order' => 1]);
        $laterB = Product::factory()->create(['name' => 'Later B', 'product_group_id' => $laterGroup->id]);
        Product::factory()->count(17)->create(['display_order' => null]);
        Product::factory()->create(['name' => 'Last product', 'display_order' => null]);

        $this->get(route('admin.products.index'))->assertInertia(fn (Assert $page) => $page
            ->where('products.total', 22)
            ->where('products.data.0.id', $early->id)
            ->where('products.data.1.id', $standalone->id)
            ->where('products.data.2.id', $laterA->id)
            ->where('products.data.3.id', $laterB->id)
            ->has('products.data', 20));
        $this->get(route('admin.products.index', ['page' => 2]))->assertInertia(fn (Assert $page) => $page
            ->where('products.current_page', 2)->has('products.data', 2));
        $this->get(route('admin.products.index', ['ungrouped' => 1]))->assertInertia(fn (Assert $page) => $page
            ->where('products.data.0.id', $standalone->id));
        $this->assertSame(1, $laterA->fresh()->display_order);
        $this->assertSame(5, $laterA->fresh()->group->display_order);
    }

    public function test_required_attribute_and_duplicate_combinations_are_rejected_atomically(): void
    {
        $this->admin();
        $group = ProductGroup::factory()->create();
        $definition = $this->definition($group);
        $data = $this->input($group, $definition);
        foreach ([null, '', '   '] as $blank) {
            $this->post(route('admin.products.store'), [...$data, 'attribute_values' => [$definition->id => $blank]])
                ->assertSessionHasErrors('attribute_values.'.$definition->id);
        }
        $this->post(route('admin.products.store'), $data)->assertSessionHasNoErrors();
        $this->post(route('admin.products.store'), [...$data, 'name' => '重複'])
            ->assertSessionHasErrors(['attribute_values' => 'この属性の組み合わせはすでに登録されています。']);
        $this->assertDatabaseCount('products', 1);
        $this->assertDatabaseCount('product_attribute_values', 1);
        $other = $this->input($group, $definition, ['attribute_values' => [$definition->id => '24cm']]);
        $this->post(route('admin.products.store'), $other)->assertSessionHasNoErrors();
        $product = Product::latest('id')->first();
        $this->put(route('admin.products.update', $product), [...$data, 'unit_id' => $product->unit_id, 'lock_version' => 0])
            ->assertSessionHasErrors('attribute_values');
        $this->assertSame('24cm', $product->attributeValues()->first()->value);
        $this->assertSame(0, $product->fresh()->lock_version);
    }

    public function test_numeric_equivalent_combinations_are_duplicates_but_other_groups_are_independent(): void
    {
        $this->admin();
        $group = ProductGroup::factory()->create();
        $definition = ProductAttributeDefinition::factory()->create(['product_group_id' => $group->id, 'input_type' => 'number']);
        $data = $this->input($group, $definition, ['attribute_values' => [$definition->id => '20']]);
        $this->post(route('admin.products.store'), $data)->assertSessionHasNoErrors();
        $this->post(route('admin.products.store'), [...$data, 'attribute_values' => [$definition->id => '20.000000']])->assertSessionHasErrors('attribute_values');
        $other = ProductGroup::factory()->create();
        $this->post(route('admin.products.store'), $this->input($other, $this->definition($other)))->assertSessionHasNoErrors();
    }

    public function test_inactive_parent_prevents_additions_without_modifying_existing_products(): void
    {
        $this->admin();
        $group = ProductGroup::factory()->create();
        $definition = $this->definition($group);
        $data = $this->input($group, $definition);
        $this->post(route('admin.products.store'), $data)->assertSessionHasNoErrors();
        $product = Product::where('product_group_id', $group->id)->firstOrFail();
        $group->update(['status' => 'inactive']);
        $this->assertSame('public', $product->fresh()->publication_status);
        $this->assertSame('confirmed', $product->fresh()->registration_status);
        $this->post(route('admin.products.store'), [...$data, 'attribute_values' => [$definition->id => '24cm']])->assertSessionHasErrors('product_group_id');
        $this->get(route('admin.products.create', ['product_group_id' => $group->id]))->assertSessionHasErrors('product_group_id');
        $this->put(route('admin.products.update', $product), [...$data, 'unit_id' => $product->unit_id, 'lock_version' => 0, 'name' => '既存編集'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('products', ['id' => $product->id, 'name' => '既存編集']);
    }

    public function test_product_search_supports_legacy_group_ungrouped_and_stock_filters(): void
    {
        $this->admin();
        $group = ProductGroup::factory()->create();
        $product = Product::factory()->create(['product_group_id' => $group->id, 'sku' => 'IRON-PAN']);
        $standalone = Product::factory()->create(['shortage_policy' => 'backorder']);
        InventoryLot::factory()->create(['product_id' => $product->id, 'purchase_receipt_line_id' => PurchaseReceiptLine::factory()->create(['product_id' => $product->id, 'product_supplier_id' => ProductSupplier::factory()->create(['product_id' => $product->id])->id])->id, 'current_quantity' => 5]);
        $this->get(route('admin.products.index', ['product_group_id' => $group->id, 'q' => 'IRON']))
            ->assertInertia(fn (Assert $page) => $page->where('products.total', 1)->where('products.data.0.group.id', $group->id));
        $this->get(route('admin.products.index', ['ungrouped' => 1]))
            ->assertInertia(fn (Assert $page) => $page->where('products.total', 1)->where('products.data.0.id', $standalone->id));
        $this->get(route('admin.products.index', ['availability' => 'available']))
            ->assertInertia(fn (Assert $page) => $page->where('products.total', 1)->where('products.data.0.id', $product->id));
        $this->get(route('admin.products.index', ['availability' => 'backorder']))
            ->assertInertia(fn (Assert $page) => $page->where('products.total', 1)->where('products.data.0.id', $standalone->id));
    }

    public function test_combination_compares_all_active_attributes_and_excludes_current_product(): void
    {
        $this->admin();
        $group = ProductGroup::factory()->create();
        $size = $this->definition($group);
        $color = ProductAttributeDefinition::factory()->create([
            'product_group_id' => $group->id, 'name' => 'カラー', 'input_type' => 'select',
            'options' => ['黒', '赤'], 'is_required' => true,
        ]);
        $black = $this->input($group, $size, ['attribute_values' => [$size->id => '20cm', $color->id => '黒']]);
        $this->post(route('admin.products.store'), $black)->assertSessionHasNoErrors();
        $red = [...$black, 'attribute_values' => [$color->id => '赤', $size->id => '20cm']];
        $this->post(route('admin.products.store'), $red)->assertSessionHasNoErrors();
        $product = Product::latest('id')->first();
        $this->put(route('admin.products.update', $product), [...$red, 'unit_id' => $product->unit_id, 'lock_version' => 0])
            ->assertSessionHasNoErrors();
        $this->post(route('admin.products.store'), [...$black, 'attribute_values' => [$color->id => '黒', $size->id => '20cm']])
            ->assertSessionHasErrors('attribute_values');
        $this->assertDatabaseCount('products', 2);
    }
}
