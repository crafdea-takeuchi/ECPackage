<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StripeSettingRequest;
use App\Models\OrderSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * StripeのAPIキー設定。キーは暗号化して保存し、画面には登録済みかどうかとモードだけを返す。
 */
class StripeSettingController extends Controller
{
    public function edit(): Response
    {
        $settings = OrderSetting::find(1);

        return Inertia::render('Admin/Settings/Stripe', [
            'publishableKey' => self::keyStatus($settings?->stripe_publishable_key),
            'secretKey' => self::keyStatus($settings?->stripe_secret_key),
            'webhookSecret' => ['registered' => $settings?->stripe_webhook_secret !== null, 'mode' => null],
            'webhookUrl' => route('stripe.webhook'),
            'updatedAt' => $settings?->stripe_keys_updated_at?->timezone('Asia/Tokyo')->format('Y-m-d H:i:s'),
            'saveUrl' => route('admin.settings.stripe.update', [], false),
            'deleteUrl' => route('admin.settings.stripe.destroy', [], false),
            'settingsUrl' => route('admin.settings.index', [], false),
        ]);
    }

    /**
     * 入力されたキーだけを上書きする。空欄のキーは登録済みのものを残す。
     */
    public function update(StripeSettingRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request): void {
            OrderSetting::current();
            $settings = OrderSetting::whereKey(1)->lockForUpdate()->firstOrFail();
            foreach (['stripe_publishable_key', 'stripe_secret_key', 'stripe_webhook_secret'] as $key) {
                if ($request->validated($key) !== null) {
                    $settings->{$key} = $request->validated($key);
                }
            }
            $settings->stripe_keys_updated_by = $request->user()->id;
            $settings->stripe_keys_updated_at = now();
            $settings->save();
        }, 3);

        return to_route('admin.settings.stripe.edit')->with('status', 'StripeのAPIキーを保存しました。');
    }

    public function destroy(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        DB::transaction(function () use ($request): void {
            $settings = OrderSetting::whereKey(1)->lockForUpdate()->first();
            if ($settings === null) {
                return;
            }
            $settings->stripe_publishable_key = null;
            $settings->stripe_secret_key = null;
            $settings->stripe_webhook_secret = null;
            $settings->stripe_keys_updated_by = $request->user()->id;
            $settings->stripe_keys_updated_at = now();
            $settings->save();
        }, 3);

        return to_route('admin.settings.stripe.edit')->with('status', 'StripeのAPIキーを削除しました。');
    }

    /**
     * @return array{registered: bool, mode: string|null}
     */
    public static function keyStatus(?string $key): array
    {
        return ['registered' => $key !== null, 'mode' => OrderSetting::stripeKeyMode($key)];
    }
}
