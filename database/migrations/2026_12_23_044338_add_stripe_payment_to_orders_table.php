<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * クレジットカード（Stripe Checkout）で支払う注文の支払い状態と、StripeのIDを保存する。
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->string('payment_status', 20)->nullable()->after('payment_method');
            $table->string('stripe_checkout_session_id')->nullable()->unique()->after('payment_status');
            $table->string('stripe_payment_intent_id')->nullable()->after('stripe_checkout_session_id');
            $table->timestamp('paid_at', 6)->nullable()->after('stripe_payment_intent_id');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropUnique(['stripe_checkout_session_id']);
            $table->dropColumn(['payment_status', 'stripe_checkout_session_id', 'stripe_payment_intent_id', 'paid_at']);
        });
    }
};
