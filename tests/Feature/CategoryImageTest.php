<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CategoryImageTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('product_images');
    }

    private function upload(Category $category, ?User $admin = null): TestResponse
    {
        return $this->actingAs($admin ?? User::factory()->admin()->create())
            ->postJson(route('admin.categories.images.store', $category), [
                'file' => UploadedFile::fake()->image('category.png', 1200, 600),
            ]);
    }

    public function test_edit_page_enables_immediate_save_after_category_creation(): void
    {
        $admin = User::factory()->admin()->create();
        $category = Category::factory()->create();

        $this->actingAs($admin)->get(route('admin.categories.create'))
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Categories/Form')->missing('imagesUrl'));

        $this->get(route('admin.categories.edit', $category))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Categories/Form')
                ->where('imagesUrl', route('admin.categories.images.store', $category, false)));
    }

    public function test_admin_can_upload_category_icon_immediately_with_develop_pipeline(): void
    {
        $category = Category::factory()->create();

        $response = $this->upload($category)->assertCreated();
        $image = $category->images()->sole();

        $response->assertJsonPath('image.id', $image->id)
            ->assertJsonPath('image.thumbnail_url', $image->thumbnail_url)
            ->assertJsonMissingPath('image.path')
            ->assertJsonMissingPath('image.disk');
        $this->assertSame([$category->id, null, null], [$image->category_id, $image->product_id, $image->product_group_id]);
        $this->assertSame(['image/png', 1200, 600], [$image->mime_type, $image->width, $image->height]);
        $this->assertSame($image->path, $image->thumbnail_path);
        $this->assertCount(1, Storage::disk('product_images')->allFiles());
        $this->assertSame(0, $category->fresh()->lock_version);

        $this->get(route('admin.categories.index'))->assertInertia(
            fn (Assert $page) => $page->where('categories.0.image.id', $image->id)
        );
    }

    public function test_second_icon_is_rejected_without_writing_another_file(): void
    {
        $category = Category::factory()->create();
        $admin = User::factory()->admin()->create();
        $this->upload($category, $admin)->assertCreated();

        $this->upload($category, $admin)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file' => '商品分類のアイコンは1枚だけ登録できます。']);

        $this->assertSame(1, $category->images()->count());
        $this->assertCount(1, Storage::disk('product_images')->allFiles());
    }

    public function test_icon_can_be_replaced_described_and_deleted_immediately(): void
    {
        $category = Category::factory()->create();
        $admin = User::factory()->admin()->create();
        $this->upload($category, $admin)->assertCreated();
        $image = $category->images()->sole();
        $oldPath = $image->path;

        $this->actingAs($admin)->postJson(route('admin.categories.images.replace', [$category, $image]), [
            'file' => UploadedFile::fake()->image('replacement.jpg', 800, 400),
        ])->assertOk()->assertJsonPath('image.id', $image->id);

        $fresh = $image->fresh();
        Storage::disk('product_images')->assertMissing($oldPath);
        Storage::disk('product_images')->assertExists($fresh->path);

        $this->patchJson(route('admin.categories.images.update', [$category, $fresh]), ['alt_text' => 'オーラルケア'])
            ->assertOk()->assertJsonPath('image.alt_text', 'オーラルケア');
        $this->assertSame('オーラルケア', $fresh->fresh()->alt_text);

        $this->deleteJson(route('admin.categories.images.destroy', [$category, $fresh]))->assertNoContent();
        $this->assertDatabaseMissing('product_images', ['id' => $image->id]);
        $this->assertSame([], Storage::disk('product_images')->allFiles());
    }

    public function test_invalid_and_cross_owner_operations_are_rejected(): void
    {
        $category = Category::factory()->create();
        $other = Category::factory()->create();
        $admin = User::factory()->admin()->create();
        $this->upload($category, $admin)->assertCreated();
        $image = $category->images()->sole();

        $this->actingAs($admin)->postJson(route('admin.categories.images.store', $other), [
            'file' => UploadedFile::fake()->create('document.pdf', 10, 'application/pdf'),
        ])->assertUnprocessable()->assertJsonValidationErrors('file');

        $this->patchJson(route('admin.categories.images.update', [$other, $image]), ['alt_text' => '不正'])->assertNotFound();
        $this->deleteJson(route('admin.categories.images.destroy', [$other, $image]))->assertNotFound();
        $this->assertSame($category->id, $image->fresh()->category_id);
    }

    public function test_saving_category_form_does_not_change_its_icon(): void
    {
        $category = Category::factory()->create();
        $admin = User::factory()->admin()->create();
        $this->upload($category, $admin)->assertCreated();
        $image = $category->images()->sole();

        $this->actingAs($admin)->put(route('admin.categories.update', $category), [
            'name' => '更新後の商品分類',
            'parent_id' => $category->parent_id,
            'sort_order' => $category->sort_order,
            'status' => $category->status,
            'lock_version' => $category->lock_version ?? 0,
        ])->assertSessionHasNoErrors();

        $this->assertSame($image->path, $image->fresh()->path);
        Storage::disk('product_images')->assertExists($image->path);
    }

    public function test_public_icon_requires_effective_category_and_public_product_in_subtree(): void
    {
        $category = Category::factory()->create();
        $this->upload($category)->assertCreated();
        $image = $category->images()->sole();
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
}
