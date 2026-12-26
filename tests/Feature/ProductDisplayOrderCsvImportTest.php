<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Csv\CsvImportRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ProductDisplayOrderCsvImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_display_order_csv_cannot_be_uploaded_or_executed(): void
    {
        Queue::fake();
        $this->actingAs(User::factory()->admin()->create());

        $url = '/admin/products/display-orders/csv-imports';
        $this->get($url)->assertNotFound();
        $this->get($url.'/create')->assertNotFound();
        $this->get($url.'/template')->assertNotFound();
        $this->post($url)->assertNotFound();
        $this->post($url.'/1/execute')->assertNotFound();

        $this->assertFalse(app(CsvImportRegistry::class)->has('product_display_orders'));
        Queue::assertNothingPushed();
    }
}
