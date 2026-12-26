<?php

namespace App\Http\Controllers;

use App\Actions\Products\ProductSchedule;
use App\Models\CatalogEntry;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\SaleGroup;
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
        if (! $admin) {
            if ($product && $public) {
                $public = ! SaleGroup::where('legacy_live', false)->where(fn ($q) => $q->where('legacy_product_id', $product->id)->when($product->product_group_id, fn ($q) => $q->orWhere('legacy_group_id', $product->product_group_id)))->exists() || $product->catalogEntry?->is_visible;
            }
            if (! $public) {
                $public = CatalogEntry::visibleGroups()->whereHas('saleGroup', function ($q) use ($productImage, $product) {
                    if ($productImage->sale_group_id) {
                        $q->whereKey($productImage->sale_group_id);
                    } elseif ($product) {
                        $q->where('legacy_product_id', $product->id)->orWhereHas('items', fn ($i) => $i->where('product_id', $product->id));
                    } elseif ($productImage->product_group_id) {
                        $q->where('legacy_group_id', $productImage->product_group_id);
                    } else {
                        $q->whereRaw('1=0');
                    }
                })->exists();
            }
        }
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

        return CatalogEntry::visibleGroups()->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $ids))->exists() || Product::query()->publiclyVisible()
            ->whereHas('categories', fn ($query) => $query->whereIn('categories.id', $ids))
            ->exists();
    }
}
