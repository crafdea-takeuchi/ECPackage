<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 削除済み（論理削除）のアカウントが使っていたメールアドレスで、アカウントを作り直せるようにする。
 * 削除されていないときだけメールアドレスが入る生成列に一意制約を付け、削除済みの行は重複の対象から外す。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['email']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('active_email')->nullable()->virtualAs('CASE WHEN deleted_at IS NULL THEN email END')->after('email');
            $table->unique('active_email');
            $table->index('email');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['active_email']);
            $table->dropIndex(['email']);
            $table->dropColumn('active_email');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unique('email');
        });
    }
};
