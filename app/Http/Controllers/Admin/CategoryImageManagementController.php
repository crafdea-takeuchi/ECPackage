<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Products\StoreProductImageFile;
use App\Http\Controllers\Controller;
use App\Http\Requests\ProductImageFileRequest;
use App\Models\Category;
use App\Models\ProductImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class CategoryImageManagementController extends Controller
{
    private const LIMIT_MESSAGE = '商品分類のアイコンは1枚だけ登録できます。';

    public function __construct(private StoreProductImageFile $files) {}

    public function store(ProductImageFileRequest $request, Category $category): JsonResponse
    {
        if ($category->images()->exists()) {
            throw ValidationException::withMessages(['file' => self::LIMIT_MESSAGE]);
        }
        $prepared = $this->files->handle($request->file('file'), 'file');

        try {
            $image = DB::transaction(function () use ($category, $prepared): ProductImage {
                $locked = $this->lock($category);
                if ($locked->images()->exists()) {
                    throw ValidationException::withMessages(['file' => self::LIMIT_MESSAGE]);
                }

                return $locked->images()->create([...$prepared, 'sort_order' => 0]);
            }, 3);
        } catch (Throwable $exception) {
            $this->files->delete($prepared['disk'], $prepared['path'], $prepared['thumbnail_path']);
            throw $exception;
        }

        return response()->json(['image' => $image->fresh()], 201);
    }

    public function replace(ProductImageFileRequest $request, Category $category, ProductImage $image): JsonResponse
    {
        $prepared = $this->files->handle($request->file('file'), 'file');

        try {
            [$old, $current] = DB::transaction(function () use ($category, $image, $prepared): array {
                $this->lock($category);
                $current = ProductImage::whereKey($image->id)->where('category_id', $category->id)->lockForUpdate()->firstOrFail();
                $old = [$current->disk, $current->path, $current->thumbnail_path];
                $current->fill($prepared)->save();

                return [$old, $current];
            }, 3);
        } catch (Throwable $exception) {
            $this->files->delete($prepared['disk'], $prepared['path'], $prepared['thumbnail_path']);
            throw $exception;
        }

        $this->files->delete(...$old);

        return response()->json(['image' => $current->fresh()]);
    }

    public function update(Request $request, Category $category, ProductImage $image): JsonResponse
    {
        $data = $request->validate(
            ['alt_text' => ['nullable', 'string', 'max:200']],
            ['alt_text.string' => '画像の説明は文字で入力してください。', 'alt_text.max' => '画像の説明は200文字以内で入力してください。'],
        );

        $current = DB::transaction(function () use ($category, $image, $data): ProductImage {
            $this->lock($category);
            $current = ProductImage::whereKey($image->id)->where('category_id', $category->id)->lockForUpdate()->firstOrFail();
            $current->update(['alt_text' => $data['alt_text'] ?? null]);

            return $current;
        }, 3);

        return response()->json(['image' => $current->fresh()]);
    }

    public function destroy(Category $category, ProductImage $image): Response
    {
        $deleted = DB::transaction(function () use ($category, $image): ?array {
            $this->lock($category);
            $current = ProductImage::whereKey($image->id)->where('category_id', $category->id)->lockForUpdate()->first();
            if ($current === null) {
                return null;
            }
            $current->delete();

            return [$current->disk, $current->path, $current->thumbnail_path];
        }, 3);

        if ($deleted !== null) {
            $this->files->delete(...$deleted);
        }

        return response()->noContent();
    }

    private function lock(Category $category): Category
    {
        return Category::whereKey($category->id)->lockForUpdate()->firstOrFail();
    }
}
