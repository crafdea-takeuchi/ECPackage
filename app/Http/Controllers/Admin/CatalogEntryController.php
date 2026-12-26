<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Products\ProductSchedule;
use App\Http\Controllers\Controller;
use App\Models\CatalogEntry;
use App\Models\Category;
use App\Models\Product;
use App\Models\SaleGroup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CatalogEntryController extends Controller
{
    public function index(Request $request): Response
    {
        $q = $request->string('q')->trim()->toString();
        $entries = CatalogEntry::with(['product:id,name,sku,registration_status,product_group_id', 'saleGroup:id,name,type,legacy_live', 'categories:id,name'])
            ->when($q !== '', fn ($query) => $query->where(fn ($s) => $s->where('display_name', 'like', "%$q%")->orWhereHas('product', fn ($p) => $p->where('name', 'like', "%$q%")->orWhere('sku', 'like', "%$q%"))->orWhereHas('saleGroup', fn ($g) => $g->where('name', 'like', "%$q%")->orWhere('code', 'like', "%$q%"))))
            ->orderByRaw('display_order IS NULL')->orderBy('display_order')->orderByDesc('id')->paginate(30)->withQueryString()
            ->through(fn ($e) => [...$e->toArray(), ...ProductSchedule::formValues($e)]);

        return Inertia::render('Admin/CatalogEntries', ['entries' => $entries, 'categories' => Category::treeOptions(), 'q' => $q, 'periods' => ProductSchedule::PUBLICATION_FIELDS]);
    }

    public function update(Request $request, CatalogEntry $catalogEntry): RedirectResponse
    {
        $data = $request->validate(['display_name' => 'nullable|string|max:200', 'display_order' => 'nullable|integer|min:1|max:999999', 'is_visible' => 'required|boolean', 'lock_version' => 'required|integer', 'category_ids' => 'present|array', 'category_ids.*' => 'integer|distinct|exists:categories,id', 'confirm_switch' => 'sometimes|boolean', ...array_fill_keys(array_keys(ProductSchedule::PUBLICATION_FIELDS), 'nullable|string|max:19')]);
        if ($errors = ProductSchedule::errors($data)) {
            throw ValidationException::withMessages($errors);
        }
        DB::transaction(function () use ($data, $catalogEntry) {
            $entry = CatalogEntry::lockForUpdate()->findOrFail($catalogEntry->id);
            if ($entry->lock_version != $data['lock_version']) {
                throw ValidationException::withMessages(['lock_version' => '別の画面で更新されました。再読み込みしてください。']);
            }
            $visible = (bool) $data['is_visible'];
            $dates = ProductSchedule::storageValues($data);
            $dates['sale_starts_at'] = null;
            $dates['sale_ends_at'] = null;
            $ids = $data['category_ids'];
            $allowed = collect(Category::treeOptions())->where('effective_active', true)->pluck('id')->merge($entry->categories->pluck('id'));
            if (array_diff($ids, $allowed->all())) {
                throw ValidationException::withMessages(['category_ids' => '無効な分類は追加できません。']);
            }
            if ($entry->product_id) {
                $product = Product::lockForUpdate()->findOrFail($entry->product_id);
                if ($visible && ($product->sale_stopped || $product->registration_status !== 'confirmed' || $product->default_sale_price === null)) {
                    throw ValidationException::withMessages(['is_visible' => '単体商品の本登録が必要です。']);
                }
                if ($product->product_group_id && ! SaleGroup::where('legacy_group_id', $product->product_group_id)->where('legacy_live', false)->exists()) {
                    throw ValidationException::withMessages(['is_visible' => '先に旧基本商品の掲載を販売形態に切り替えてください。']);
                }
                $product->fill([...$dates, 'publication_status' => $visible ? 'public' : 'private', 'display_order' => $data['display_order'] ?? null]);
                $product->lock_version++;
                $product->saveQuietly();
                $product->categories()->sync($ids);
            } elseif ($visible || ($data['confirm_switch'] ?? false)) {
                $group = SaleGroup::with('items.product')->lockForUpdate()->findOrFail($entry->sale_group_id);
                if ($visible && ($group->status !== 'active' || $group->items->count() < ($group->type === 'set' ? 1 : 2) || ($group->type === 'set' && $group->regular_price === null) || $group->items->contains(fn ($i) => $i->product->sale_stopped || $i->product->registration_status !== 'confirmed' || $i->product->kind !== 'single' || $i->product->default_sale_price === null))) {
                    throw ValidationException::withMessages(['is_visible' => '有効な販売形態・構成商品・価格を確認してください。']);
                }
                if ($group->legacy_live) {
                    if (! ($data['confirm_switch'] ?? false)) {
                        throw ValidationException::withMessages(['is_visible' => '旧掲載からの切り替えを確認してください。']);
                    }
                    $group->legacy_live = false;
                    $group->lock_version++;
                    $group->save();
                }
            }
            $entry->fill([...$dates, 'display_name' => $data['display_name'] ?? null, 'display_order' => $data['display_order'] ?? null, 'is_visible' => $visible]);
            $entry->lock_version++;
            $entry->save();
            $entry->categories()->sync($ids);
        }, 3);

        return back()->with('status', '掲載設定を保存しました。');
    }
}
