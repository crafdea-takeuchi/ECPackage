<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CategoryImageTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function input(?Category $category = null, array $overrides = []): array
    {
        return array_replace([
            'name' => $category?->name ?? 'オーラルケア',
            'parent_id' => $category?->parent_id,
            'sort_order' => $category?->sort_order ?? 0,
            'status' => $category?->status ?? 'active',
            'lock_version' => $category?->lock_version ?? 0,
            'images_present' => true,
            'images' => [],
        ], $overrides);
    }

    private function upload(): Category
    {
        Storage::fake('product_images');
        $this->actingAs(User::factory()->admin()->create())
            ->post(route('admin.categories.store'), $this->input(null, [
                'images' => [['file' => UploadedFile::fake()->image('category.png', 1200, 600), 'alt_text' => 'オーラルケア']],
            ]))
            ->assertSessionHasNoErrors();

        return Category::firstOrFail();
    }

    public function test_admin_can_register_category_icon_with_develop_image_pipeline(): void
    {
        $category = $this->upload();
        $image = $category->images()->firstOrFail();

        $this->assertNull($image->product_id);
        $this->assertNull($image->product_group_id);
        $this->assertSame($category->id, $image->category_id);
        $this->assertSame('image/png', $image->mime_type);
        $this->assertSame([1200, 600], [$image->width, $image->height]);
        $this->assertSame($image->path, $image->thumbnail_path);
        Storage::disk('product_images')->assertExists($image->path);

        $this->get(route('admin.categories.index'))->assertInertia(fn (Assert $page) => $page
            ->where('categories.0.image.id', $image->id));
        $this->get(route('admin.categories.edit', $category))->assertInertia(fn (Assert $page) => $page
            ->where('category.images.0.id', $image->id));
    }

    public function test_icon_can_be_replaced_deleted_and_omitted_fields_preserve_it(): void
    {
        $category = $this->upload();
        $old = $category->images()->firstOrFail();

        $this->put(route('admin.categories.update', $category), $this->input($category, [
            'images' => [['id' => $old->id, 'file' => UploadedFile::fake()->image('new.jpg')]],
        ]))->assertSessionHasNoErrors();
        $new = $old->fresh();
        Storage::disk('product_images')->assertMissing([$old->path, $old->thumbnail_path]);
        Storage::disk('product_images')->assertExists([$new->path, $new->thumbnail_path]);

        $data = $this->input($category->fresh());
        unset($data['images'], $data['images_present']);
        $this->put(route('admin.categories.update', $category), $data)->assertSessionHasNoErrors();
        $this->assertSame($new->path, $new->fresh()->path);

        $this->put(route('admin.categories.update', $category), $this->input($category->fresh()))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('product_images', ['id' => $new->id]);
        $this->assertSame([], Storage::disk('product_images')->allFiles());
    }

    public function test_public_icon_requires_effective_category_and_public_product_in_subtree(): void
    {
        $category = $this->upload();
        $image = $category->images()->firstOrFail();
        $this->post(route('logout'));
        $this->get($image->url)->assertNotFound();

        $child = Category::factory()->create(['parent_id' => $category->id]);
        $product = Product::factory()->create([
            'registration_status' => 'confirmed',
            'publication_status' => 'public',
            'default_sale_price' => '1000',
        ]);
        $product->categories()->attach($child);
        $this->get($image->url)->assertOk();

        $category->update(['status' => 'inactive']);
        $this->get($image->url)->assertNotFound();
        $this->actingAs(User::factory()->admin()->create())->get($image->url)->assertOk();
    }

    public function test_invalid_or_cross_owner_images_are_rejected(): void
    {
        $category = $this->upload();
        $other = Category::factory()->create();
        $image = $category->images()->firstOrFail();

        $this->put(route('admin.categories.update', $other), $this->input($other, [
            'images' => [['id' => $image->id]],
        ]))->assertSessionHasErrors('images.0.id');
        $this->put(route('admin.categories.update', $category), $this->input($category, [
            'images' => [['file' => UploadedFile::fake()->create('document.pdf', 10, 'application/pdf')]],
        ]))->assertSessionHasErrors('images.0.file');

        $this->assertSame($category->id, $image->fresh()->category_id);
    }

    public function test_stale_update_keeps_current_icon_and_cleans_prepared_files(): void
    {
        $category = $this->upload();
        $image = $category->images()->firstOrFail();
        $category->increment('lock_version');

        $this->put(route('admin.categories.update', $category), $this->input($category, [
            'lock_version' => 0,
            'images' => [['id' => $image->id, 'file' => UploadedFile::fake()->image('new.png')]],
        ]))->assertSessionHasErrors('lock_version');

        $this->assertSame($image->path, $image->fresh()->path);
        Storage::disk('product_images')->assertExists([$image->path, $image->thumbnail_path]);
        $this->assertCount(1, Storage::disk('product_images')->allFiles(), '画像1枚につき1ファイル');
    }
}
