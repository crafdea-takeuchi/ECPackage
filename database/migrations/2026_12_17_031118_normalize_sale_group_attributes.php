<?php

use App\Actions\Products\VariationAttributes;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_group_attributes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sale_group_id')->constrained()->cascadeOnDelete();
            $t->string('code', 50);
            $t->string('name', 80);
            $t->unsignedInteger('sort_order')->default(0);
            $t->timestamps(6);
            $t->unique(['sale_group_id', 'code']);
        });
        Schema::create('sale_group_attribute_options', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sale_group_attribute_id')->constrained(indexName: 'sgao_attribute_fk')->cascadeOnDelete();
            // Previously accepted up to 255 characters. Keep legacy labels intact.
            $label = $t->string('label', 255);
            if (Schema::getConnection()->getDriverName() === 'mysql') {
                $label->collation('utf8mb4_bin');
            }
            $t->unsignedInteger('sort_order')->default(0);
            $t->timestamps(6);
            $t->unique(['sale_group_attribute_id', 'label'], 'sgao_label');
            $t->unique(['sale_group_attribute_id', 'id'], 'sgao_pair');
        });
        Schema::create('sale_group_item_attribute_options', function (Blueprint $t) {
            $t->foreignId('sale_group_item_id')->constrained(indexName: 'sgiao_item_fk')->cascadeOnDelete();
            $t->foreignId('sale_group_attribute_id');
            $t->foreignId('sale_group_attribute_option_id');
            $t->primary(['sale_group_item_id', 'sale_group_attribute_id'], 'sgiao_pk');
            $t->foreign(['sale_group_attribute_id', 'sale_group_attribute_option_id'], 'sgiao_option_fk')
                ->references(['sale_group_attribute_id', 'id'])->on('sale_group_attribute_options')->cascadeOnDelete();
        });
        VariationAttributes::backfill();
    }

    public function down(): void
    {
        VariationAttributes::exportSnapshots();
        Schema::dropIfExists('sale_group_item_attribute_options');
        Schema::dropIfExists('sale_group_attribute_options');
        Schema::dropIfExists('sale_group_attributes');
    }
};
