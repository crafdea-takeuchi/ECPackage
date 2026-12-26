<?php

use App\Actions\Products\ImportLegacyCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', fn (Blueprint $t) => $t->boolean('sale_stopped')->default(false));
        Schema::create('sale_groups', function (Blueprint $t) {
            $t->id();
            $t->string('type', 20);
            $t->string('code', 50)->nullable()->unique();
            $t->string('name', 200);
            $t->text('description')->nullable();
            $t->string('status', 20)->default('active');
            $t->decimal('regular_price', 19, 4)->nullable();
            $t->foreignId('tax_rate_id')->nullable()->constrained();
            $t->string('shortage_policy', 20)->default('reject');
            $t->json('attributes')->nullable();
            $t->foreignId('legacy_product_id')->nullable()->unique()->constrained('products');
            $t->foreignId('legacy_group_id')->nullable()->unique()->constrained('product_groups');
            $t->boolean('legacy_live')->default(false);
            $t->unsignedInteger('lock_version')->default(0);
            $t->timestamps();
        });
        Schema::create('sale_group_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sale_group_id')->constrained();
            $t->foreignId('product_id')->constrained();
            $t->decimal('quantity', 19, 4);
            $t->unsignedInteger('sort_order');
            $t->boolean('excluded')->default(false);
            $t->json('selections')->nullable();
            $t->unique(['sale_group_id', 'product_id']);
        });
        Schema::create('catalog_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->nullable()->unique()->constrained();
            $t->foreignId('sale_group_id')->nullable()->unique()->constrained();
            $t->string('display_name', 200)->nullable();
            $t->boolean('is_visible')->default(false);
            $t->unsignedInteger('display_order')->nullable();
            foreach (['publication_starts_at', 'publication_ends_at', 'sale_starts_at', 'sale_ends_at'] as $field) {
                $t->dateTime($field, 6)->nullable();
            }
            $t->unsignedInteger('lock_version')->default(0);
            $t->timestamps();
            $t->index(['is_visible', 'display_order']);
        });
        Schema::create('catalog_entry_categories', function (Blueprint $t) {
            $t->foreignId('catalog_entry_id')->constrained()->cascadeOnDelete();
            $t->foreignId('category_id')->constrained()->cascadeOnDelete();
            $t->primary(['catalog_entry_id', 'category_id']);
        });
        Schema::table('order_lines', function (Blueprint $t) {
            $t->unsignedBigInteger('product_id')->nullable()->change();
            $t->foreignId('sale_group_id')->nullable()->constrained();
        });
        Schema::table('product_images', fn (Blueprint $t) => $t->foreignId('sale_group_id')->nullable()->constrained());
        Schema::create('customer_ranks', function (Blueprint $t) {
            $t->id();
            $t->string('code', 50)->unique();
            $t->string('name', 100);
            $t->unsignedInteger('sort_order')->default(0);
            $t->string('status', 20)->default('active');
            $t->timestamps();
        });
        Schema::table('users', fn (Blueprint $t) => $t->foreignId('customer_rank_id')->nullable()->constrained());
        Schema::table('order_settings', function (Blueprint $t) {
            $t->boolean('member_pricing_enabled')->default(false);
            $t->foreignId('default_customer_rank_id')->nullable()->constrained('customer_ranks');
        });
        foreach (['rank_prices', 'sale_price_rules'] as $name) {
            Schema::create($name, function (Blueprint $t) use ($name) {
                $t->id();
                $t->foreignId('product_id')->nullable()->constrained();
                $t->foreignId('sale_group_id')->nullable()->constrained();
                if ($name === 'rank_prices') {
                    $t->foreignId('customer_rank_id')->constrained();
                    $t->decimal('price', 19, 4);
                    foreach (['product_id', 'sale_group_id'] as $key) {
                        $t->unique([$key, 'customer_rank_id']);
                    }
                } else {
                    $t->foreignId('customer_rank_id')->nullable()->constrained();
                    $t->decimal('sale_price', 19, 4);
                    $t->dateTime('starts_at');
                    $t->dateTime('ends_at');
                    foreach (['product_id', 'sale_group_id'] as $key) {
                        $t->index([$key, 'customer_rank_id', 'starts_at'], 'sales_'.$key.'_period');
                    }
                }
                $t->timestamps();
            });
        }
        (new ImportLegacyCatalog)->handle();
    }

    public function down(): void
    {
        if (DB::table('order_lines')->whereNull('product_id')->exists()) {
            throw new RuntimeException('新セットの注文があります。履歴を保持するためロールバックできません。');
        }
        Schema::dropIfExists('sale_price_rules');
        Schema::dropIfExists('rank_prices');
        Schema::table('order_settings', function (Blueprint $t) {
            $t->dropConstrainedForeignId('default_customer_rank_id');
            $t->dropColumn('member_pricing_enabled');
        });
        Schema::table('users', fn (Blueprint $t) => $t->dropConstrainedForeignId('customer_rank_id'));
        Schema::dropIfExists('customer_ranks');
        Schema::table('product_images', fn (Blueprint $t) => $t->dropConstrainedForeignId('sale_group_id'));
        Schema::table('order_lines', function (Blueprint $t) {
            $t->dropConstrainedForeignId('sale_group_id');
            $t->unsignedBigInteger('product_id')->nullable(false)->change();
        });
        Schema::dropIfExists('catalog_entry_categories');
        Schema::dropIfExists('catalog_entries');
        Schema::dropIfExists('sale_group_items');
        Schema::dropIfExists('sale_groups');
        Schema::table('products',fn (Blueprint $t) => $t->dropColumn('sale_stopped'));
    }
};
