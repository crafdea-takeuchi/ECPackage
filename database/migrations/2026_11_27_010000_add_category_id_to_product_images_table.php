<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_images', function (Blueprint $table): void {
            $table->foreignId('category_id')->nullable()->unique()->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('product_images')->whereNotNull('category_id')->exists()) {
            throw new RuntimeException('商品分類のアイコンを管理画面から削除してからロールバックしてください。');
        }

        Schema::table('product_images', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('category_id');
        });
    }
};
