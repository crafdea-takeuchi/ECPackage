<?php

namespace App\Actions\Products;

use App\Models\CustomerRank;
use App\Models\OrderSetting;
use App\Models\Product;
use App\Models\SaleGroup;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class PriceEditor
{
    public const MONEY = 'regex:/^\d{1,15}$/D';

    public static function form(Product|SaleGroup|null $owner): array
    {
        $enabled = OrderSetting::find(1)?->member_pricing_enabled;
        $ranks = $enabled ? CustomerRank::active()->get(['id', 'name', 'code']) : collect();
        $prices = collect();
        $sales = collect();
        if ($owner) {
            $where = self::target($owner);
            $prices = DB::table('rank_prices')->where($where)->whereIn('customer_rank_id', $ranks->pluck('id'))->pluck('price', 'customer_rank_id');
            $sales = DB::table('sale_price_rules')->where($where)->where(fn ($q) => $q->whereNull('customer_rank_id')->orWhereIn('customer_rank_id', $ranks->pluck('id')))->orderBy('starts_at')->get();
        }
        $format = fn ($date) => CarbonImmutable::parse($date, 'UTC')->setTimezone('Asia/Tokyo')->format('Y-m-d\TH:i:s');
        $inputPrice = fn ($value) => $value === null ? null : preg_replace('/\.0+$/', '', (string) $value);

        return ['ranks' => $ranks, 'values' => [
            'prices' => $ranks->map(fn ($r) => ['rank' => $r->id, 'price' => $inputPrice($prices->get($r->id))])->all(),
            'sales' => $sales->map(fn ($s) => ['rank' => $s->customer_rank_id, 'price' => $inputPrice($s->sale_price), 'start' => $format($s->starts_at), 'end' => $format($s->ends_at)])->all(),
        ]];
    }

    private static function target(Product|SaleGroup $owner): array
    {
        return $owner instanceof Product ? ['product_id' => $owner->id] : ['sale_group_id' => $owner->id];
    }

    /** Called while the product or set is locked. Hidden ranks are never replaced. */
    public static function save(Product|SaleGroup $owner, ?array $input): void
    {
        if ($input === null) {
            return;
        }
        $data = Validator::make($input, [
            'prices' => 'present|array|list', 'prices.*' => 'array:rank,price', 'prices.*.rank' => 'required|integer|distinct', 'prices.*.price' => ['nullable', self::MONEY],
            'sales' => 'present|array|list', 'sales.*' => 'array:rank,price,start,end', 'sales.*.rank' => 'nullable|integer',
            'sales.*.price' => ['required', self::MONEY], 'sales.*.start' => 'required|string', 'sales.*.end' => 'required|string',
        ], [
            'prices.*.price.regex' => 'ランク別価格は0以上、15桁以内の整数（円）で入力してください。',
            'sales.*.price.regex' => 'セール価格は0以上、15桁以内の整数（円）で入力してください。',
            'sales.*.price.required' => 'セール価格を入力してください。',
            'sales.*.start.required' => '開始日時を入力してください。',
            'sales.*.end.required' => '終了日時を入力してください。',
        ])->validate();
        $where = self::target($owner);
        $ranks = array_map('intval', array_column($data['prices'], 'rank'));
        $active = OrderSetting::whereKey(1)->sharedLock()->first()?->member_pricing_enabled ? CustomerRank::active()->whereKey($ranks)->sharedLock()->pluck('id')->all() : [];
        if (array_diff($ranks, $active)) {
            throw ValidationException::withMessages(['pricing' => 'ランク設定が変わりました。再読み込みしてください。']);
        }
        $now = now();
        $rows = [];
        $windows = [];
        foreach ($data['sales'] as $sale) {
            $rank = $sale['rank'] ?? null;
            if ($rank !== null && ! in_array((int) $rank, $active, true)) {
                throw ValidationException::withMessages(['pricing' => '有効な対象ランクを選択してください。']);
            }
            $start = ProductSchedule::parse($sale['start']);
            $end = ProductSchedule::parse($sale['end']);
            if (! $start || ! $end || $start >= $end) {
                throw ValidationException::withMessages(['pricing' => 'セールの開始・終了日時を確認してください。']);
            }
            $windows[(int) $rank][] = [$start, $end];
            $rows[] = [...$where, 'customer_rank_id' => $rank, 'sale_price' => $sale['price'], 'starts_at' => $start->utc(), 'ends_at' => $end->utc(), 'created_at' => $now, 'updated_at' => $now];
        }
        foreach ($windows as $periods) {
            sort($periods);
            $last = null;
            foreach ($periods as [$start, $end]) {
                if ($last && $start < $last) {
                    throw ValidationException::withMessages(['pricing' => '同じ対象のセール期間が重複しています。']);
                }
                $last = $end;
            }
        }
        DB::table('sale_price_rules')->where($where)->where(fn ($q) => $q->whereNull('customer_rank_id')->orWhereIn('customer_rank_id', $active))->delete();
        DB::table('sale_price_rules')->insert($rows);
        DB::table('rank_prices')->where($where)->whereIn('customer_rank_id', $active)->delete();
        $prices = [];
        foreach ($data['prices'] as $price) {
            if (isset($price['price'])) {
                $prices[] = [...$where, 'customer_rank_id' => $price['rank'], 'price' => $price['price'], 'created_at' => $now, 'updated_at' => $now];
            }
        }
        DB::table('rank_prices')->insert($prices);
    }
}
