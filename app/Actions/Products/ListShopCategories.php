<?php

namespace App\Actions\Products;

use App\Models\CatalogEntry;
use App\Models\Category;
use App\Models\Product;

class ListShopCategories
{
    /** @return list<array<string, mixed>> */
    public function options(?array $tree = null): array
    {
        $result = [];
        $visit = function (array $categories) use (&$visit, &$result): void {
            foreach ($categories as $category) {
                $children = $category['children'];
                unset($category['children']);
                $result[] = $category;
                $visit($children);
            }
        };
        $visit($tree ?? $this->handle());

        return $result;
    }

    /** @return list<array<string, mixed>> */
    public function handle(): array
    {
        $nodes = Category::query()->with('images')->get();
        $options = collect(Category::treeOptions($nodes))
            ->where('effective_active', true)
            ->values();

        $productsByCategory = [];
        Product::query()->publiclyVisible()
            ->with('categories:id')
            ->get(['products.id'])
            ->each(function (Product $product) use (&$productsByCategory): void {
                foreach ($product->categories as $category) {
                    $productsByCategory[$category->id][] = $product->id;
                }
            });

        CatalogEntry::visibleGroups()->with('categories:id')->get()->each(function ($entry) use (&$productsByCategory) {
            foreach ($entry->categories as $category) {
                $productsByCategory[$category->id][] = 'g'.$entry->sale_group_id;
            }
        });
        $visible = $options->map(function (array $option) use ($nodes, $productsByCategory): array {
            $productIds = collect(Category::subtreeIds($option['id'], $nodes))
                ->flatMap(fn (int $id): array => $productsByCategory[$id] ?? [])
                ->unique()
                ->values();

            return [
                'id' => $option['id'],
                'name' => $option['name'],
                'path' => $option['path'],
                'parent_id' => $option['parent_id'],
                'image' => $option['image'],
                'product_count' => $productIds->count(),
                'shop_url' => route('shop.index', ['category_id' => $option['id']], false),
            ];
        })->values();

        $children = $visible->groupBy(fn (array $category): int => $category['parent_id'] ?? 0);
        $build = function (int $parentId) use (&$build, $children): array {
            return $children->get($parentId, collect())
                ->map(fn (array $category): array => [
                    ...$category,
                    'children' => $build($category['id']),
                ])
                ->values()
                ->all();
        };

        return $build(0);
    }
}
