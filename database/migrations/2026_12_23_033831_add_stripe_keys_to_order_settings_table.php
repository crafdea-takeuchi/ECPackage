<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * StripeのAPIキーは暗号化して保存するため、暗号文が入る text 型にする。
     */
    public function up(): void
    {
        Schema::table('order_settings', function (Blueprint $table): void {
            $table->text('stripe_publishable_key')->nullable()->after('google_analytics_id');
            $table->text('stripe_secret_key')->nullable()->after('stripe_publishable_key');
            $table->foreignId('stripe_keys_updated_by')->nullable()->after('stripe_secret_key')->constrained('users')->nullOnDelete();
            $table->timestamp('stripe_keys_updated_at')->nullable()->after('stripe_keys_updated_by');
        });
    }

    public function down(): void
    {
        Schema::table('order_settings', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('stripe_keys_updated_by');
            $table->dropColumn(['stripe_publishable_key', 'stripe_secret_key', 'stripe_keys_updated_at']);
        });
    }
};
