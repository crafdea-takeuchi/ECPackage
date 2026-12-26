<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CustomerRank;
use App\Models\OrderSetting;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class MemberPricingController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/MemberPricing', ['settings' => OrderSetting::current()->only('member_pricing_enabled', 'default_customer_rank_id'), 'ranks' => CustomerRank::orderBy('sort_order')->orderBy('id')->get()]);
    }

    public function save(Request $request, ?CustomerRank $rank = null): RedirectResponse
    {
        $data = $request->validate(['name' => 'required|string|max:100', 'sort_order' => 'required|integer|min:0|max:999999', 'status' => 'required|in:active,inactive'], [], ['name' => '名称', 'sort_order' => '表示順', 'status' => '状態']);
        DB::transaction(function () use ($data, $rank) {
            $settings = OrderSetting::lockForUpdate()->findOrFail(1);
            $current = $rank ? CustomerRank::lockForUpdate()->findOrFail($rank->id) : new CustomerRank;
            if ($rank && $data['status'] === 'inactive' && ($settings->default_customer_rank_id === $rank->id || User::where('customer_rank_id', $rank->id)->exists())) {
                throw ValidationException::withMessages(['status' => '初期ランクまたは所属中のお客様がいるランクは無効化できません。']);
            }
            $current->fill($data)->save();
        }, 3);

        return back()->with('status', 'ランクを保存しました。');
    }

    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate(['member_pricing_enabled' => 'required|boolean', 'default_customer_rank_id' => 'nullable|required_if:member_pricing_enabled,true,1|integer'], [
            'default_customer_rank_id.required_if' => '有効なランクを追加し、初期ランクを選択してください。',
        ]);
        DB::transaction(function () use ($data) {
            $settings = OrderSetting::lockForUpdate()->findOrFail(1);
            $id = $data['default_customer_rank_id'] ?? null;
            if (($id || $settings->default_customer_rank_id || $data['member_pricing_enabled']) && ! CustomerRank::active()->whereKey($id)->sharedLock()->first()) {
                throw ValidationException::withMessages(['default_customer_rank_id' => '有効な初期ランクを選択してください。']);
            }
            $settings->member_pricing_enabled = $data['member_pricing_enabled'];
            $settings->default_customer_rank_id = $id;
            $settings->save();
            if ($id) {
                User::where('role', 'customer')->whereNull('customer_rank_id')->update(['customer_rank_id' => $id]);
            }
        }, 3);

        return back()->with('status', '会員・ランク別価格の設定を保存しました。');
    }

    public function assign(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->role === 'customer', 403);
        $id = $request->validate(['customer_rank_id' => 'required|integer'])['customer_rank_id'];
        DB::transaction(function () use ($user, $id) {
            $rank = CustomerRank::active()->whereKey($id)->sharedLock()->first();
            if (! $rank) {
                throw ValidationException::withMessages(['user' => '有効なランクを選択してください。']);
            }
            $user->customer_rank_id = $rank->id;
            $user->save();
        }, 3);

        return back()->with('status', 'ランクを変更しました。');
    }
}
