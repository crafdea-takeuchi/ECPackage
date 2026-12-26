<?php

namespace Tests\Feature;

use App\Models\AdminRole;
use App\Models\Order;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function account(): array
    {
        return ['name' => 'テスト利用者', 'name_kana' => 'ﾃｽﾄ ﾕｰｻﾞｰ', 'email' => 'new@example.test', 'password' => 'Example-pass123', 'password_confirmation' => 'Example-pass123'];
    }

    #[TestWith(['/login', 'Auth/Login'])]
    #[TestWith(['/admin/login', 'Auth/Login'])]
    #[TestWith(['/register', 'Auth/Register'])]
    #[TestWith(['/forgot-password', 'Auth/ForgotPassword'])]
    public function test_guest_pages_render(string $url, string $component): void
    {
        $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->component($component));
    }

    public function test_customer_registration_hashes_password_and_sends_verification(): void
    {
        Notification::fake();
        $this->post('/register', $this->account())->assertRedirect('/email/verify');
        $user = User::where('email', 'new@example.test')->firstOrFail();
        $this->assertSame('customer', $user->role);
        $this->assertSame('テスト ユーザー', $user->name_kana);
        $this->assertNull($user->email_verified_at);
        $this->assertTrue(Hash::check('Example-pass123', $user->password));
        $this->assertAuthenticatedAs($user);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_public_registration_cannot_assign_admin_role(): void
    {
        $this->post('/register', [...$this->account(), 'role' => 'admin'])->assertSessionHasErrors('role');
        $this->assertDatabaseCount('users', 0);
        $this->assertGuest();
    }

    public function test_registration_rejects_duplicate_email_and_invalid_password(): void
    {
        User::factory()->create(['email' => 'new@example.test']);
        $this->post('/register', [...$this->account(), 'name_kana' => 'てすとゆーざー', 'password' => 'short'])->assertSessionHasErrors(['email', 'name_kana', 'password']);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_missing_registration_fields_have_japanese_errors(): void
    {
        $this->post('/register', [])->assertSessionHasErrors(['name' => 'お名前を入力してください。', 'name_kana' => 'フリガナを入力してください。', 'email' => 'メールアドレスを入力してください。', 'password' => 'パスワードを入力してください。']);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_customer_logs_in_to_home_and_can_log_out(): void
    {
        $user = User::factory()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_invalid_password_does_not_authenticate(): void
    {
        $user = User::factory()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'incorrect'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_customer_cannot_use_admin_login(): void
    {
        $user = User::factory()->create();
        $this->post('/admin/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    #[TestWith(['/login'])]
    #[TestWith(['/admin/login'])]
    public function test_admin_lands_on_dashboard_and_can_visit_home(string $url): void
    {
        $user = User::factory()->admin()->create();
        $this->post($url, ['email' => $user->email, 'password' => 'password'])->assertRedirect('/admin');
        $this->get('/admin')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Dashboard')
            ->where('users.total', 0)
            ->where('auth.user.id', $user->id)
            ->missing('auth.user.password'));
        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Home')->where('auth.user.role', 'admin')->missing('auth.user.password'));
    }

    /**
     * @param  array<string, string>  $query
     * @return list<int>
     */
    private function listedAccountIds(array $query = []): array
    {
        $ids = [];
        $this->get('/admin/settings/accounts?'.http_build_query($query))->assertOk()->assertInertia(function (Assert $page) use (&$ids): void {
            $ids = collect($page->toArray()['props']['users']['data'])->pluck('id')->sort()->values()->all();
        });

        return $ids;
    }

    public function test_customer_list_excludes_admin_and_staff_even_with_role_filters(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->staff()->create();
        $customer = User::factory()->create();

        $this->actingAs($admin);
        foreach (['/admin', '/admin?role=all', '/admin?role=admin'] as $url) {
            $this->get($url)->assertInertia(fn (Assert $page) => $page->component('Admin/Dashboard')
                ->where('users.total', 1)
                ->where('users.data.0.id', $customer->id)
                ->where('users.data.0.role', 'customer'));
        }
    }

    public function test_account_list_hides_customers_unless_requested(): void
    {
        $admin = User::factory()->admin()->create();
        $staff = User::factory()->staff()->create();
        $customer = User::factory()->create();

        $this->actingAs($admin)->get('/admin/settings/accounts')->assertInertia(fn (Assert $page) => $page
            ->where('filters.role', null)
            ->where('users.total', 2)
            ->where('counts.all', 3)
            ->where('counts.customers', 1));
        $this->assertSame([$admin->id, $staff->id], $this->listedAccountIds());
        $this->assertSame([$admin->id, $staff->id, $customer->id], $this->listedAccountIds(['role' => 'all']));
    }

    public function test_account_list_can_be_filtered_by_keyword_role_and_verification(): void
    {
        $shipping = AdminRole::factory()->create(['name' => '出荷担当']);
        $warehouse = AdminRole::factory()->create(['name' => '倉庫担当']);
        $admin = User::factory()->admin()->create(['name' => '管理 太郎', 'email' => 'boss@example.test']);
        $shipper = User::factory()->staff($shipping)->create(['name' => '出荷 花子', 'name_kana' => 'シュッカ ハナコ']);
        $keeper = User::factory()->staff($warehouse)->unverified()->create(['name' => '倉庫 次郎']);
        $customer = User::factory()->create(['name' => '山田 花子', 'email' => 'yamada@example.test']);

        $this->actingAs($admin);
        $this->assertSame([$shipper->id], $this->listedAccountIds(['q' => 'ハナコ']));
        $this->assertSame([$shipper->id, $customer->id], $this->listedAccountIds(['q' => '花子', 'role' => 'all']));
        $this->assertSame([], $this->listedAccountIds(['q' => 'yamada@']));
        $this->assertSame([$customer->id], $this->listedAccountIds(['q' => 'yamada@', 'role' => 'customer']));
        $this->assertSame([$customer->id], $this->listedAccountIds(['role' => 'customer']));
        $this->assertSame([$admin->id], $this->listedAccountIds(['role' => 'admin']));
        $this->assertSame([$shipper->id, $keeper->id], $this->listedAccountIds(['role' => 'staff']));
        $this->assertSame([$keeper->id], $this->listedAccountIds(['admin_role_id' => (string) $warehouse->id]));
        $this->assertSame([$keeper->id], $this->listedAccountIds(['verified' => 'unverified']));
        $this->assertSame([$admin->id, $shipper->id, $customer->id], $this->listedAccountIds(['role' => 'all', 'verified' => 'verified']));

        $this->get('/admin/settings/accounts?q=%E8%8A%B1%E5%AD%90&role=all')->assertInertia(fn (Assert $page) => $page
            ->where('filters', ['q' => '花子', 'role' => 'all', 'admin_role_id' => null, 'verified' => null])
            ->has('adminRoles', 2));
    }

    public function test_account_list_rejects_unknown_filters(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->get('/admin/settings/accounts?role=owner')->assertSessionHasErrors('role');
        $this->get('/admin/settings/accounts?admin_role_id=999')->assertSessionHasErrors('admin_role_id');
        $this->get('/admin/settings/accounts?verified=maybe')->assertSessionHasErrors('verified');
    }

    public function test_guests_and_customers_cannot_access_admin_routes(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->post('/admin/users', $this->account())->assertRedirect('/admin/login');
        $customer = User::factory()->create();
        $this->actingAs($customer)->get('/admin')->assertForbidden();
        $this->get('/admin/users/create')->assertForbidden();
        $this->post('/admin/users', [...$this->account(), 'role' => 'admin'])->assertForbidden();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_gate_allows_only_administrators(): void
    {
        $this->assertFalse(Gate::forUser(User::factory()->create())->allows('access-admin'));
        $this->assertTrue(Gate::forUser(User::factory()->admin()->create())->allows('access-admin'));
    }

    public function test_unverified_admin_must_verify_before_admin_operations(): void
    {
        $this->actingAs(User::factory()->admin()->unverified()->create())->get('/admin')->assertRedirect('/email/verify');
        $this->post('/admin/users', [...$this->account(), 'role' => 'admin'])->assertRedirect('/email/verify');
        $this->assertDatabaseCount('users', 1);
    }

    #[TestWith(['customer'])]
    #[TestWith(['admin'])]
    public function test_admin_can_create_accounts_without_changing_own_session(string $role): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post('/admin/users', [...$this->account(), 'role' => $role])->assertRedirect('/admin');
        $user = User::where('email', 'new@example.test')->firstOrFail();
        $this->assertSame($role, $user->role);
        $this->assertSame('テスト ユーザー', $user->name_kana);
        $this->assertNotNull($user->email_verified_at);
        $this->assertAuthenticatedAs($admin);
        Notification::assertNotSentTo($user, VerifyEmail::class);
    }

    public function test_invalid_admin_role_does_not_create_account(): void
    {
        $this->actingAs(User::factory()->admin()->create())->post('/admin/users', [...$this->account(), 'role' => 'superuser'])->assertSessionHasErrors('role');
        $this->assertDatabaseCount('users', 1);
    }

    public function test_only_verified_admin_can_send_password_reset_mail_from_account_list(): void
    {
        Notification::fake();
        $target = User::factory()->create();

        $this->post(route('admin.users.password-reset', $target))->assertRedirect('/admin/login');

        $this->actingAs(User::factory()->create())
            ->post(route('admin.users.password-reset', $target))
            ->assertForbidden();

        $this->actingAs(User::factory()->admin()->unverified()->create())
            ->post(route('admin.users.password-reset', $target))
            ->assertRedirect('/email/verify');

        Notification::assertNothingSent();
    }

    public function test_admin_can_send_password_reset_mail_from_account_list(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        $target = User::factory()->create(['name' => '再設定対象']);

        $this->actingAs($admin)
            ->post(route('admin.users.password-reset', $target))
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', '再設定対象さんへパスワード再設定メールを送信しました。');

        Notification::assertSentTo($target, ResetPassword::class, function (ResetPassword $notification) use ($target): bool {
            return Password::tokenExists($target, $notification->token);
        });
        Notification::assertNotSentTo($admin, ResetPassword::class);
        $this->assertNotNull($target->fresh()->admin_password_reset_sent_at);

        $this->get('/admin?role=customer')->assertInertia(fn (Assert $page) => $page
            ->where('users.data.0.id', $target->id)
            ->where('users.data.0.admin_password_reset_sent_at', fn (mixed $value): bool => is_string($value) && $value !== ''));
    }

    public function test_deleted_account_cannot_receive_password_reset_mail_from_account_list(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        $target = User::factory()->create();
        $target->delete();

        $this->actingAs($admin)
            ->post('/admin/users/'.$target->id.'/password-reset')
            ->assertNotFound();

        Notification::assertNothingSent();
    }

    public function test_only_verified_admin_can_delete_accounts(): void
    {
        $target = User::factory()->create();

        $this->delete('/admin/users/'.$target->id)->assertRedirect('/admin/login');

        $this->actingAs(User::factory()->create())
            ->delete('/admin/users/'.$target->id)
            ->assertForbidden();

        $this->actingAs(User::factory()->admin()->unverified()->create())
            ->delete('/admin/users/'.$target->id)
            ->assertRedirect('/email/verify');

        $this->assertDatabaseHas('users', ['id' => $target->id]);
    }

    public function test_deleting_account_returns_to_filtered_account_list(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->create(['name' => '山田 花子']);
        $listUrl = '/admin?q=%E5%B1%B1%E7%94%B0&role=customer';

        $this->actingAs($admin)
            ->from($listUrl)
            ->delete('/admin/users/'.$target->id)
            ->assertRedirect($listUrl)
            ->assertSessionHas('status', 'アカウントを削除しました。');

        $this->assertSoftDeleted('users', ['id' => $target->id]);
    }

    public function test_admin_can_soft_delete_account_and_disable_authentication(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->create(['email' => 'deleted@example.test']);
        DB::table('sessions')->insert(['id' => 'target-session', 'user_id' => $target->id, 'payload' => '', 'last_activity' => time()]);
        DB::table('password_reset_tokens')->insert(['email' => $target->email, 'token' => 'token', 'created_at' => now()]);

        $this->actingAs($admin)
            ->delete('/admin/users/'.$target->id)
            ->assertRedirect('/admin/settings/accounts')
            ->assertSessionHas('status', 'アカウントを削除しました。');

        $this->assertSoftDeleted('users', ['id' => $target->id]);
        $this->assertNull(User::find($target->id));
        $this->assertNotNull(User::withTrashed()->find($target->id));
        $this->assertDatabaseMissing('sessions', ['id' => 'target-session']);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $target->email]);
        $this->assertAuthenticatedAs($admin);
        $this->get('/admin/settings/accounts')->assertInertia(fn (Assert $page) => $page
            ->where('counts.all', 1)
            ->where('users.total', 1)
            ->where('users.data.0.id', $admin->id));

        $this->post('/logout')->assertRedirect('/');
        $this->post('/login', ['email' => $target->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_email_of_deleted_account_can_be_used_for_new_accounts(): void
    {
        $admin = User::factory()->admin()->create();
        $deleted = User::factory()->create(['email' => 'reuse@example.test']);
        $deleted->delete();

        $this->actingAs($admin)
            ->post(route('admin.users.store'), [...$this->account(), 'email' => 'reuse@example.test', 'role' => 'customer'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.dashboard'));

        $recreated = User::where('email', 'reuse@example.test')->sole();
        $this->assertNotSame($deleted->id, $recreated->id);
        $this->assertSoftDeleted('users', ['id' => $deleted->id, 'email' => 'reuse@example.test']);

        $this->post(route('admin.users.store'), [...$this->account(), 'email' => 'reuse@example.test', 'role' => 'customer'])
            ->assertSessionHasErrors('email');

        $recreated->delete();
        $this->post('/logout');
        $this->post('/register', [...$this->account(), 'email' => 'reuse@example.test'])
            ->assertSessionHasNoErrors();
        $this->assertSame(3, User::withTrashed()->where('email', 'reuse@example.test')->count());
        $this->assertSame(1, User::where('email', 'reuse@example.test')->count());
    }

    public function test_database_rejects_duplicate_email_among_active_accounts_only(): void
    {
        $first = User::factory()->create(['email' => 'unique@example.test']);

        try {
            User::factory()->create(['email' => 'unique@example.test']);
            $this->fail('削除されていないアカウント同士でメールアドレスが重複しました。');
        } catch (UniqueConstraintViolationException) {
            $this->assertSame(1, User::where('email', 'unique@example.test')->count());
        }

        $first->delete();
        User::factory()->create(['email' => 'unique@example.test']);
        $this->assertSame(2, User::withTrashed()->where('email', 'unique@example.test')->count());
    }

    public function test_admin_cannot_delete_their_own_account(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->delete('/admin/users/'.$admin->id)
            ->assertSessionHasErrors(['user' => '現在ログイン中のアカウントは削除できません。']);

        $this->assertDatabaseHas('users', ['id' => $admin->id]);
        $this->assertAuthenticatedAs($admin);
    }

    public function test_account_with_business_history_is_soft_deleted_and_history_keeps_user(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->create();
        $order = Order::factory()->create(['customer_id' => $target->id, 'created_by' => $admin->id]);
        DB::table('sessions')->insert(['id' => 'target-history-session', 'user_id' => $target->id, 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($admin)
            ->delete('/admin/users/'.$target->id)
            ->assertRedirect('/admin/settings/accounts')
            ->assertSessionHasNoErrors();

        $this->assertSoftDeleted('users', ['id' => $target->id]);
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'customer_id' => $target->id]);
        $this->assertDatabaseMissing('sessions', ['id' => 'target-history-session']);
        $this->assertSame($target->id, $order->fresh()->customer->id);

        $this->get('/admin/orders')->assertInertia(fn (Assert $page) => $page
            ->where('orders.data.0.customer.id', $target->id)
            ->where('customers', []));
        $this->get('/admin/orders/'.$order->id.'/edit')->assertInertia(fn (Assert $page) => $page
            ->where('order.customer.id', $target->id)
            ->where('customers.0.id', $target->id));
    }

    public function test_login_attempts_are_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'absent@example.test', 'password' => 'incorrect'])->assertSessionHasErrors('email');
        }
        $this->post('/login', ['email' => 'absent@example.test', 'password' => 'incorrect'])->assertStatus(429);
    }

    public function test_email_can_be_verified_using_signed_link(): void
    {
        $user = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(30), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->actingAs($user)->get($url)->assertRedirect('/');
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_invalid_or_other_users_verification_link_is_rejected(): void
    {
        $user = User::factory()->unverified()->create();
        $other = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(30), ['id' => $other->id, 'hash' => sha1($other->email)]);
        $this->actingAs($user)->get($url)->assertForbidden();
        $this->get('/email/verify/'.$user->id.'/'.sha1($user->email))->assertForbidden();
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertNull($other->fresh()->email_verified_at);
    }

    public function test_unverified_user_can_resend_email(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        $this->actingAs($user)->post('/email/verification-notification')->assertSessionHas('status');
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_recovery_does_not_disclose_whether_email_exists(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $status = '登録されたメールアドレスの場合、再設定用のリンクを送信しました。';
        $this->post('/forgot-password', ['email' => $user->email])->assertSessionHas('status', $status);
        $this->post('/forgot-password', ['email' => 'absent@example.test'])->assertSessionHas('status', $status);
        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_password_reset_changes_password_and_invalidates_sessions(): void
    {
        $user = User::factory()->create();
        DB::table('sessions')->insert(['id' => 'old-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $token = Password::createToken($user);
        $data = ['email' => $user->email, 'token' => $token, 'password' => 'New-password123', 'password_confirmation' => 'New-password123'];
        $this->post('/reset-password', $data)->assertRedirect('/login');
        $this->assertTrue(Hash::check('New-password123', $user->fresh()->password));
        $this->assertDatabaseMissing('sessions', ['id' => 'old-session']);
        $this->post('/reset-password', $data)->assertSessionHasErrors('email');
    }

    public function test_invalid_reset_token_does_not_change_password(): void
    {
        $user = User::factory()->create();
        $this->post('/reset-password', ['email' => $user->email, 'token' => 'invalid', 'password' => 'New-password123', 'password_confirmation' => 'New-password123'])->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_admin_bootstrap_command_creates_admin_with_hidden_password_prompt(): void
    {
        $this->artisan('app:create-admin')
            ->expectsQuestion('管理者のお名前', '管理者')
            ->expectsQuestion('メールアドレス', 'owner@example.test')
            ->expectsQuestion('パスワード（英字と数字を含む12文字以上）', 'Owner-password123')
            ->expectsQuestion('パスワード（確認）', 'Owner-password123')
            ->assertSuccessful();
        $user = User::where('email', 'owner@example.test')->firstOrFail();
        $this->assertSame('admin', $user->role);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(Hash::check('Owner-password123', $user->password));
    }
}
