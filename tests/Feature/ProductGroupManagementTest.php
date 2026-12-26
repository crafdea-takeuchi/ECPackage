<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductAttributeDefinition;
use App\Models\ProductAttributeValue;
use App\Models\ProductGroup;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ProductGroupManagementTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function productInput(ProductGroup $group, array $values = [], array $overrides = []): array
    {
        return array_replace([
            'name' => '果汁グミ ブドウ味',
            'sku' => 'GUMMY-GRAPE',
            'product_group_id' => $group->id,
            'attribute_values' => $values,
            'category_ids' => [],
            'unit_id' => Unit::factory()->create()->id,
            'registration_status' => 'provisional',
            'publication_status' => 'private',
            'default_sale_price' => null,
        ], $overrides);
    }

    public function test_old_management_routes_are_removed_without_removing_group_data(): void
    {
        $group = ProductGroup::factory()->create();
        $this->actingAs(User::factory()->admin()->create());

        $this->get('/admin/product-groups')->assertNotFound();
        $this->get('/admin/product-groups/'.$group->id.'/edit')->assertNotFound();
        $this->put('/admin/product-groups/'.$group->id, ['name' => '変更'])->assertNotFound();
        $this->assertModelExists($group);
    }

    public function test_provisional_product_can_omit_required_attributes_but_confirmed_product_cannot(): void
    {
        $group = ProductGroup::factory()->create();
        $required = ProductAttributeDefinition::factory()->create(['product_group_id' => $group->id, 'name' => '味', 'code' => 'flavor', 'is_required' => true]);
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post('/admin/products', $this->productInput($group))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('products', 1);
        $this->post('/admin/products', $this->productInput($group, [], ['sku' => 'GUMMY-ORANGE', 'registration_status' => 'confirmed', 'default_sale_price' => '200']))->assertSessionHasErrors(["attribute_values.$required->id" => '味を入力してください。']);
        $this->assertDatabaseCount('products', 1);
    }

    public function test_product_saves_text_number_and_select_attributes(): void
    {
        $group = ProductGroup::factory()->create();
        $text = ProductAttributeDefinition::factory()->create(['product_group_id' => $group->id, 'name' => '産地', 'code' => 'origin', 'input_type' => 'text']);
        $number = ProductAttributeDefinition::factory()->create(['product_group_id' => $group->id, 'name' => '容量', 'code' => 'weight', 'input_type' => 'number']);
        $select = ProductAttributeDefinition::factory()->create(['product_group_id' => $group->id, 'name' => '味', 'code' => 'flavor', 'input_type' => 'select', 'options' => ['ブドウ', 'ミカン']]);
        $values = [$text->id => '北海道', $number->id => '54.5', $select->id => 'ブドウ'];
        $this->actingAs(User::factory()->admin()->create())->post('/admin/products', $this->productInput($group, $values))->assertSessionHasNoErrors();
        $product = Product::firstOrFail();
        $this->assertSame($group->id, $product->product_group_id);
        $this->assertSame($values, $product->attributeValues()->orderBy('product_attribute_definition_id')->pluck('value', 'product_attribute_definition_id')->all());
        $this->get('/admin/products/'.$product->id.'/edit')->assertInertia(fn (Assert $page) => $page->where('product.group.name', $group->name)->has('product.attribute_values', 3));
    }

    #[TestWith(['number', '12.1234567'])]
    #[TestWith(['number', 'not-a-number'])]
    #[TestWith(['select', '存在しない味'])]
    public function test_invalid_dynamic_attribute_value_is_rejected(string $type, string $value): void
    {
        $group = ProductGroup::factory()->create();
        $definition = ProductAttributeDefinition::factory()->create(['product_group_id' => $group->id, 'name' => '属性', 'input_type' => $type, 'options' => $type === 'select' ? ['選択肢'] : null]);
        $this->actingAs(User::factory()->admin()->create())->post('/admin/products', $this->productInput($group, [$definition->id => $value]))->assertSessionHasErrors("attribute_values.$definition->id");
        $this->assertDatabaseCount('products', 0);
    }

    public function test_attribute_from_another_group_and_inactive_new_group_are_rejected(): void
    {
        $group = ProductGroup::factory()->create();
        $other = ProductAttributeDefinition::factory()->create();
        $this->actingAs(User::factory()->admin()->create())->post('/admin/products', $this->productInput($group, [$other->id => 'value']))->assertSessionHasErrors('attribute_values');
        $inactive = ProductGroup::factory()->create(['status' => 'inactive']);
        $this->post('/admin/products', $this->productInput($inactive))->assertSessionHasErrors(['product_group_id' => '有効な基本商品を選択してください。']);
        $this->assertDatabaseCount('products', 0);
    }

    public function test_changing_group_removes_old_values_and_saves_new_values(): void
    {
        $oldGroup = ProductGroup::factory()->create();
        $oldDefinition = ProductAttributeDefinition::factory()->create(['product_group_id' => $oldGroup->id]);
        $newGroup = ProductGroup::factory()->create();
        $newDefinition = ProductAttributeDefinition::factory()->create(['product_group_id' => $newGroup->id]);
        $product = Product::factory()->create(['product_group_id' => $oldGroup->id]);
        ProductAttributeValue::factory()->create(['product_id' => $product->id, 'product_attribute_definition_id' => $oldDefinition->id, 'value' => 'old']);
        $input = $this->productInput($newGroup, [$newDefinition->id => 'new'], ['sku' => $product->sku, 'unit_id' => $product->unit_id, 'lock_version' => 0]);
        $this->actingAs(User::factory()->admin()->create())->put('/admin/products/'.$product->id, $input)->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('product_attribute_values', ['product_id' => $product->id, 'product_attribute_definition_id' => $oldDefinition->id]);
        $this->assertDatabaseHas('product_attribute_values', ['product_id' => $product->id, 'product_attribute_definition_id' => $newDefinition->id, 'value' => 'new']);
    }

    public function test_group_and_attribute_filters_find_matching_products(): void
    {
        $group = ProductGroup::factory()->create(['name' => '果汁グミ']);
        $definition = ProductAttributeDefinition::factory()->create(['product_group_id' => $group->id, 'name' => '味']);
        $grape = Product::factory()->create(['product_group_id' => $group->id, 'name' => 'ブドウ味']);
        $orange = Product::factory()->create(['product_group_id' => $group->id, 'name' => 'ミカン味']);
        ProductAttributeValue::factory()->create(['product_id' => $grape->id, 'product_attribute_definition_id' => $definition->id, 'value' => 'ブドウ']);
        ProductAttributeValue::factory()->create(['product_id' => $orange->id, 'product_attribute_definition_id' => $definition->id, 'value' => 'ミカン']);
        Product::factory()->create();
        $this->actingAs(User::factory()->admin()->create());
        $this->get('/admin/products?product_group_id='.$group->id)->assertInertia(fn (Assert $page) => $page->where('products.total', 2));
        $this->get('/admin/products?attribute_definition_id='.$definition->id.'&attribute_value=ブドウ')->assertInertia(fn (Assert $page) => $page->where('products.total', 1)->where('products.data.0.id', $grape->id));
        $this->get('/admin/products?attribute_definition_id='.$definition->id)->assertInertia(fn (Assert $page) => $page->where('products.total', 2));
    }
}
