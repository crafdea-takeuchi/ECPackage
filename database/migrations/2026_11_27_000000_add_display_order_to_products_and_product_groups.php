<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_groups', function (Blueprint $table): void {
            $table->unsignedInteger('display_order')->nullable()->after('description')->index();
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->unsignedInteger('display_order')->nullable()->after('product_group_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropIndex(['display_order']);
            $table->dropColumn('display_order');
        });

        Schema::table('product_groups', function (Blueprint $table): void {
            $table->dropIndex(['display_order']);
            $table->dropColumn('display_order');
        });
    }
};
