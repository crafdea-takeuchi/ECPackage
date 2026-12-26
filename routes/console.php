<?php

use App\Actions\Products\ImportLegacyCatalog;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('catalog:import-legacy', function (): void {
    app(ImportLegacyCatalog::class)->handle();
    $this->info('未移行の単体商品・旧セット・基本商品を取り込みました。公開前に掲載管理でご確認ください。');
})->purpose('登録済みの販売形態や掲載設定を上書きせず未移行分を取り込む');
