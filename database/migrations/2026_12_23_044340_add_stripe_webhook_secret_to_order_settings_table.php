<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Webhookの署名シークレットもAPIキーと同じく暗号化して保存する。
     */
    public function up(): void
    {
        Schema::table('order_settings', function (Blueprint $table): void {
            $table->text('stripe_webhook_secret')->nullable()->after('stripe_secret_key');
        });
    }

    public function down(): void
    {
        Schema::table('order_settings', function (Blueprint $table): void {
            $table->dropColumn('stripe_webhook_secret');
        });
    }
};
