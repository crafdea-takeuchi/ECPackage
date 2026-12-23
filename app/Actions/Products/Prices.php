<?php

namespace App\Actions\Products;

use App\Models\CustomerRank;
use App\Models\OrderSetting;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Prices
{
    /** Only apply to unsaved storefront projections. Never serialize the price tables. */
    public static function apply(Collection $products, ?User $user, bool $lock = false): void
    {
        if ($products->isEmpty()) {
            return;
        }
        $rank = null;
        if ($user?->role === 'customer' && OrderSetting::whereKey(1)->when($lock, fn ($q) => $q->sharedLock())->first()?->member_pricing_enabled) {
            $rankId = User::whereKey($user->id)->where('role', 'customer')->when($lock, fn ($q) => $q->sharedLock())->value('customer_rank_id');
            $rank = CustomerRank::active()->whereKey($rankId)->when($lock, fn ($q) => $q->sharedLock())->value('id');
        }
        $ids = [];
        $sets = [];
        foreach ($products as $p) {
            if ($p->sale_group_id && $p->kind === 'bundle') {
                $sets[] = $p->sale_group_id;
            } else {
                $ids[] = $p->source_product_id ?? $p->id;
            }
        }
        $targets = fn ($q) => $q->whereIn('product_id', $ids)->orWhereIn('sale_group_id', $sets);
        $key = fn ($row) => $row->sale_group_id ? 's'.$row->sale_group_id : 'p'.$row->product_id;
        $fixed = $rank ? DB::table('rank_prices')->where($targets)->where('customer_rank_id', $rank)->when($lock, fn ($q) => $q->sharedLock())->get()->keyBy($key) : collect();
        $now = now('UTC');
        $sales = DB::table('sale_price_rules')->where($targets)->where('starts_at', '<=', $now)->where('ends_at', '>', $now)
            ->where(fn ($q) => $q->whereNull('customer_rank_id')->when($rank, fn ($q) => $q->orWhere('customer_rank_id', $rank)))->when($lock, fn ($q) => $q->sharedLock())->get()->groupBy($key);
        foreach ($products as $p) {
            $k = $p->sale_group_id && $p->kind === 'bundle' ? 's'.$p->sale_group_id : 'p'.($p->source_product_id ?? $p->id);
            if ($p->default_sale_price !== null) {
                $price = (string) ($fixed->get($k)->price ?? $p->default_sale_price);
                foreach ($sales->get($k, []) as $sale) {
                    if (bccomp((string) $sale->sale_price, $price, 4) < 0) {
                        $price = (string) $sale->sale_price;
                    }
                }
                $p->default_sale_price = $price;
            }
            if ($p->relationLoaded('bundleComponents')) {
                foreach ($p->bundleComponents as $part) {
                    $part->componentProduct->setVisible(['id', 'sku', 'name', 'unit', 'images']);
                }
            }
        }
    }
}
