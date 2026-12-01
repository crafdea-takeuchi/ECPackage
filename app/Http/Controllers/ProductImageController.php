<?php

namespace App\Http\Controllers;

use App\Actions\Products\ProductSchedule;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductImageController extends Controller
{
    public function show(Request $request, ProductImage $productImage, string $variant): StreamedResponse
    {
        $product = $productImage->product;
        $admin = $request->user()?->canAccessAdmin() && $request->user()->hasVerifiedEmail();
        $public = $product
            ? ProductSchedule::visible($product, false)
            : ($productImage->group
                ? $productImage->group->products()->publiclyVisible()->exists()
                : ($productImage->category ? $this->categoryIsPublic($productImage->category) : false));
        abort_unless($admin || $public, 404);
        $disk = Storage::disk($productImage->disk);
        $path = $variant === 'thumbnail' ? $productImage->thumbnail_path : $productImage->path;
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, null, [
            'Content-Type' => $productImage->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function categoryIsPublic(Category $category): bool
    {
        $nodes = Category::query()->get(['id', 'name', 'parent_id', 'sort_order', 'status']);
        $option = collect(Category::treeOptions($nodes))->firstWhere('id', $category->id);
        if (! ($option['effective_active'] ?? false)) {
            return false;
        }
        $ids = Category::subtreeIds($category->id, $nodes);

        return Product::query()->publiclyVisible()
            ->whereHas('categories', fn ($query) => $query->whereIn('categories.id', $ids))
            ->exists();
    }
}
