<?php

namespace Tests\Feature;

use App\Enums\AdminScreen;
use App\Models\AdminRole;
use App\Models\OrderSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class StripeSettingTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const PUBLISHABLE = 'pk_test_51AbcDEFghiJKLmnoPQR';

    private const SECRET = 'sk_test_51AbcDEFghiJKLmnoPQRstu';

    private const WEBHOOK = 'whsec_TestWebhookSecret123456';

    private function saveKeys(?string $publishable, ?string $secret): void
    {
        $settings = OrderSetting::current();
        $settings->stripe_publishable_key = $publishable;
        $settings->stripe_secret_key = $secret;
        $settings->stripe_webhook_secret = self::WEBHOOK;
        $settings->save();
    }

    public function test_settings_hub_and_form_show_unregistered_keys(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('admin.settings.index'))->assertInertia(fn (Assert $page) => $page
            ->where('cards.6.title', '決済代行設定')
            ->where('cards.6.status', "APIキー：未登録\nWebhook署名シークレット：未登録")
            ->where('cards.6.warning', true)
            ->where('cards.6.href', route('admin.settings.stripe.edit', [], false)));

        $this->get(route('admin.settings.stripe.edit'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Settings/Stripe')
            ->where('publishableKey', ['registered' => false, 'mode' => null])
            ->where('secretKey', ['registered' => false, 'mode' => null])
            ->where('webhookSecret', ['registered' => false, 'mode' => null])
            ->where('webhookUrl', route('stripe.webhook'))
            ->where('saveUrl', route('admin.settings.stripe.update', [], false)));
    }

    public function test_keys_are_encrypted_in_database_and_never_sent_to_the_screen(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->put(route('admin.settings.stripe.update'), ['stripe_publishable_key' => ' '.self::PUBLISHABLE.' ', 'stripe_secret_key' => self::SECRET, 'stripe_webhook_secret' => self::WEBHOOK])
            ->assertRedirect(route('admin.settings.stripe.edit'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'StripeのAPIキーを保存しました。');

        $raw = DB::table('order_settings')->where('id', 1)->first();
        $this->assertStringNotContainsString(self::SECRET, $raw->stripe_secret_key);
        $this->assertStringNotContainsString(self::PUBLISHABLE, $raw->stripe_publishable_key);
        $this->assertStringNotContainsString(self::WEBHOOK, $raw->stripe_webhook_secret);
        $this->assertSame(self::SECRET, decrypt($raw->stripe_secret_key, false));
        $this->assertSame(self::WEBHOOK, OrderSetting::current()->stripe_webhook_secret);
        $this->assertSame(self::PUBLISHABLE, OrderSetting::current()->stripe_publishable_key);
        $this->assertSame($admin->id, (int) $raw->stripe_keys_updated_by);

        $edit = $this->get(route('admin.settings.stripe.edit'));
        $edit->assertInertia(fn (Assert $page) => $page
            ->where('publishableKey', ['registered' => true, 'mode' => 'test'])
            ->where('secretKey', ['registered' => true, 'mode' => 'test'])
            ->where('webhookSecret', ['registered' => true, 'mode' => null])
            ->whereType('updatedAt', 'string'));
        $this->assertStringNotContainsString(self::SECRET, $edit->getContent());
        $this->assertStringNotContainsString(self::PUBLISHABLE, $edit->getContent());
        $this->assertStringNotContainsString(self::WEBHOOK, $edit->getContent());

        $hub = $this->get(route('admin.settings.index'));
        $hub->assertInertia(fn (Assert $page) => $page->where('cards.6.status', "APIキー：登録済み（テストモード）\nWebhook署名シークレット：登録済み")->where('cards.6.warning', false));
        $this->assertStringNotContainsString(self::SECRET, $hub->getContent());
        $this->assertArrayNotHasKey('stripe_secret_key', OrderSetting::current()->toArray());
    }

    public function test_blank_fields_keep_registered_keys(): void
    {
        $this->saveKeys(self::PUBLISHABLE, self::SECRET);

        $this->actingAs(User::factory()->admin()->create())
            ->put(route('admin.settings.stripe.update'), ['stripe_publishable_key' => '', 'stripe_secret_key' => 'sk_test_ReplacedSecretKey123'])
            ->assertSessionHasNoErrors();

        $settings = OrderSetting::current();
        $this->assertSame(self::PUBLISHABLE, $settings->stripe_publishable_key);
        $this->assertSame('sk_test_ReplacedSecretKey123', $settings->stripe_secret_key);
    }

    public function test_saving_with_nothing_registered_and_blank_fields_is_rejected(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->put(route('admin.settings.stripe.update'), ['stripe_publishable_key' => '', 'stripe_secret_key' => ''])
            ->assertSessionHasErrors(['stripe_secret_key' => 'APIキーを入力してください。']);
    }

    public function test_test_and_live_keys_cannot_be_mixed_including_registered_keys(): void
    {
        $this->saveKeys(self::PUBLISHABLE, self::SECRET);

        $this->actingAs(User::factory()->admin()->create())
            ->put(route('admin.settings.stripe.update'), ['stripe_secret_key' => 'sk_live_51AbcDEFghiJKLmnoPQRstu'])
            ->assertSessionHasErrors('stripe_secret_key');

        $this->assertSame(self::SECRET, OrderSetting::current()->stripe_secret_key);
    }

    #[TestWith(['stripe_publishable_key', 'sk_test_51AbcDEFghiJKLmnoPQR'])]
    #[TestWith(['stripe_publishable_key', 'pk_test_short'])]
    #[TestWith(['stripe_secret_key', 'pk_test_51AbcDEFghiJKLmnoPQR'])]
    #[TestWith(['stripe_secret_key', 'sk_test_abc<script>xyz123'])]
    #[TestWith(['stripe_secret_key', ['sk_test_51AbcDEFghiJKLmnoPQR']])]
    #[TestWith(['stripe_webhook_secret', 'sk_test_51AbcDEFghiJKLmnoPQR'])]
    public function test_invalid_keys_are_rejected_and_not_flashed_to_the_session(string $field, mixed $value): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->put(route('admin.settings.stripe.update'), [$field => $value])
            ->assertSessionHasErrors($field)
            ->assertSessionMissing('_old_input.'.$field);

        $this->assertNull(OrderSetting::find(1)?->{$field});
    }

    public function test_admin_can_delete_registered_keys(): void
    {
        $this->saveKeys(self::PUBLISHABLE, self::SECRET);

        $this->actingAs(User::factory()->admin()->create())
            ->delete(route('admin.settings.stripe.destroy'))
            ->assertRedirect(route('admin.settings.stripe.edit'))
            ->assertSessionHas('status', 'StripeのAPIキーを削除しました。');

        $settings = OrderSetting::current();
        $this->assertNull($settings->stripe_publishable_key);
        $this->assertNull($settings->stripe_secret_key);
        $this->assertNull($settings->stripe_webhook_secret);
    }

    public function test_staff_even_with_settings_screen_cannot_use_stripe_settings(): void
    {
        $this->saveKeys(self::PUBLISHABLE, self::SECRET);
        $staff = User::factory()->staff(AdminRole::factory()->screens([AdminScreen::Settings])->create())->create();

        $this->actingAs($staff);
        $this->get(route('admin.settings.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->has('cards', 5));
        $this->get(route('admin.settings.stripe.edit'))->assertForbidden();
        $this->put(route('admin.settings.stripe.update'), ['stripe_secret_key' => 'sk_test_StaffChangedKey1234'])->assertForbidden();
        $this->delete(route('admin.settings.stripe.destroy'))->assertForbidden();

        $this->assertSame(self::SECRET, OrderSetting::current()->stripe_secret_key);
    }
}
