<?php

namespace Tests\Feature;

use App\Enums\AdminScreen;
use App\Models\AdminRole;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminUserEditTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @return array{name: string, name_kana: string, email: string, role: string, admin_role_id: int|null}
     */
    private function input(array $overrides = []): array
    {
        return ['name' => '山田 花子', 'name_kana' => 'ヤマダ ハナコ', 'email' => 'hanako@example.com', 'role' => 'customer', 'admin_role_id' => null, ...$overrides];
    }

    private function customer(): User
    {
        return User::factory()->create(['name' => '購入 太郎', 'name_kana' => 'コウニュウ タロウ', 'email' => 'taro@example.com', 'password' => Hash::make('password1234')]);
    }

    public function test_account_list_links_to_edit_page_keeping_search_conditions(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = $this->customer();

        $this->actingAs($admin)->get('/admin?role=customer&q=taro&page=1')
            ->assertInertia(fn (Assert $page) => $page->where('users.data.0.edit_url', '/admin/users/'.$customer->id.'/edit?role=customer&q=taro&page=1'));

        $this->get('/admin/users/'.$customer->id.'/edit?q=taro&role=customer&page=1')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/EditUser')
                ->where('account.email', 'taro@example.com')
                ->where('account.name_kana', 'コウニュウ タロウ')
                ->where('account.is_current_user', false)
                ->missing('account.password')
                ->where('updateUrl', '/admin/users/'.$customer->id)
                ->where('listQuery', ['q' => 'taro', 'role' => 'customer', 'page' => '1'])
                ->where('listUrl', '/admin?q=taro&role=customer&page=1'));
    }

    public function test_admin_can_change_name_email_and_role_without_changing_password(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = $this->customer();
        $role = AdminRole::factory()->create();
        DB::table('password_reset_tokens')->insert(['email' => 'taro@example.com', 'token' => 'old', 'created_at' => now()]);

        $this->actingAs($admin)
            ->put('/admin/users/'.$customer->id, [
                ...$this->input(['name' => ' 山田 花子 ', 'name_kana' => 'ﾔﾏﾀﾞ ﾊﾅｺ', 'email' => 'Hanako@Example.com', 'role' => 'staff', 'admin_role_id' => $role->id]),
                'list_query' => ['role' => 'staff', 'q' => 'hanako', 'unknown' => 'x'],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/admin?role=staff&q=hanako')
            ->assertSessionHas('status', 'アカウントを保存しました。');

        $customer->refresh();
        $this->assertSame('山田 花子', $customer->name);
        $this->assertSame('ヤマダ ハナコ', $customer->name_kana);
        $this->assertSame('hanako@example.com', $customer->email);
        $this->assertSame('staff', $customer->role);
        $this->assertSame($role->id, $customer->admin_role_id);
        $this->assertNotNull($customer->email_verified_at);
        $this->assertTrue(Hash::check('password1234', $customer->password));
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'taro@example.com']);
    }

    public function test_changing_role_back_to_customer_clears_the_added_role(): void
    {
        $admin = User::factory()->admin()->create();
        $staff = User::factory()->staff()->create(['email' => 'staff@example.com']);

        $this->actingAs($admin)->put('/admin/users/'.$staff->id, $this->input(['email' => 'staff@example.com']))->assertSessionHasNoErrors();

        $staff->refresh();
        $this->assertSame('customer', $staff->role);
        $this->assertNull($staff->admin_role_id);
    }

    public function test_email_must_stay_unique_among_active_accounts_but_may_keep_its_own(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'admin@example.com']);
        $customer = $this->customer();

        $this->actingAs($admin)->put('/admin/users/'.$customer->id, $this->input(['email' => 'admin@example.com']))
            ->assertSessionHasErrors('email');
        $this->put('/admin/users/'.$customer->id, $this->input(['email' => 'taro@example.com']))
            ->assertSessionHasNoErrors();

        User::factory()->create(['email' => 'withdrawn@example.com'])->delete();
        $this->put('/admin/users/'.$customer->id, $this->input(['email' => 'withdrawn@example.com']))
            ->assertSessionHasNoErrors();
    }

    public function test_password_cannot_be_changed_from_edit(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = $this->customer();

        $this->actingAs($admin)
            ->put('/admin/users/'.$customer->id, [...$this->input(), 'password' => 'newpassword123', 'password_confirmation' => 'newpassword123'])
            ->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('password1234', $customer->fresh()->password));
    }

    public function test_signed_in_admin_can_edit_own_details_but_not_own_role(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'admin@example.com']);

        $this->actingAs($admin)->put('/admin/users/'.$admin->id, $this->input(['email' => 'admin@example.com', 'role' => 'customer']))
            ->assertSessionHasErrors(['role' => '現在ログイン中のアカウントの権限は変更できません。']);
        $this->assertSame('admin', $admin->fresh()->role);

        $this->put('/admin/users/'.$admin->id, $this->input(['email' => 'new-admin@example.com', 'role' => 'admin']))
            ->assertSessionHasNoErrors();
        $this->assertSame('new-admin@example.com', $admin->fresh()->email);
    }

    public function test_staff_cannot_edit_admin_accounts_or_grant_admin_role(): void
    {
        $staff = User::factory()->staff(AdminRole::factory()->screens([AdminScreen::Users])->create())->create();
        $admin = User::factory()->admin()->create(['email' => 'admin@example.com']);
        $customer = $this->customer();

        $this->actingAs($staff)->get('/admin/users/'.$admin->id.'/edit')->assertForbidden();
        $this->put('/admin/users/'.$admin->id, $this->input(['email' => 'admin@example.com']))->assertForbidden();
        $this->assertSame('admin', $admin->fresh()->role);
        $this->put('/admin/users/'.$customer->id, $this->input(['role' => 'admin']))->assertSessionHasErrors('role');
        $this->assertSame('customer', $customer->fresh()->role);

        $this->get('/admin/users/'.$customer->id.'/edit')->assertOk()->assertInertia(fn (Assert $page) => $page->where('canCreateAdmin', false));
    }

    public function test_staff_without_account_screen_and_customers_cannot_edit_accounts(): void
    {
        $customer = $this->customer();
        $other = User::factory()->create();

        $this->actingAs(User::factory()->staff(AdminRole::factory()->screens([AdminScreen::Products])->create())->create())
            ->get('/admin/users/'.$other->id.'/edit')->assertForbidden();
        $this->actingAs($customer)->put('/admin/users/'.$other->id, $this->input())->assertForbidden();
        $this->assertNotSame('hanako@example.com', $other->fresh()->email);
    }

    public function test_deleted_account_cannot_be_edited(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = $this->customer();
        $customer->delete();

        $this->actingAs($admin)->get('/admin/users/'.$customer->id.'/edit')->assertNotFound();
        $this->put('/admin/users/'.$customer->id, $this->input())->assertNotFound();
    }
}
