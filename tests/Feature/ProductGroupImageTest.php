<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductGroup;
use App\Models\ProductImage;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProductGroupImageTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function existingGroupWithImage(): ProductGroup
    {
        $disk = Storage::fake('product_images');
        $group = ProductGroup::factory()->create();
        $image = ProductImage::factory()->create(['product_id' => null, 'product_group_id' => $group->id]);
        $disk->put($image->path, 'existing image');
        $disk->put($image->thumbnail_path, 'existing thumbnail');

        return $group;
    }

    public function test_only_verified_admin_can_view_unpublished_group_images(): void
    {
        $group = $this->existingGroupWithImage();
        $url = $group->images()->first()->url;
        $this->actingAs(User::factory()->admin()->create())->get($url)->assertOk();
        $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
        $this->actingAs(User::factory()->admin()->unverified()->create())->get($url)->assertNotFound();
    }

    public function test_shop_group_and_variant_image_priorities_and_publication_windows(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 18)->setTime(0, 0));
        $group = $this->existingGroupWithImage();
        $groupImage = $group->images()->firstOrFail();
        $product = Product::factory()->create(['product_group_id' => $group->id, 'registration_status' => 'confirmed', 'publication_status' => 'public', 'default_sale_price' => 100]);
        $own = ProductImage::factory()->for($product)->create();
        $this->get(route('shop.index'))->assertInertia(fn (Assert $page) => $page->where('products.data.0.images.0.id', $groupImage->id));
        $this->get('/shop/'.$product->id)->assertInertia(fn (Assert $page) => $page->where('product.images.0.id', $own->id));
        $own->delete();
        $this->get('/shop/'.$product->id)->assertInertia(fn (Assert $page) => $page->where('product.images.0.id', $groupImage->id));
        $this->actingAs(User::factory()->create())->get($groupImage->url)->assertOk();
        $product->update(['publication_ends_at' => now()]);
        $this->get($groupImage->url)->assertNotFound();
    }
}
