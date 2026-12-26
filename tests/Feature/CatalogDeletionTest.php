<?php

namespace Tests\Feature;

use App\Enums\AdminScreen;
use App\Models\AdminRole;
use App\Models\Category;
use App\Models\OrderLine;
use App\Models\Product;
use App\Models\PurchaseReceiptLine;
use App\Models\SaleGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class CatalogDeletionTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_unused_entries_can_be_deleted_with_their_own_settings(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $product = Product::factory()->create();
        $category = Category::factory()->create();
        $product->categories()->attach($category);
        $entry = $product->catalogEntry;
        $entry->categories()->attach($category);

        $productUrl = '/admin/products/'.$product->id;
        $this->get($productUrl.'/edit')->assertInertia(fn ($page) => $page->where('deleteBlockedReasons', []));
        $this->delete($productUrl, ['lock_version' => 1])->assertSessionHasErrors('delete');
        $this->assertModelExists($product);
        $this->delete($productUrl, ['lock_version' => 0])->assertSessionHasNoErrors()->assertRedirect('/admin/products');

        $this->assertModelMissing($product);
        $this->assertModelMissing($entry);
        $this->assertDatabaseMissing('catalog_entry_categories', ['catalog_entry_id' => $entry->id]);
        $this->assertModelExists($category);

        $member = Product::factory()->create();
        $group = SaleGroup::create(['type' => 'set', 'name' => '誤登録のセット']);
        $group->items()->create(['product_id' => $member->id, 'quantity' => 1, 'sort_order' => 0]);
        $groupEntry = $group->entry()->create();

        $this->delete('/admin/sale-groups/'.$group->id, ['lock_version' => 0])
            ->assertSessionHasNoErrors()->assertRedirect('/admin/sale-groups');

        $this->assertModelMissing($group);
        $this->assertModelMissing($groupEntry);
        $this->assertDatabaseMissing('sale_group_items', ['sale_group_id' => $group->id]);
        $this->assertModelExists($member);
    }

    public function test_order_receipt_and_sale_group_references_prevent_deletion(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $ordered = Product::factory()->create();
        $member = Product::factory()->create();
        $group = SaleGroup::create(['type' => 'set', 'name' => '注文済みセット']);
        $group->entry()->create();
        OrderLine::factory()->create(['product_id' => $ordered->id, 'sale_group_id' => $group->id]);
        PurchaseReceiptLine::factory()->create(['product_id' => $ordered->id]);
        $group->items()->create(['product_id' => $member->id, 'quantity' => 1, 'sort_order' => 0])
            ->forceFill(['excluded' => true])->save();

        foreach ([
            [$ordered, ['注文履歴から参照されています。', '入庫履歴から参照されています。']],
            [$member, ['販売形態の構成データから参照されています。']],
        ] as [$product, $reasons]) {
            $url = '/admin/products/'.$product->id;
            $this->get($url.'/edit')->assertInertia(fn ($page) => $page->where('deleteBlockedReasons', $reasons));
            $this->delete($url, ['lock_version' => 0])->assertSessionHasErrors([
                'delete' => '削除できません。'.implode('', $reasons).'販売停止をご利用ください。',
            ]);
            $this->assertModelExists($product);
        }

        $groupUrl = '/admin/sale-groups/'.$group->id;
        $this->get($groupUrl.'/edit')->assertInertia(fn ($page) => $page
            ->where('deleteBlockedReasons', ['注文履歴から参照されています。']));
        $this->delete($groupUrl, ['lock_version' => 0])->assertSessionHasErrors('delete');
        $this->assertModelExists($group);
    }

    public function test_staff_with_screen_access_cannot_delete_catalog_entries(): void
    {
        $product = Product::factory()->create();
        $group = SaleGroup::create(['type' => 'set', 'name' => 'セット']);
        $role = AdminRole::factory()->screens([AdminScreen::Products, AdminScreen::SaleGroups])->create();
        $this->actingAs(User::factory()->staff($role)->create());

        $this->delete('/admin/products/'.$product->id, ['lock_version' => 0])->assertForbidden();
        $this->delete('/admin/sale-groups/'.$group->id, ['lock_version' => 0])->assertForbidden();
        $this->assertModelExists($product);
        $this->assertModelExists($group);
    }
}
