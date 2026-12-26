<?php

namespace Tests\Feature;

use App\Enums\AdminScreen;
use App\Models\AdminRole;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class AdminRoleManagementTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @param  list<AdminScreen>  $screens
     */
    private function staff(array $screens): User
    {
        return User::factory()->staff(AdminRole::factory()->screens($screens)->create())->create();
    }

    /**
     * @return array{name: string, name_kana: string, email: string, password: string, password_confirmation: string}
     */
    private function account(): array
    {
        return ['name' => '山田 花子', 'name_kana' => 'ヤマダ ハナコ', 'email' => 'hanako@example.com', 'password' => 'password1234', 'password_confirmation' => 'password1234'];
    }

    public function test_settings_hub_links_to_role_settings_for_admins(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('admin.settings.index'))->assertInertia(fn (Assert $page) => $page
            ->where('cards.5.title', '権限設定')
            ->where('cards.5.status', '登録済みのロール：なし（管理者・お客様のみ）')
            ->where('cards.5.href', route('admin.settings.roles.index', [], false)));

        $this->get(route('admin.settings.roles.create'))->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Settings/Roles/Form')
            ->where('role', null)
            ->has('screens', count(AdminScreen::cases()))
            ->where('screens.0', ['value' => 'products', 'label' => '販売商品', 'group' => '商品登録・管理']));
    }

    public function test_admin_creates_role_with_accessible_screens(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->post(route('admin.settings.roles.store'), ['name' => '  出荷担当 ', 'screens' => ['shipments', 'orders']])
            ->assertRedirect(route('admin.settings.roles.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', '権限ロールを作成しました。');

        $role = AdminRole::sole();
        $this->assertSame('出荷担当', $role->name);
        $this->assertTrue($role->allows(AdminScreen::Orders));
        $this->assertFalse($role->allows(AdminScreen::Products));

        $this->get(route('admin.settings.roles.index'))->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Settings/Roles/Index')
            ->where('roles.0.name', '出荷担当')
            ->where('roles.0.screens', ['注文', '発送'])
            ->where('roles.0.users_count', 0));
    }

    #[TestWith([['name' => '', 'screens' => ['orders']], 'name'])]
    #[TestWith([['name' => '管理者', 'screens' => ['orders']], 'name'])]
    #[TestWith([['name' => '出荷担当', 'screens' => []], 'screens'])]
    #[TestWith([['name' => '出荷担当', 'screens' => ['roles']], 'screens.0'])]
    #[TestWith([['name' => '出荷担当', 'screens' => ['orders', 'orders']], 'screens.0'])]
    public function test_invalid_role_is_rejected(array $input, string $field): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->post(route('admin.settings.roles.store'), $input)
            ->assertSessionHasErrors($field);

        $this->assertSame(0, AdminRole::count());
    }

    public function test_role_name_must_be_unique(): void
    {
        AdminRole::factory()->create(['name' => '出荷担当']);

        $this->actingAs(User::factory()->admin()->create())
            ->post(route('admin.settings.roles.store'), ['name' => '出荷担当', 'screens' => ['orders']])
            ->assertSessionHasErrors(['name' => '同じ名前のロールがすでに登録されています。']);
    }

    public function test_admin_updates_role_and_stale_form_is_rejected(): void
    {
        $role = AdminRole::factory()->screens([AdminScreen::Orders])->create(['name' => '注文担当']);
        $this->actingAs(User::factory()->admin()->create());

        $this->put(route('admin.settings.roles.update', $role), ['name' => '注文担当', 'screens' => ['orders', 'backorders'], 'lock_version' => 0])
            ->assertRedirect(route('admin.settings.roles.index'))->assertSessionHasNoErrors();
        $this->assertTrue($role->refresh()->allows(AdminScreen::Backorders));
        $this->assertSame(1, $role->lock_version);

        $this->put(route('admin.settings.roles.update', $role), ['name' => '別名', 'screens' => ['orders'], 'lock_version' => 0])
            ->assertSessionHasErrors('lock_version');
        $this->assertSame('注文担当', $role->refresh()->name);
    }

    public function test_only_unassigned_role_can_be_deleted(): void
    {
        $assigned = AdminRole::factory()->create();
        User::factory()->staff($assigned)->create();
        $unused = AdminRole::factory()->create();
        $this->actingAs(User::factory()->admin()->create());

        $this->delete(route('admin.settings.roles.destroy', $assigned))
            ->assertSessionHasErrors(['role' => 'このロールを割り当てているアカウントがあるため削除できません。']);
        $this->delete(route('admin.settings.roles.destroy', $unused))
            ->assertRedirect(route('admin.settings.roles.index'))->assertSessionHas('status', '権限ロールを削除しました。');

        $this->assertModelExists($assigned);
        $this->assertModelMissing($unused);
    }

    public function test_staff_can_use_only_allowed_screens(): void
    {
        $this->actingAs($this->staff([AdminScreen::Orders, AdminScreen::Shipments]));

        $this->get('/admin/orders')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.adminScreens', ['orders', 'shipments'])
                ->where('adminSettingsUrl', null)
                ->where('googleAnalyticsId', null));
        $this->get('/admin/shipments')->assertOk();
        $this->get('/admin/products')->assertForbidden();
        $this->get('/admin/purchase-receipts/csv-imports')->assertForbidden();
        $this->post('/admin/categories', ['name' => '野菜'])->assertForbidden();
        $this->get('/admin/settings')->assertForbidden();
        $this->get('/admin/users/create')->assertForbidden();
        $this->get('/admin')->assertRedirect('/admin/orders');
    }

    public function test_staff_with_settings_screen_cannot_manage_roles(): void
    {
        $role = AdminRole::factory()->create();
        $this->actingAs($this->staff([AdminScreen::Settings]));

        $this->get(route('admin.settings.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('cards', 5));
        $this->get(route('admin.settings.roles.index'))->assertForbidden();
        $this->post(route('admin.settings.roles.store'), ['name' => '全権', 'screens' => ['users']])->assertForbidden();
        $this->put(route('admin.settings.roles.update', $role), ['name' => '全権', 'screens' => ['users'], 'lock_version' => 0])->assertForbidden();
        $this->delete(route('admin.settings.roles.destroy', $role))->assertForbidden();
        $this->assertModelExists($role);
        $this->assertDatabaseMissing('admin_roles', ['name' => '全権']);
    }

    public function test_customers_and_guests_cannot_open_role_settings(): void
    {
        $this->get(route('admin.settings.roles.index'))->assertRedirect('/admin/login');
        $this->actingAs(User::factory()->create())->get(route('admin.settings.roles.index'))->assertForbidden();
    }

    public function test_staff_signs_in_from_admin_login_and_lands_on_first_allowed_screen(): void
    {
        $staff = $this->staff([AdminScreen::Shipments, AdminScreen::Suppliers]);

        $this->post('/admin/login', ['email' => $staff->email, 'password' => 'password'])->assertRedirect('/admin');
        $this->get('/admin')->assertRedirect('/admin/suppliers');
    }

    public function test_staff_cannot_shop_as_customer(): void
    {
        $this->actingAs($this->staff([AdminScreen::Orders]))->get('/orders')->assertForbidden();
    }

    public function test_admin_creates_staff_account_with_role(): void
    {
        $role = AdminRole::factory()->create(['name' => '出荷担当']);
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('admin.users.create'))->assertInertia(fn (Assert $page) => $page
            ->component('Admin/CreateUser')
            ->where('canCreateAdmin', true)
            ->where('adminRoles', [['id' => $role->id, 'name' => '出荷担当']]));

        $this->post(route('admin.users.store'), [...$this->account(), 'role' => 'staff', 'admin_role_id' => $role->id])
            ->assertRedirect(route('admin.dashboard'))->assertSessionHasNoErrors();

        $user = User::where('email', 'hanako@example.com')->sole();
        $this->assertSame('staff', $user->role);
        $this->assertTrue($user->adminRole->is($role));
        $this->get(route('admin.users.settings-index'))->assertInertia(fn (Assert $page) => $page
            ->where('users.data.0.role_label', '出荷担当')
            ->where('counts.staff', 1));
    }

    #[TestWith([['role' => 'staff'], 'admin_role_id'])]
    #[TestWith([['role' => 'staff', 'admin_role_id' => 999], 'admin_role_id'])]
    #[TestWith([['role' => 'customer', 'admin_role_id' => 'ROLE'], 'admin_role_id'])]
    public function test_staff_account_requires_existing_role(array $input, string $field): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->post(route('admin.users.store'), [...$this->account(), ...$input])
            ->assertSessionHasErrors($field);

        $this->assertDatabaseMissing('users', ['email' => 'hanako@example.com']);
    }

    public function test_staff_with_account_screen_cannot_create_admin(): void
    {
        $role = AdminRole::factory()->create();
        $this->actingAs($this->staff([AdminScreen::Accounts]));

        $this->get(route('admin.users.create'))->assertInertia(fn (Assert $page) => $page->where('canCreateAdmin', false));
        $this->post(route('admin.users.store'), [...$this->account(), 'role' => 'admin'])->assertSessionHasErrors('role');
        $this->assertDatabaseMissing('users', ['email' => 'hanako@example.com']);

        $this->post(route('admin.users.store'), [...$this->account(), 'role' => 'staff', 'admin_role_id' => $role->id])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'hanako@example.com', 'role' => 'staff']);
    }

    public function test_staff_with_account_screen_cannot_delete_or_reset_admin_accounts(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = User::factory()->create();
        $this->actingAs($this->staff([AdminScreen::Accounts]));

        $this->post(route('admin.users.password-reset', $admin))->assertForbidden();
        $this->delete(route('admin.users.destroy', $admin))->assertForbidden();
        $this->assertNotSoftDeleted($admin);
        $this->assertNull($admin->refresh()->admin_password_reset_sent_at);

        $this->delete(route('admin.users.destroy', $customer))->assertRedirect(route('admin.users.settings-index'));
        $this->assertSoftDeleted($customer);
    }

    public function test_staff_cannot_withdraw_like_a_customer(): void
    {
        $this->actingAs($this->staff([AdminScreen::Orders]))->get('/account/withdrawal')->assertForbidden();
    }
}
