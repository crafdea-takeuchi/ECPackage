<?php

namespace App\Http\Requests;

use App\Models\OrderSetting;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StripeSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];
        foreach (['stripe_publishable_key', 'stripe_secret_key', 'stripe_webhook_secret'] as $key) {
            if (is_string($this->input($key))) {
                $normalized[$key] = trim($this->input($key)) ?: null;
            }
        }
        $this->merge($normalized);
    }

    /**
     * 空欄の項目は登録済みのキーをそのまま残す。
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'stripe_publishable_key' => ['nullable', 'string', 'max:255', 'regex:/^pk_(test|live)_[A-Za-z0-9]{10,}$/'],
            'stripe_secret_key' => ['nullable', 'string', 'max:255', 'regex:/^(sk|rk)_(test|live)_[A-Za-z0-9]{10,}$/'],
            'stripe_webhook_secret' => ['nullable', 'string', 'max:255', 'regex:/^whsec_[A-Za-z0-9]{10,}$/'],
        ];
    }

    /**
     * 公開可能キーとシークレットキーのモード（テスト／本番）がそろっているかを、登録済みのキーも含めて確認する。
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $settings = OrderSetting::find(1);
            $publishable = $this->validated('stripe_publishable_key') ?? $settings?->stripe_publishable_key;
            $secret = $this->validated('stripe_secret_key') ?? $settings?->stripe_secret_key;
            $webhookSecret = $this->validated('stripe_webhook_secret') ?? $settings?->stripe_webhook_secret;
            if ($publishable === null && $secret === null && $webhookSecret === null) {
                $validator->errors()->add('stripe_secret_key', 'APIキーを入力してください。');

                return;
            }
            $publishableMode = OrderSetting::stripeKeyMode($publishable);
            $secretMode = OrderSetting::stripeKeyMode($secret);
            if ($publishableMode !== null && $secretMode !== null && $publishableMode !== $secretMode) {
                $validator->errors()->add('stripe_secret_key', '公開可能キーとシークレットキーは、同じモード（テストまたは本番）のものを登録してください。');
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'stripe_publishable_key.string' => '公開可能キーは「pk_test_」または「pk_live_」から始まる形式で入力してください。',
            'stripe_publishable_key.max' => '公開可能キーは255文字以内で入力してください。',
            'stripe_publishable_key.regex' => '公開可能キーは「pk_test_」または「pk_live_」から始まる形式で入力してください。',
            'stripe_secret_key.string' => 'シークレットキーは「sk_test_」「sk_live_」（制限付きキーは「rk_」）から始まる形式で入力してください。',
            'stripe_secret_key.max' => 'シークレットキーは255文字以内で入力してください。',
            'stripe_secret_key.regex' => 'シークレットキーは「sk_test_」「sk_live_」（制限付きキーは「rk_」）から始まる形式で入力してください。',
            'stripe_webhook_secret.string' => 'Webhook署名シークレットは「whsec_」から始まる形式で入力してください。',
            'stripe_webhook_secret.max' => 'Webhook署名シークレットは255文字以内で入力してください。',
            'stripe_webhook_secret.regex' => 'Webhook署名シークレットは「whsec_」から始まる形式で入力してください。',
        ];
    }
}
