<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CategoryBrowseTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function publicProduct(array $overrides = []): Product
    {
        return Product::factory()->create(array_replace([
            'registration_status' => 'confirmed',
            'publication_status' => 'public',
            'default_sale_price' => '1000',
        ], $overrides));
    }

    public function test_category_page_lists_effective_categories_including_empty_ones_in_tree_order(): void
    {
        $later = Category::factory()->create(['name' => 'オーラルケア', 'sort_order' => 20]);
        $child = Category::factory()->create(['name' => '歯ブラシ', 'parent_id' => $later->id, 'sort_order' => 5]);
        $earlier = Category::factory()->create(['name' => '各種洗浄剤', 'sort_order' => 10]);
        $empty = Category::factory()->create(['name' => '商品なし', 'sort_order' => 30]);
        $privateOnly = Category::factory()->create(['name' => '非公開商品のみ', 'sort_order' => 40]);
        $inactive = Category::factory()->create(['name' => '無効な親', 'status' => 'inactive']);
        $inactiveChild = Category::factory()->create(['name' => '見せない子', 'parent_id' => $inactive->id]);

        $first = $this->publicProduct();
        $first->categories()->attach($child);
        $second = $this->publicProduct();
        $second->categories()->attach($earlier);
        $private = Product::factory()->create(['publication_status' => 'private']);
        $private->categories()->attach($privateOnly);
        $hidden = $this->publicProduct();
        $hidden->categories()->attach($inactiveChild);

        $this->get(route('home'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Home')
            ->has('categories', 4)
            ->where('categories.0.name', '各種洗浄剤')
            ->where('categories.0.product_count', 1)
            ->where('categories.0.children', [])
            ->where('categories.1.name', 'オーラルケア')
            ->where('categories.1.product_count', 1)
            ->has('categories.1.children', 1)
            ->where('categories.1.children.0.name', '歯ブラシ')
            ->where('categories.1.children.0.shop_url', '/shop?category_id='.$child->id)
            ->where('categories.2.name', '商品なし')
            ->where('categories.2.product_count', 0)
            ->where('categories.3.name', '非公開商品のみ')
            ->where('categories.3.product_count', 0));
    }

    public function test_parent_filter_includes_active_descendants_without_duplicates(): void
    {
        $root = Category::factory()->create(['name' => '親']);
        $child = Category::factory()->create(['name' => '子', 'parent_id' => $root->id]);
        $inactiveChild = Category::factory()->create(['name' => '無効な子', 'parent_id' => $root->id, 'status' => 'inactive']);
        $other = Category::factory()->create(['name' => '別分類']);

        $direct = $this->publicProduct(['name' => '親の商品']);
        $direct->categories()->attach($root);
        $nested = $this->publicProduct(['name' => '子の商品']);
        $nested->categories()->attach([$root->id, $child->id]);
        $hidden = $this->publicProduct(['name' => '無効な子の商品']);
        $hidden->categories()->attach($inactiveChild);
        $unrelated = $this->publicProduct(['name' => '別の商品']);
        $unrelated->categories()->attach($other);

        $this->get('/shop?category_id='.$root->id)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('products.total', 2)
            ->has('products.data', 2));
        $this->get('/shop?category_id='.$child->id)->assertInertia(fn (Assert $page) => $page
            ->where('products.total', 1)
            ->where('products.data.0.name', '子の商品'));
        $this->get('/shop?category_id='.$inactiveChild->id)->assertInertia(fn (Assert $page) => $page
            ->where('products.total', 0));
    }

    public function test_shop_filter_uses_paths_and_excludes_categories_below_inactive_parent(): void
    {
        $root = Category::factory()->create(['name' => 'オーラルケア']);
        $child = Category::factory()->create(['name' => '歯ブラシ', 'parent_id' => $root->id]);
        $inactive = Category::factory()->create(['name' => '無効', 'status' => 'inactive']);
        Category::factory()->create(['name' => '配下', 'parent_id' => $inactive->id]);
        $product = $this->publicProduct();
        $product->categories()->attach($child);

        $this->get(route('shop.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('categories', 2)
            ->where('categories.0.path', 'オーラルケア')
            ->where('categories.1.path', 'オーラルケア > 歯ブラシ'));
    }

    public function test_home_is_public_and_has_an_empty_category_state(): void
    {
        $this->get(route('home'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Home')
            ->where('categories', []));
        $this->get('/categories')->assertNotFound();
    }
}
