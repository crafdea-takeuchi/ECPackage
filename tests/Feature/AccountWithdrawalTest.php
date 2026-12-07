<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AccountWithdrawalTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_guest_cannot_access_withdrawal(): void
    {
        $this->get('/account/withdrawal')->assertRedirect('/login');
        $this->get('/account/withdrawal/confirm')->assertRedirect('/login');
        $this->delete('/account/withdrawal')->assertRedirect('/login');
    }

    public function test_customer_can_open_both_withdrawal_steps_even_before_email_verification(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->get('/account/withdrawal')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Account/Withdrawal'));

        $this->get('/account/withdrawal/confirm')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Account/WithdrawalConfirm'));
    }

    public function test_administrator_cannot_use_customer_withdrawal(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/account/withdrawal')->assertForbidden();
        $this->get('/account/withdrawal/confirm')->assertForbidden();
        $this->delete('/account/withdrawal', [
            'password' => 'password',
            'confirmation' => true,
        ])->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $admin->id, 'deleted_at' => null]);
        $this->assertAuthenticatedAs($admin);
    }

    public function test_password_and_confirmation_are_required_for_withdrawal(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from('/account/withdrawal/confirm')
            ->delete('/account/withdrawal', [
                'password' => 'incorrect',
                'confirmation' => false,
            ])
            ->assertRedirect('/account/withdrawal/confirm')
            ->assertSessionHasErrors([
                'password' => '現在のパスワードが正しくありません。',
                'confirmation' => '退会に同意してください。',
            ]);

        $this->assertDatabaseHas('users', ['id' => $user->id, 'deleted_at' => null]);
        $this->assertAuthenticatedAs($user);
    }

    public function test_customer_can_withdraw_while_business_history_is_preserved(): void
    {
        $user = User::factory()->create(['email' => 'withdrawn@example.test']);
        $admin = User::factory()->admin()->create();
        $order = Order::factory()->create([
            'customer_id' => $user->id,
            'created_by' => $admin->id,
        ]);
        DB::table('sessions')->insert([
            'id' => 'other-customer-session',
            'user_id' => $user->id,
            'payload' => '',
            'last_activity' => time(),
        ]);
        DB::table('password_reset_tokens')->insert([
            'email' => $user->email,
            'token' => 'unused-token',
            'created_at' => now(),
        ]);

        $this->actingAs($user)
            ->delete('/account/withdrawal', [
                'password' => 'password',
                'confirmation' => true,
            ])
            ->assertRedirect('/')
            ->assertSessionHas('status', '退会手続きが完了しました。');

        $this->assertGuest();
        $this->assertSoftDeleted('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('sessions', ['id' => 'other-customer-session']);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'customer_id' => $user->id]);
        $this->assertSame($user->id, $order->fresh()->customer->id);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->post('/register', [
            'name' => '再登録',
            'name_kana' => 'サイトウロク',
            'email' => $user->email,
            'password' => 'Example-pass123',
            'password_confirmation' => 'Example-pass123',
        ])->assertSessionHasNoErrors();
        $this->assertNotSame($user->id, User::where('email', $user->email)->sole()->id);
        $this->assertSame($user->id, $order->fresh()->customer->id);
    }
}
