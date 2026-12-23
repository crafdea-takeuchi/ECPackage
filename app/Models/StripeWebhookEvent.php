<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * 処理済みのStripe Webhookイベント。同じイベントを二度処理しないために記録する。
 */
class StripeWebhookEvent extends Model
{
    public $timestamps = false;

    protected $fillable = ['event_id', 'type', 'processed_at'];

    protected function casts(): array
    {
        return ['processed_at' => 'datetime'];
    }
}
