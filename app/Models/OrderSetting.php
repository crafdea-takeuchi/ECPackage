<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderSetting extends Model
{
    protected $fillable = ['cancellable_statuses', 'system_name', 'google_analytics_id'];

    protected $hidden = ['default_customer_rank_id', 'member_pricing_enabled', 'bank_transfer', 'bank_transfer_updated_by', 'bank_transfer_updated_at', 'stripe_publishable_key', 'stripe_secret_key', 'stripe_webhook_secret', 'stripe_keys_updated_by', 'stripe_keys_updated_at'];

    protected function casts(): array
    {
        return ['member_pricing_enabled' => 'boolean', 'cancellable_statuses' => 'array', 'bank_transfer' => 'encrypted:array', 'bank_transfer_updated_at' => 'datetime', 'cash_on_delivery_fee' => 'decimal:4', 'shipping_zone_fees' => 'array', 'free_shipping_thresholds' => 'array', 'stripe_publishable_key' => 'encrypted', 'stripe_secret_key' => 'encrypted', 'stripe_webhook_secret' => 'encrypted', 'stripe_keys_updated_at' => 'datetime'];
    }

    /**
     * 登録済みキーのモード（test / live）。キーそのものは画面へ出さず、モードだけを表示に使う。
     */
    public static function stripeKeyMode(?string $key): ?string
    {
        return $key !== null && preg_match('/^[a-z]{2}_(test|live)_/', $key, $matches) === 1 ? $matches[1] : null;
    }

    /**
     * クレジットカード決済を受け付けられるか。シークレットキーとWebhook署名シークレットの両方が必要。
     */
    public function acceptsCardPayments(): bool
    {
        return $this->stripe_secret_key !== null && $this->stripe_webhook_secret !== null;
    }

    public static function current(): self
    {
        return static::unguarded(fn (): self => static::firstOrCreate(['id' => 1], ['cancellable_statuses' => ['draft', 'confirmed', 'preparing']]));
    }
}
