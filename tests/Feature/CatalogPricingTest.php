<?php

namespace Tests\Feature;

use App\Actions\Orders\ShippingZones;
use App\Actions\Products\ImportLegacyCatalog;
use App\Enums\AdminScreen;
use App\Models\AdminRole;
use App\Models\CustomerRank;
use App\Models\InventoryLot;
use App\Models\Order;
use App\Models\OrderSetting;
use App\Models\Product;
use App\Models\ProductAttributeDefinition;
use App\Models\ProductGroup;
use App\Models\SaleGroup;
use App\Models\TaxRate;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CatalogPricingTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function product(string $name = '果汁'): Product
    {
        return Product::factory()->create(['name' => $name, 'registration_status' => 'confirmed', 'default_sale_price' => '1000', 'shortage_policy' => 'backorder']);
    }

    private function publish(SaleGroup $group, array $extra = []): void
    {
        $entry = $group->entry()->firstOrFail();
        $this->put('/admin/catalog-entries/'.$entry->id, [...$extra, 'is_visible' => true, 'category_ids' => [], 'lock_version' => $entry->lock_version])->assertSessionHasNoErrors();
    }

    private function input(): array
    {
        return ['shipping_name' => '購入者', 'shipping_postal_code' => '1000001', 'shipping_prefecture' => '東京都', 'shipping_address_line1' => '千代田1', 'payment_method' => 'cash_on_delivery'];
    }

    private function enable(): CustomerRank
    {
        $this->post('/admin/member-pricing/ranks', ['name' => '卸売', 'sort_order' => 1, 'status' => 'active'])->assertSessionHasNoErrors();
        $rank = CustomerRank::firstOrFail();
        $this->put('/admin/member-pricing', ['member_pricing_enabled' => true, 'default_customer_rank_id' => $rank->id])->assertSessionHasNoErrors();

        return $rank;
    }

    public function test_listing_settings_use_only_the_publication_period(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 09:00', 'Asia/Tokyo'));
        $this->actingAs(User::factory()->admin()->create());
        $product = $this->product();
        $product->update(['sale_starts_at' => now()->addHour(), 'sale_ends_at' => now()->addHours(2)]);
        $group = SaleGroup::create(['type' => 'set', 'name' => 'テストセット', 'code' => 'TEST-SET', 'regular_price' => 1000, 'status' => 'active']);
        $group->items()->create(['product_id' => $product->id, 'quantity' => 1, 'sort_order' => 0]);
        $groupEntry = $group->entry()->create(['sale_starts_at' => now()->addHour()]);

        $this->get('/admin/catalog-entries')->assertInertia(fn ($page) => $page->where('periods', [
            'publication_starts_at' => '公開開始日時',
            'publication_ends_at' => '公開終了日時',
        ]));

        foreach ([$product->catalogEntry, $groupEntry->refresh()] as $entry) {
            $this->put('/admin/catalog-entries/'.$entry->id, [
                'lock_version' => $entry->lock_version,
                'category_ids' => [],
                'is_visible' => true,
                'publication_starts_at' => '2026-12-01T09:00',
                'publication_ends_at' => '2026-12-01T12:00',
                'sale_starts_at' => '2026-12-01T10:00',
            ])->assertSessionHasNoErrors();

            $entry->refresh();
            $this->assertNull($entry->sale_starts_at);
            $this->assertNull($entry->sale_ends_at);
        }

        $product->refresh();
        $this->assertNull($product->sale_starts_at);
        $this->assertNull($product->sale_ends_at);
        $this->assertSame('on_sale', $product->sale_state);
    }

    public function test_rank_code_is_generated_and_cannot_be_changed_from_the_form(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->post('/admin/member-pricing/ranks', ['name' => 'ブロンズ', 'code' => 'manual', 'sort_order' => 1, 'status' => 'active'])->assertSessionHasNoErrors();
        $rank = CustomerRank::firstOrFail();
        $this->assertMatchesRegularExpression('/^R-[0-9A-HJKMNP-TV-Z]{26}$/', $rank->code);
        $this->assertNotSame('manual', $rank->code);

        $this->post('/admin/member-pricing/ranks', ['name' => 'シルバー', 'sort_order' => 2, 'status' => 'active'])->assertSessionHasNoErrors();
        $this->assertNotSame($rank->code, CustomerRank::where('name', 'シルバー')->firstOrFail()->code);

        $this->post('/admin/member-pricing/ranks/'.$rank->id, ['name' => 'ゴールド', 'code' => 'changed', 'sort_order' => 3, 'status' => 'active'])->assertSessionHasNoErrors();
        $this->assertSame($rank->code, $rank->fresh()->code);
        $this->assertSame('ゴールド', $rank->fresh()->name);
    }

    public function test_rank_assignment_and_privileges(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = User::factory()->create();
        $this->actingAs($customer)->get('/admin/member-pricing')->assertForbidden();
        $this->actingAs(User::factory()->staff()->create())->put('/admin/member-pricing/users/'.$customer->id, [])->assertForbidden();
        $this->actingAs($admin)->put('/admin/member-pricing', ['member_pricing_enabled' => 1])->assertSessionHasErrors('default_customer_rank_id');
        $rank = $this->enable();
        $this->assertSame($rank->id, $customer->fresh()->customer_rank_id);
        $this->assertSame($rank->id, User::factory()->create()->customer_rank_id);
        $this->assertNull(User::factory()->admin()->create()->customer_rank_id);
        $this->post('/admin/member-pricing/ranks/'.$rank->id, [...$rank->toArray(), 'status' => 'inactive'])->assertSessionHasErrors('status');
        $other = CustomerRank::create(['name' => '小売', 'code' => 'other', 'status' => 'active']);
        $this->put('/admin/member-pricing/users/'.$customer->id, ['customer_rank_id' => $other->id])->assertSessionHasNoErrors();
        $this->assertSame($other->id, $customer->fresh()->customer_rank_id);
        $this->post('/admin/member-pricing/ranks/'.$other->id, [...$other->fresh()->toArray(), 'status' => 'inactive'])->assertSessionHasErrors('status');
        $this->put('/admin/member-pricing/users/'.$admin->id, ['customer_rank_id' => $rank->id])->assertForbidden();
    }

    public function test_variation_falls_back_until_complete_and_rejects_duplicates(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $a = $this->product('白');
        $b = $this->product('赤');
        $data = ['name' => '飲料', 'type' => 'variation', 'status' => 'active', 'attributes' => [['name' => '色', 'options' => ['白', '赤']]], 'items' => [['product_id' => $a->id, 'selections' => ['白']], ['product_id' => $b->id, 'selections' => [null]]]];
        $this->post('/admin/sale-groups', $data)->assertSessionHasNoErrors();
        $group = SaleGroup::firstOrFail();
        $this->assertFalse($group->entry->is_visible);
        $this->publish($group);
        $this->get('/shop')->assertOk()->assertInertia(fn ($p) => $p->where('products.total', 1)->where('products.data.0.variants.0.selector_names', [])->where('products.data.0.variant_count', 2));
        $data['items'][1]['selections'] = ['白'];
        $data['lock_version'] = $group->lock_version;
        $this->put('/admin/sale-groups/'.$group->id, $data)->assertSessionHasErrors('items');
        $data['items'][1]['selections'] = ['赤'];
        $this->put('/admin/sale-groups/'.$group->id, $data)->assertSessionHasNoErrors();
        $key = "g{$group->id}-{$b->id}";
        $this->get('/shop/'.$key)->assertOk()->assertInertia(fn ($p) => $p->where('product.selector_names', ['色'])->where('product.name', '赤'));
        $this->post('/cart', ['product_id' => 'g'.$group->id.'-9999', 'quantity' => 1])->assertSessionHasErrors('product_id');
        $this->actingAs(User::factory()->create())->post('/cart', ['product_id' => $key, 'quantity' => 1])->assertSessionHasNoErrors();
        $this->submitCheckout($this->input())->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('order_lines', ['product_id' => $b->id, 'sale_group_id' => $group->id]);
    }

    public function test_set_code_is_generated_for_blank_input_and_preserved_on_edit(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $product = $this->product();
        $data = [
            'type' => 'set',
            'name' => 'セット',
            'status' => 'active',
            'regular_price' => '1000',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ];

        $this->post('/admin/sale-groups', [...$data, 'code' => ' '])->assertSessionHasNoErrors();
        $set = SaleGroup::sole();
        $this->assertMatchesRegularExpression('/^SET-[0-9A-HJKMNP-TV-Z]{26}$/', $set->code);
        $code = $set->code;

        $this->post('/admin/sale-groups', $data)->assertSessionHasNoErrors();
        $this->assertNotSame($code, SaleGroup::latest('id')->firstOrFail()->code);

        $url = '/admin/sale-groups/'.$set->id;
        $this->put($url, [...$data, 'code' => '', 'lock_version' => $set->lock_version])->assertSessionHasNoErrors();
        $this->assertSame($code, $set->refresh()->code);

        $this->put($url, [...$data, 'code' => 'CUSTOM-SET', 'lock_version' => $set->lock_version])->assertSessionHasNoErrors();
        $this->assertSame('CUSTOM-SET', $set->fresh()->code);
        $this->post('/admin/sale-groups', [...$data, 'code' => 'CUSTOM-SET'])->assertSessionHasErrors('code');
        $this->post('/admin/sale-groups', [...$data, 'code' => $product->sku])->assertSessionHasErrors('code');
    }

    public function test_set_price_tax_free_shipping_reconfirmation_and_component_history(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->admin()->create());
        $this->freezeTime();
        $rank = $this->enable();
        $a = $this->product();
        $lot = InventoryLot::factory()->create(['product_id' => $a->id, 'current_quantity' => 5]);
        $rate = TaxRate::factory()->create(['rate' => '10']);
        $data = ['type' => 'set', 'name' => '2本組', 'code' => 'BOX', 'regular_price' => 1200, 'tax_rate_id' => $rate->id, 'status' => 'active', 'items' => [['product_id' => $a->id, 'quantity' => 2]], 'pricing' => ['prices' => [['rank' => $rank->id, 'price' => 800]], 'sales' => []]];
        $this->post('/admin/sale-groups', $data)->assertSessionHasNoErrors();
        $group = SaleGroup::firstOrFail();
        $this->publish($group);
        $settings = OrderSetting::current();
        $settings->shipping_zone_fees = array_fill_keys(ShippingZones::codes(), '300');
        $settings->free_shipping_thresholds = array_fill_keys(ShippingZones::codes(), '1000');
        $settings->save();
        $key = 'g'.$group->id;
        $this->get('/shop')->assertOk()->assertInertia(fn ($p) => $p->where('products.data.0.price_including_tax', '1320.0000'));
        $customer = User::factory()->create();
        $this->actingAs($customer)->get('/shop/'.$key)->assertOk()->assertInertia(fn ($p) => $p->where('product.price_including_tax', '880.0000')->missing('product.bundle_components.0.component_product.default_sale_price'));
        $this->post('/cart', ['product_id' => $key, 'quantity' => 1])->assertSessionHasNoErrors();
        $quote = $this->get('/checkout')->assertOk()->inertiaProps('quote');
        DB::table('rank_prices')->update(['price' => 700]);
        $this->post('/checkout', [...$this->input(), 'quote' => $quote])->assertRedirect('/checkout')->assertSessionHasErrors('quote');
        $this->assertDatabaseCount('orders', 0);
        $this->assertSame('5.0000', $lot->fresh()->current_quantity);
        Mail::assertNothingSent();
        $this->submitCheckout($this->input())->assertRedirect()->assertSessionHasNoErrors();
        $order = Order::firstOrFail();
        $this->assertSame('1070.0000', $order->total);
        $this->assertSame('70.0000', $order->tax_amount);
        $this->assertSame('300.0000', $order->shipping_fee);
        $this->assertSame('3.0000', $lot->fresh()->current_quantity);
        DB::table('rank_prices')->update(['price' => 0]);
        $this->assertDatabaseHas('order_lines', ['product_id' => null, 'sale_group_id' => $group->id, 'unit_sale_price' => 700]);
        $this->assertDatabaseHas('order_line_components', ['component_product_id' => $a->id, 'required_quantity' => 2]);
        $this->get('/orders/'.$order->id)->assertOk();
    }

    public function test_zero_prices_and_sale_boundaries_survive_toggle(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 00:00', 'Asia/Tokyo'));
        $p = $this->product();
        $p->update(['publication_status' => 'public']);
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $rank = $this->enable();
        $customer = User::factory()->create();
        $sale = ['rank' => null, 'price' => 900, 'start' => '2026-12-01T00:00', 'end' => '2026-12-02T00:00'];
        $data = [...$p->fresh()->only(['name', 'unit_id', 'sku', 'registration_status', 'publication_status', 'kind', 'lock_version', 'default_sale_price']), 'default_sale_price' => '1000', 'pricing' => ['prices' => [['rank' => $rank->id, 'price' => 0]], 'sales' => [$sale, $sale]]];
        $url = '/admin/products/'.$p->id;
        $this->put($url, $data)->assertSessionHasErrors('pricing');
        $data['pricing']['sales'][1]['rank'] = $rank->id;
        $data['pricing']['sales'][1]['price'] = 500;
        $this->put($url, $data)->assertSessionHasNoErrors();
        $this->actingAs($customer)->get('/shop')->assertOk()->assertInertia(fn ($page) => $page->where('products.data.0.default_sale_price', '0.0000')->missing('pricing'));
        $this->actingAs($admin)->put('/admin/member-pricing', ['member_pricing_enabled' => false, 'default_customer_rank_id' => $rank->id])->assertSessionHasNoErrors();
        $this->get($url.'/edit')->assertInertia(fn ($page) => $page->where('pricing.ranks', [])->has('pricing.values.sales', 1));
        $this->actingAs($customer)->get('/shop/'.$p->id)->assertInertia(fn ($page) => $page->where('product.default_sale_price', '900.0000'));
        $this->travel(1)->days();
        $this->get('/shop/'.$p->id)->assertInertia(fn ($page) => $page->where('product.default_sale_price', '1000.0000'));
        $this->assertDatabaseHas('rank_prices', ['price' => 0]);
    }

    public function test_legacy_import_preserves_old_shop_until_confirmed_switch(): void
    {
        $a = $this->product();
        $old = ProductGroup::factory()->create();
        $definition = ProductAttributeDefinition::factory()->for($old, 'group')->create(['name' => '味']);
        foreach ([$a, $this->product('柑橘')] as $p) {
            $p->update(['product_group_id' => $old->id, 'publication_status' => 'public']);
            $p->attributeValues()->create(['product_attribute_definition_id' => $definition->id, 'value' => $p->name]);
        }
        $bundle = $this->product('セット');
        $bundle->update(['kind' => 'bundle', 'publication_status' => 'public']);
        $bundle->bundleComponents()->create(['component_product_id' => $a->id, 'quantity' => 2, 'sort_order' => 0]);
        app(ImportLegacyCatalog::class)->handle();
        app(ImportLegacyCatalog::class)->handle();
        $this->assertDatabaseCount('sale_groups', 2);
        $this->assertDatabaseCount('sale_group_items', 3);
        $this->assertDatabaseHas('sale_group_attributes', ['code' => $definition->code, 'name' => '味']);
        $this->assertDatabaseCount('sale_group_item_attribute_options', 2);
        $this->assertDatabaseHas('sale_group_items', ['sale_group_id' => SaleGroup::where('legacy_product_id', $bundle->id)->firstOrFail()->id, 'product_id' => $a->id, 'quantity' => 2]);
        $this->get('/shop')->assertOk()->assertInertia(fn ($p) => $p->where('products.total', 2));
        $group = SaleGroup::where('type', 'variation')->firstOrFail();
        $this->actingAs(User::factory()->admin()->create());
        $this->publish($group, ['confirm_switch' => true]);
        $this->get('/shop')->assertOk()->assertInertia(fn ($p) => $p->where('products.total', 2));
        $this->get('/shop/'.$a->id)->assertNotFound();
        $this->assertDatabaseHas('products', ['id' => $a->id, 'product_group_id' => $old->id]);
    }

    public function test_stop_preview_requires_confirmation_and_preserves_remaining_single(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $a = $this->product('赤');
        $b = $this->product('白');
        $payload = ['name' => '組合せ', 'type' => 'variation', 'status' => 'active', 'regular_price' => null, 'tax_rate_id' => null, 'code' => '', 'attributes' => [], 'items' => [['product_id' => $a->id, 'selections' => []], ['product_id' => $b->id, 'selections' => []]]];
        $this->post('/admin/sale-groups', ['payload' => json_encode($payload), 'images_present' => true])->assertRedirect()->assertSessionHasNoErrors();
        $this->publish(SaleGroup::firstOrFail(), ['display_order' => 5]);
        $url = '/admin/products/'.$a->id;
        $version = $this->get($url.'/edit')->assertOk()->inertiaProps('impact.version');
        $this->post($url.'/stop', ['version' => 'invalid'])->assertSessionHasErrors('stop');
        $this->post($url.'/stop', ['version' => $version])->assertRedirect('/admin/products')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('catalog_entries', ['product_id' => $b->id, 'is_visible' => true, 'display_order' => 5]);
        $this->assertDatabaseHas('sale_groups', ['status' => 'inactive']);
        $this->get('/shop')->assertOk()->assertInertia(fn ($page) => $page->where('products.total', 1)->where('products.data.0.name', '白'));
    }

    public function test_deleting_a_distinguishing_dimension_or_used_choice_is_rejected(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $a = $this->product('果汁小');
        $b = $this->product('果汁大');
        $data = ['type' => 'variation', 'name' => '果汁', 'status' => 'active', 'attributes' => [['name' => '味', 'options' => ['りんご']], ['name' => 'サイズ', 'options' => ['小', '大']]], 'items' => [['product_id' => $a->id, 'selections' => ['りんご', '小']], ['product_id' => $b->id, 'selections' => ['りんご', '大']]]];
        $this->post('/admin/sale-groups', $data)->assertRedirect()->assertSessionHasNoErrors();
        $group = SaleGroup::firstOrFail();
        $this->publish($group);
        $this->get('/shop')->assertOk()->assertInertia(fn ($p) => $p->where('products.data.0.variants.0.selector_names', ['味', 'サイズ']));
        $url = '/admin/sale-groups/'.$group->id;
        $data['lock_version'] = $group->lock_version;
        $data['confirm_impact'] = true;
        array_pop($data['attributes'][1]['options']);
        $this->put($url, $data)->assertSessionHasErrors('attributes');
        array_pop($data['attributes']);
        array_pop($data['items'][0]['selections']);
        array_pop($data['items'][1]['selections']);
        $this->put($url, $data)->assertSessionHasErrors('items');
        $this->assertCount(2, $group->fresh()->dimensions);
    }

    public function test_single_price_fallback_lowest_sale_and_rank_change_when_confirming(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00', 'Asia/Tokyo'));
        $this->actingAs($admin = User::factory()->admin()->create());
        $rank = $this->enable();
        $other = CustomerRank::create(['name' => '別', 'code' => 'other', 'status' => 'active']);
        $p = $this->product();
        $p->update(['publication_status' => 'public']);
        $sale = ['rank' => null, 'price' => 900, 'start' => '2026-12-01T00:00', 'end' => '2026-12-02T00:00'];
        $data = [...$p->fresh()->only(['name', 'unit_id', 'sku', 'registration_status', 'publication_status', 'kind', 'lock_version', 'default_sale_price']), 'default_sale_price' => '1000', 'pricing' => ['prices' => [['rank' => $rank->id, 'price' => 1100], ['rank' => $other->id, 'price' => null]], 'sales' => [$sale, [...$sale, 'rank' => $rank->id, 'price' => 600]]]];
        $this->put('/admin/products/'.$p->id, $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('sale_price_rules', ['starts_at' => '2026-11-30 15:00:00']);
        $this->assertDatabaseMissing('rank_prices', ['customer_rank_id' => $other->id]);
        $customer = User::factory()->create();
        $this->actingAs($customer)->withSession(['cart' => [$p->id => '1']])->get('/cart')->assertOk()->assertInertia(fn ($page) => $page->where('subtotal', '600.0000'));
        $quote = $this->get('/checkout')->assertOk()->inertiaProps('quote');
        $this->actingAs($admin)->put('/admin/member-pricing/users/'.$customer->id, ['customer_rank_id' => $other->id])->assertSessionHasNoErrors();
        $this->actingAs($customer)->post('/checkout', [...$this->input(), 'quote' => $quote])->assertSessionHasErrors('quote');
        $this->get('/checkout')->assertOk()->assertInertia(fn ($page) => $page->where('subtotal', '900.0000'));
        $this->travel(1)->day();
        $this->get('/checkout')->assertOk()->assertInertia(fn ($page) => $page->where('subtotal', '1000.0000'));
        $this->post('/checkout', $this->input())->assertSessionHasErrors('quote');
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_member_pricing_card_is_only_offered_to_administrators(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get('/admin/settings')
            ->assertInertia(fn ($page) => $page->where('memberPricingCard.href', '/admin/member-pricing')
                ->where('memberPricingCard.status', 'ランク別価格：OFF'));
        $staff = User::factory()->staff(AdminRole::factory()->screens([AdminScreen::Settings])->create())->create();
        $this->actingAs($staff)->get('/admin/settings')->assertInertia(fn ($page) => $page->where('memberPricingCard', null));
        $this->get('/admin/member-pricing')->assertForbidden();
        $this->post('/admin/member-pricing/ranks', [])->assertForbidden();
        $this->put('/admin/member-pricing', [])->assertForbidden();
    }

    public function test_sale_group_index_filters_and_paginates_with_query_preserved(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        foreach (range(1, 21) as $number) {
            SaleGroup::create(['type' => 'set', 'name' => sprintf('セット%02d', $number), 'code' => sprintf('SET-%02d', $number), 'regular_price' => 1000]);
        }
        $variation = SaleGroup::create(['type' => 'variation', 'name' => 'A: 公開中のバリエーション', 'status' => 'active']);
        $variation->entry()->create(['is_visible' => true]);
        $free = $this->product();
        $free->update(['default_sale_price' => 0]);
        $variation->items()->create(['product_id' => $free->id, 'quantity' => 1, 'sort_order' => 0]);
        $variation->items()->create(['product_id' => $this->product()->id, 'quantity' => 1, 'sort_order' => 1]);
        $excluded = $this->product();
        $excluded->update(['default_sale_price' => 3000]);
        $variation->items()->make(['product_id' => $excluded->id, 'quantity' => 1, 'sort_order' => 2])->forceFill(['excluded' => true])->save();
        $stopped = SaleGroup::create(['type' => 'variation', 'name' => '停止セット', 'status' => 'inactive']);
        $legacy = SaleGroup::create(['type' => 'variation', 'name' => 'B: 未公開のバリエーション', 'status' => 'active']);
        $legacy->forceFill(['legacy_live' => true])->save();
        $legacy->entry()->create(['is_visible' => false]);

        $this->get('/admin/sale-groups')->assertInertia(fn ($page) => $page
            ->component('Admin/SaleGroups/Index')
            ->where('counts.all', 24)
            ->where('counts.set', 21)
            ->where('counts.variation', 3)
            ->where('groups.total', 24)
            ->has('groups.data', 20));
        $this->get('/admin/sale-groups?type=variation&status=active')->assertInertia(fn ($page) => $page
            ->where('groups.total', 2)
            ->where('groups.data.0.id', $variation->id)
            ->where('groups.data.0.min_product_price', '0.0000')
            ->where('groups.data.0.max_product_price', '1000.0000')
            ->where('groups.data.1.id', $legacy->id)
            ->where('groups.data.1.min_product_price', null)
            ->where('groups.data.1.max_product_price', null));
        $this->get('/admin/sale-groups?type=variation&status=inactive')->assertInertia(fn ($page) => $page
            ->where('groups.total', 1)
            ->where('groups.data.0.id', $stopped->id));
        $this->get('/admin/sale-groups?type=set&q=SET-&page=2')->assertInertia(fn ($page) => $page
            ->where('groups.total', 21)
            ->has('groups.data', 1)
            ->where('groups.current_page', 2)
            ->where('filters.q', 'SET-')
            ->where('groups.prev_page_url', fn ($url) => str_contains($url, 'type=set') && str_contains($url, 'q=SET-')));
    }

    public function test_new_management_pages_and_permissions(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->product();
        foreach (['/admin/catalog-entries', '/admin/member-pricing', '/admin/sale-groups', '/admin/sale-groups/create'] as $url) {
            $this->get($url)->assertOk();
        }
        $role = AdminRole::factory()->screens([AdminScreen::Products])->create();
        $this->actingAs(User::factory()->staff($role)->create());
        foreach (['/admin/catalog-entries', '/admin/member-pricing', '/admin/sale-groups'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post('/admin/products', ['kind' => 'bundle'])->assertSessionHasErrors('kind');
    }

    public function test_fractional_set_rank_and_sale_prices_are_rejected(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $rank = $this->enable();
        $product = $this->product();
        $set = ['type' => 'set', 'name' => 'テストセット', 'code' => 'SET-PRICE', 'status' => 'active',
            'regular_price' => '1200.5', 'items' => [['product_id' => $product->id, 'quantity' => '1']]];

        $this->post('/admin/sale-groups', $set)->assertSessionHasErrors([
            'regular_price' => 'セットの通常価格は0以上、15桁以内の整数（円）で入力してください。',
        ]);
        $this->assertDatabaseCount('sale_groups', 0);

        $set['regular_price'] = '1200';
        $set['pricing'] = ['prices' => [['rank' => $rank->id, 'price' => '800.5']], 'sales' => []];
        $this->post('/admin/sale-groups', $set)->assertSessionHasErrors([
            'prices.0.price' => 'ランク別価格は0以上、15桁以内の整数（円）で入力してください。',
        ]);
        $this->assertDatabaseCount('sale_groups', 0);

        $set['pricing'] = ['prices' => [['rank' => $rank->id, 'price' => '800']], 'sales' => [[
            'rank' => null, 'price' => '700.5', 'start' => '2026-12-01 00:00:00', 'end' => '2026-12-02 00:00:00',
        ]]];
        $this->post('/admin/sale-groups', $set)->assertSessionHasErrors([
            'sales.0.price' => 'セール価格は0以上、15桁以内の整数（円）で入力してください。',
        ]);
        $this->assertDatabaseCount('sale_groups', 0);

        $set['pricing']['sales'][0]['price'] = '700';
        $this->post('/admin/sale-groups', $set)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('sale_group_items', ['product_id' => $product->id, 'quantity' => '1.0000']);
    }

    public function test_saving_while_off_preserves_hidden_rank_prices_and_sales(): void
    {
        $this->actingAs($admin = User::factory()->admin()->create());
        $this->freezeTime();
        $rank = $this->enable();
        $customer = User::factory()->create();
        $p = $this->product();
        $p->update(['publication_status' => 'public']);
        $url = '/admin/products/'.$p->id;
        $data = $p->fresh()->only(['name', 'unit_id', 'sku', 'registration_status', 'publication_status', 'kind', 'lock_version', 'default_sale_price']);
        $data['default_sale_price'] = '1000';
        $sale = ['rank' => $rank->id, 'price' => '200', 'start' => now('Asia/Tokyo')->subHour()->format('Y-m-d H:i:s'), 'end' => now('Asia/Tokyo')->addHour()->format('Y-m-d H:i:s')];
        $this->put($url, [...$data, 'pricing' => ['prices' => [['rank' => $rank->id, 'price' => '350']], 'sales' => [$sale]]])->assertSessionHasNoErrors();
        $this->put('/admin/member-pricing', ['member_pricing_enabled' => false, 'default_customer_rank_id' => $rank->id])->assertSessionHasNoErrors();
        $data['lock_version'] = $p->fresh()->lock_version;
        $this->put($url, [...$data, 'pricing' => ['prices' => [], 'sales' => []]])->assertSessionHasNoErrors();
        $this->actingAs($customer)->get('/shop/'.$p->id)->assertOk()->assertInertia(fn ($page) => $page->where('product.default_sale_price', '1000.0000'));
        $this->actingAs($admin)->put('/admin/member-pricing', ['member_pricing_enabled' => true, 'default_customer_rank_id' => $rank->id])->assertSessionHasNoErrors();
        $this->actingAs($customer)->get('/shop/'.$p->id)->assertOk()->assertInertia(fn ($page) => $page->where('product.default_sale_price', '200.0000'));
        $this->travel(2)->hours();
        $this->get('/shop/'.$p->id)->assertOk()->assertInertia(fn ($page) => $page->where('product.default_sale_price', '350.0000'));
    }

    public function test_guest_cart_gets_current_price_on_login_and_never_exposes_another_rank(): void
    {
        $p = $this->product();
        $p->update(['publication_status' => 'public']);
        $rank = CustomerRank::create(['name' => '会員', 'code' => 'customer', 'status' => 'active']);
        $other = CustomerRank::create(['name' => '別会員', 'code' => 'other', 'status' => 'active']);
        OrderSetting::current()->forceFill(['member_pricing_enabled' => true, 'default_customer_rank_id' => $rank->id])->save();
        DB::table('rank_prices')->insert([['customer_rank_id' => $rank->id, 'product_id' => $p->id, 'price' => 658], ['customer_rank_id' => $other->id, 'product_id' => $p->id, 'price' => 378]]);
        $this->get('/shop')->assertOk()->assertInertia(fn ($page) => $page->where('products.data.0.default_sale_price', '1000.0000'));
        $this->post('/cart', ['product_id' => $p->id, 'quantity' => 1])->assertSessionHasNoErrors();
        $this->get('/cart')->assertOk()->assertInertia(fn ($page) => $page->where('subtotal', '1000.0000'));
        $customer = User::factory()->create();
        $this->post('/login', ['email' => $customer->email, 'password' => 'password'])->assertRedirect('/');
        $this->get('/cart')->assertOk()->assertDontSee('378.0000')->assertDontSee('rank_prices')->assertInertia(fn ($page) => $page->where('subtotal', '658.0000'));
    }

    public function test_migration_converts_json_and_legacy_attributes_and_keeps_bundle(): void
    {
        if (DB::connection()->getDatabaseName() !== ':memory:') {
            $this->markTestSkipped('Schema round-trip is isolated to in-memory SQLite.');
        }
        $migration = require database_path('migrations/2026_12_17_031118_normalize_sale_group_attributes.php');
        $migration->down();
        $old = ProductGroup::factory()->create();
        $definition = ProductAttributeDefinition::factory()->for($old, 'group')->create(['name' => '味', 'code' => 'taste', 'options' => ['抹茶', '紅茶']]);
        $a = $this->product('抹茶');
        $b = $this->product('未定');
        foreach ([$a, $b] as $p) {
            $p->update(['product_group_id' => $old->id]);
        }
        $a->attributeValues()->create(['product_attribute_definition_id' => $definition->id, 'value' => '抹茶']);
        $bundle = $this->product('詰合せ');
        $bundle->update(['kind' => 'bundle']);
        $bundle->bundleComponents()->create(['component_product_id' => $a->id, 'quantity' => 3, 'sort_order' => 0]);
        app(ImportLegacyCatalog::class)->handle();
        $legacy = SaleGroup::where('legacy_group_id', $old->id)->firstOrFail();
        DB::table('sale_groups')->where('id', $legacy->id)->update(['attributes' => json_encode([['name' => '味', 'options' => ['抹茶', '紅茶']]])]);
        $json = SaleGroup::create(['type' => 'variation', 'name' => '容量別']);
        $long = str_repeat('大', 150);
        $json->attributes = [['name' => '容量', 'options' => ['0', $long]]];
        $json->save();
        foreach ([$a, $b] as $i => $product) {
            $item = $json->items()->make(['product_id' => $product->id, 'quantity' => 1, 'sort_order' => $i]);
            $item->selections = [$i ? $long : '0'];
            $item->save();
        }
        $migration->up();
        app(ImportLegacyCatalog::class)->handle();
        $this->assertDatabaseCount('sale_group_attributes', 2);
        $this->assertDatabaseCount('sale_group_attribute_options', 4);
        $this->assertDatabaseCount('sale_group_item_attribute_options', 3);
        $this->assertDatabaseHas('sale_group_attributes', ['sale_group_id' => $legacy->id, 'code' => 'taste']);
        $this->assertSame('抹茶', $legacy->items()->where('product_id', $a->id)->firstOrFail()->assignedOptions()->sole()->label);
        $this->assertSame(['0', $long], $json->items()->with('assignedOptions')->get()->map(fn ($item) => $item->assignedOptions->sole()->label)->all());
        $this->assertSame('3.0000', SaleGroup::where('legacy_product_id', $bundle->id)->sole()->items()->sole()->quantity);
        $this->assertDatabaseHas('product_attribute_values', ['product_id' => $a->id, 'value' => '抹茶']);
    }

    public function test_candidates_paginate_search_and_keep_selected_products_outside_first_page(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $products = Product::factory()->count(32)->create(['name' => '候補', 'registration_status' => 'confirmed', 'default_sale_price' => 100]);
        $last = $products->last();
        $this->product('候補')->forceFill(['sale_stopped' => true])->save();
        $this->product('候補')->update(['kind' => 'bundle']);
        Product::factory()->create(['name' => '候補']);
        $this->getJson('/admin/sale-groups/candidates?q='.urlencode('候補'))->assertOk()->assertJsonPath('total', 32)->assertJsonCount(30, 'data')->assertJsonPath('data.0.default_sale_price', '100.0000');
        $this->getJson('/admin/sale-groups/candidates?page=2')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.1.id', $last->id);
        $this->getJson('/admin/sale-groups/candidates?q='.$last->sku)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $last->id);
        $this->post('/admin/sale-groups', ['type' => 'set', 'name' => '箱', 'status' => 'active', 'code' => 'BOX', 'regular_price' => '500', 'items' => [['product_id' => $last->id, 'quantity' => 2]]])->assertSessionHasNoErrors();
        $this->get('/admin/sale-groups/'.SaleGroup::sole()->id.'/edit')->assertInertia(fn ($p) => $p->has('products.data', 30)->where('selectedProducts.0.id', $last->id)->where('selectedProducts.0.default_sale_price', '100.0000'));
        $this->actingAs(User::factory()->staff(AdminRole::factory()->screens([AdminScreen::Products])->create())->create());
        $this->getJson('/admin/sale-groups/candidates')->assertForbidden();
    }

    public function test_option_changes_keep_assignments_and_require_confirmation(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $payload = ['name' => '果汁', 'type' => 'variation', 'status' => 'active', 'attributes' => [['name' => '味', 'options' => ['桃', '梨', '梅']]], 'items' => [['product_id' => $this->product()->id, 'selections' => ['桃']], ['product_id' => $this->product()->id, 'selections' => ['梨']]]];
        $this->post('/admin/sale-groups', $payload)->assertSessionHasNoErrors();
        $group = SaleGroup::sole();
        $old = $group->dimensions()->sole();
        $id = $old->options()->where('label', '梨')->sole()->id;
        $payload['lock_version'] = $group->lock_version;
        $payload['attributes'] = [['id' => $old->id, 'name' => '風味', 'options' => ['梨', '桃', '柚子']]];
        $url = '/admin/sale-groups/'.$group->id;
        $this->put($url, $payload)->assertSessionHasErrors('attributes');
        $payload['confirm_impact'] = true;
        $this->put($url, $payload)->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('sale_group_attribute_options', ['label' => '梅']);
        $this->assertDatabaseHas('sale_group_attribute_options', ['label' => '柚子']);
        $this->assertDatabaseHas('sale_group_item_attribute_options', ['sale_group_attribute_option_id' => $id]);
        $this->assertNull($group->fresh()->attributes);
        $this->get($url.'/edit')->assertInertia(fn ($p) => $p->where('group.attributes.0.name', '風味')->where('group.items.1.selections.0', '梨'));
        $this->publish($group);
        $this->get('/shop?attribute='.urlencode('梨'))->assertInertia(fn ($p) => $p->where('products.total', 1));
        $this->get('/shop?attribute='.urlencode('柚子'))->assertInertia(fn ($p) => $p->where('products.total', 0));
    }

    public function test_partial_multi_attribute_group_switches_only_after_all_assignments(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $a = $this->product('桃小');
        $b = $this->product('桃大');
        $payload = ['type' => 'variation', 'name' => '果汁', 'status' => 'active',
            'attributes' => [['name' => '味', 'options' => ['桃']], ['name' => 'サイズ', 'options' => ['小', '大']]],
            'items' => [['product_id' => $a->id, 'selections' => ['桃', '小']], ['product_id' => $b->id, 'selections' => ['桃', null]]]];
        $this->post('/admin/sale-groups', $payload)->assertSessionHasNoErrors();
        $group = SaleGroup::sole();
        $this->publish($group);
        $url = '/shop/g'.$group->id.'-'.$a->id;
        $this->get($url)->assertInertia(fn ($p) => $p->where('product.selector_names', []));
        $payload['lock_version'] = $group->lock_version;
        $payload['items'][1]['selections'][1] = '桃';
        $this->put('/admin/sale-groups/'.$group->id, $payload)->assertSessionHasErrors('items');
        $payload['items'][1]['selections'][1] = '大';
        $this->put('/admin/sale-groups/'.$group->id, $payload)->assertSessionHasNoErrors();
        $this->get($url)->assertInertia(fn ($p) => $p->where('product.selector_names', ['味', 'サイズ']));
        $this->assertDatabaseCount('sale_group_item_attribute_options', 4);
    }
}
