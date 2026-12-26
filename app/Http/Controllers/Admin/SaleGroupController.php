<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Products\DeleteCatalogItem;
use App\Actions\Products\PriceEditor;
use App\Actions\Products\ProductImageInput;
use App\Actions\Products\SyncProductImages;
use App\Actions\Products\VariationAttributes;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\SaleGroup;
use App\Models\TaxRate;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SaleGroupController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:200'],
            'type' => ['nullable', Rule::in(['set', 'variation'])],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
        ]);
        $joinProducts = fn ($items) => $items->join('products', 'products.id', '=', 'sale_group_items.product_id');
        $query = SaleGroup::query()->withCount('items')->with('images')
            ->withMin(['items as min_product_price' => $joinProducts], 'products.default_sale_price')
            ->withMax(['items as max_product_price' => $joinProducts], 'products.default_sale_price')
            ->withCasts(['min_product_price' => 'decimal:4', 'max_product_price' => 'decimal:4']);
        if (($filters['q'] ?? '') !== '') {
            $term = $filters['q'];
            $query->where(fn ($q) => $q->where('name', 'like', '%'.$term.'%')->orWhere('code', 'like', '%'.$term.'%'));
        }
        if ($filters['type'] ?? null) {
            $query->where('type', $filters['type']);
        }
        if ($filters['status'] ?? null) {
            $query->where('status', $filters['status']);
        }

        return Inertia::render('Admin/SaleGroups/Index', [
            'groups' => $query->orderBy('name')->orderBy('id')->paginate(20)->appends($filters),
            'filters' => $filters,
            'counts' => [
                'all' => SaleGroup::count(),
                'set' => SaleGroup::where('type', 'set')->count(),
                'variation' => SaleGroup::where('type', 'variation')->count(),
            ],
            'indexUrl' => route('admin.sale-groups.index', [], false),
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function edit(Request $request, SaleGroup $saleGroup, DeleteCatalogItem $delete): Response
    {
        $deleteBlockedReasons = $request->user()->isAdmin() ? $delete->blockedReasons($saleGroup) : [];

        return $this->form($saleGroup, $deleteBlockedReasons);
    }

    private const PRODUCT_COLUMNS = ['id', 'sku', 'name', 'unit_id', 'default_sale_price'];

    public function candidates(Request $request): LengthAwarePaginator
    {
        $request->validate(['q' => 'nullable|string|max:200', 'page' => 'sometimes|integer|min:1|max:1000000']);
        $term = $request->string('q')->trim()->toString();

        return Product::where('kind', 'single')->where('sale_stopped', false)->where('registration_status', 'confirmed')
            ->whereNotNull('default_sale_price')->with('unit:id,name,quantity_scale')
            ->when($term !== '', fn ($q) => $q->where(fn ($query) => $query->where('name', 'like', "%$term%")->orWhere('sku', 'like', "%$term%")))
            ->orderBy('name')->orderBy('id')->paginate(30, self::PRODUCT_COLUMNS)->withQueryString();
    }

    private function form(?SaleGroup $group, array $deleteBlockedReasons = []): Response
    {
        $group?->load(['items.assignedOptions', 'dimensions.options', 'images', 'entry']);

        return Inertia::render('Admin/SaleGroups/Form', [
            'deleteBlockedReasons' => $deleteBlockedReasons,
            'group' => $group ? [...$group->toArray(), 'attributes' => VariationAttributes::definitions($group),
                'items' => $group->items->map(fn ($item) => [...$item->toArray(), 'selections' => VariationAttributes::selections($group, $item)])] : null,
            'products' => $this->candidates(request()),
            'selectedProducts' => $group ? Product::whereKey($group->items->pluck('product_id'))->with('unit:id,name,quantity_scale')->get(self::PRODUCT_COLUMNS) : [],
            'taxRates' => TaxRate::where('status', 'active')->orWhere('id', $group?->tax_rate_id)->get(),
            'pricing' => $group?->type === 'variation' ? null : PriceEditor::form($group),
        ]);
    }

    public function destroy(Request $request, SaleGroup $saleGroup, DeleteCatalogItem $delete): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $request->validate(['lock_version' => ['required', 'integer', 'min:0']]);

        $delete->handle($saleGroup, $request->integer('lock_version'));

        return to_route('admin.sale-groups.index')->with('status', '販売形態を削除しました。');
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, null);
    }

    public function update(Request $request, SaleGroup $saleGroup): RedirectResponse
    {
        return $this->save($request, $saleGroup);
    }

    private function generateSetCode(): string
    {
        do {
            $code = 'SET-'.Str::ulid();
        } while (SaleGroup::where('code', $code)->exists() || Product::where('sku', $code)->exists());

        return $code;
    }

    private function save(Request $request, ?SaleGroup $existing): RedirectResponse
    {
        if ($request->has('payload')) {
            $request->validate(['payload' => 'required|string|json']);
            $payload = json_decode($request->input('payload'), true);
            if (! is_array($payload)) {
                abort(422);
            }
            array_walk_recursive($payload, static function (&$v) {
                if (is_string($v)) {
                    $v = trim($v);
                    if ($v === '') {
                        $v = null;
                    }
                }
            });
            unset($payload['images'], $payload['images_present']);
            $request->merge($payload);
        }
        if (is_string($request->input('code'))) {
            $request->merge(['code' => strtoupper($request->input('code'))]);
        }
        $set = $request->input('type') === 'set';
        $data = $request->validate([
            'type' => ['required', Rule::in($existing ? [$existing->type] : ['set', 'variation'])],
            'name' => 'required|string|max:200', 'description' => 'nullable|string|max:5000',
            'status' => 'required|in:active,inactive',
            'code' => ['nullable', 'string', 'max:50', 'regex:/^[a-zA-Z0-9_-]+$/', Rule::unique('sale_groups')->ignore($existing), Rule::unique('products', 'sku')->ignore($existing?->legacy_product_id)],
            'regular_price' => ['nullable', $set ? 'required' : 'prohibited', PriceEditor::MONEY],
            'tax_rate_id' => ['nullable', $set ? 'sometimes' : 'prohibited', 'integer', Rule::exists('tax_rates', 'id')->where(fn ($q) => $q->where('status', 'active')->orWhere('id', $existing?->tax_rate_id))],
            'shortage_policy' => 'sometimes|in:reject,backorder', 'lock_version' => [$existing ? 'required' : 'nullable', 'integer'],
            'attributes' => [$set ? 'prohibited' : 'sometimes', 'array', 'list', 'max:20'],
            'attributes.*' => 'array:id,name,options', 'attributes.*.id' => 'sometimes|integer|distinct', 'attributes.*.name' => 'required|string|max:80|distinct',
            'attributes.*.options' => 'required|array|list', 'attributes.*.options.*' => 'required|string|max:255',
            'items' => ['required', 'array', 'list', $set ? 'min:1' : 'min:2'],
            'items.*' => 'array:product_id,quantity,selections', 'items.*.product_id' => 'required|integer|distinct',
            'items.*.quantity' => [$set ? 'required' : 'nullable', 'regex:/^\d{1,15}(\.\d{1,4})?$/D', 'numeric', 'gt:0'],
            'items.*.selections' => 'nullable|array|list', 'items.*.selections.*' => 'nullable|string|max:255',
            'pricing' => [$set ? 'sometimes' : 'prohibited', 'array'],
            'confirm_impact' => 'sometimes|boolean',
            ...ProductImageInput::rules('sale_group_id', $existing?->id, 1),
        ], ['items.min' => 'バリエーションには2商品以上必要です。1商品の場合は単品掲載に切り替えてください。', 'items.*.product_id.distinct' => '同じ商品は重複して登録できません。', 'regular_price.regex' => 'セットの通常価格は0以上、15桁以内の整数（円）で入力してください。']);
        $images = $request->boolean('images_present') ? ($data['images'] ?? []) : null;
        $group = app(SyncProductImages::class)->handle($images, fn ($sync) => DB::transaction(function () use ($data, $set, $existing, $images, $sync) {
            $group = $existing ? SaleGroup::lockForUpdate()->findOrFail($existing->id) : new SaleGroup;
            if ($existing && $group->lock_version != (int) $data['lock_version']) {
                throw ValidationException::withMessages(['lock_version' => '別の画面で更新されました。再読み込みしてください。']);
            }
            $attributes = $data['attributes'] ?? [];
            $items = $data['items'];
            $products = Product::whereKey(array_column($items, 'product_id'))->where('kind', 'single')->where('registration_status', 'confirmed')->where('sale_stopped', false)->whereNotNull('default_sale_price')->with('unit')->orderBy('id')->sharedLock()->get()->keyBy('id');
            if ($products->count() !== count($items)) {
                throw ValidationException::withMessages(['items' => '本登録済みの単体商品を選択してください。']);
            }
            $old = $existing && ! $set ? VariationAttributes::definitions($group) : [];
            foreach ($attributes as $attr) {
                $prior = collect($old)->first(fn ($a) => isset($attr['id']) ? $a['id'] === (int) $attr['id'] : $a['name'] === $attr['name']);
                foreach (array_diff($attr['options'], $prior['options'] ?? []) as $label) {
                    if (mb_strlen($label) > 100) {
                        throw ValidationException::withMessages(['attributes' => '新しい候補は100文字以内で入力してください。']);
                    }
                }
                if (count(array_unique($attr['options'])) !== count($attr['options'])) {
                    throw ValidationException::withMessages(['attributes' => '同じ項目内で候補が重複しています。']);
                }
            }
            $previous = collect($old)->map(fn ($a) => ['name' => $a['name'], 'options' => $a['options']])->all();
            $current = collect($attributes)->map(fn ($a) => ['name' => $a['name'], 'options' => $a['options']])->all();
            if ($existing && ($previous !== $current || ($group->status === 'active' && $data['status'] === 'inactive')) && ! ($data['confirm_impact'] ?? false)) {
                throw ValidationException::withMessages(['attributes' => '所属商品と掲載への影響を確認してください。']);
            }
            if ($existing && ! $set) {
                $group->load('items.assignedOptions');
                if ($old && ! $attributes) {
                    throw ValidationException::withMessages(['attributes' => '選択項目をすべて削除すると商品を区別できません。']);
                }
                foreach ($old as $index => $attr) {
                    $new = collect($attributes)->first(fn ($a) => isset($a['id']) ? (int) $a['id'] === $attr['id'] : $a['name'] === $attr['name']);
                    if (! $new) {
                        continue;
                    }
                    $removed = array_diff($attr['options'], $new['options']);
                    if ($removed && $group->items->contains(fn ($row) => in_array(VariationAttributes::selections($group, $row)[$index] ?? null, $removed, true))) {
                        throw ValidationException::withMessages(['attributes' => '使用中の候補は削除できません。先に所属商品の割り当てを変更してください。']);
                    }
                }
            }
            $rows = [];
            $seen = [];
            foreach ($items as $i => $item) {
                $product = $products[$item['product_id']];
                $qty = $set ? $item['quantity'] : 1;
                if (bccomp((string) $qty, bcadd((string) $qty, '0', $product->unit->quantity_scale), 4) !== 0) {
                    throw ValidationException::withMessages(['items' => $product->name.'の数量の小数桁を確認してください。']);
                }
                $values = $item['selections'] ?? [];
                if (count($values) > count($attributes)) {
                    throw ValidationException::withMessages(['items' => '削除済みの項目が含まれています。']);
                }
                $values = array_pad($values, count($attributes), null);
                foreach ($values as $j => $value) {
                    if ($value !== null && ! in_array($value, $attributes[$j]['options'], true)) {
                        throw ValidationException::withMessages(['items' => $product->name.'に割り当てた候補を選び直してください。']);
                    }
                }
                if ($attributes && ! in_array(null, $values, true)) {
                    $key = json_encode($values);
                    if (isset($seen[$key])) {
                        throw ValidationException::withMessages(['items' => '同じ組み合わせの商品があります。項目と候補を確認してください。']);
                    }
                    $seen[$key] = true;
                }
                $rows[] = ['product_id' => $product->id, 'selections' => $values, 'sort_order' => $i, 'quantity' => $qty];
            }
            $previousCode = $group->code;
            $group->fill(collect($data)->only(['name', 'type', 'status', 'code', 'description'])->all());
            if ($set && $group->code === null) {
                $group->code = $previousCode ?? $this->generateSetCode();
            }
            $group->tax_rate_id = $set ? ($data['tax_rate_id'] ?? null) : null;
            $group->regular_price = $set ? $data['regular_price'] : null;
            $group->shortage_policy = $set ? ($data['shortage_policy'] ?? 'reject') : 'reject';
            $group->lock_version = ($group->lock_version ?? 0) + 1;
            $group->save();
            $entry = $group->entry()->firstOrCreate();
            if ($group->status === 'inactive' && $entry->is_visible) {
                $entry->is_visible = false;
                $entry->lock_version++;
                $entry->save();
            }
            $group->items()->update(['excluded' => true]);
            foreach ($rows as $row) {
                unset($row['selections']);
                DB::table('sale_group_items')->updateOrInsert(['sale_group_id' => $group->id, 'product_id' => $row['product_id']], [...$row, 'excluded' => false]);
            }

            if (! $set) {
                VariationAttributes::sync($group, $attributes, array_column($rows, 'selections', 'product_id'));
            }
            $sync->sync($group, $images);
            if ($set) {
                PriceEditor::save($group, $data['pricing'] ?? null);
            }

            return $group;
        }, 3));

        return to_route('admin.sale-groups.edit', $group)->with('status', '販売形態を保存しました。掲載管理で公開状態をご確認ください。');
    }
}
