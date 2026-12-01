<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AdminScreen;
use App\Http\Controllers\Controller;
use App\Http\Requests\AdminRoleRequest;
use App\Models\AdminRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AdminRoleController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/Settings/Roles/Index', [
            'roles' => AdminRole::query()->withCount('users')->orderBy('name')->get()
                ->map(fn (AdminRole $role): array => [
                    'id' => $role->id,
                    'name' => $role->name,
                    'users_count' => $role->users_count,
                    'screens' => array_map(fn (AdminScreen $screen): string => $screen->label(), $role->allowedScreens()),
                ]),
            'screenCount' => count(AdminScreen::cases()),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Admin/Settings/Roles/Form', ['role' => null, 'screens' => AdminScreen::options()]);
    }

    public function edit(AdminRole $role): Response
    {
        return Inertia::render('Admin/Settings/Roles/Form', [
            'role' => [...$role->only('id', 'name', 'lock_version'), 'screens' => array_map(fn (AdminScreen $screen): string => $screen->value, $role->allowedScreens()), 'users_count' => $role->users()->count()],
            'screens' => AdminScreen::options(),
        ]);
    }

    public function store(AdminRoleRequest $request): RedirectResponse
    {
        AdminRole::create($request->safe()->only(['name', 'screens']));

        return to_route('admin.settings.roles.index')->with('status', '権限ロールを作成しました。');
    }

    public function update(AdminRoleRequest $request, AdminRole $role): RedirectResponse
    {
        DB::transaction(function () use ($request, $role): void {
            $current = AdminRole::query()->lockForUpdate()->findOrFail($role->id);
            if ($current->lock_version !== (int) $request->validated('lock_version')) {
                throw ValidationException::withMessages(['lock_version' => '別の画面で更新されています。再読み込みして内容を確認してください。']);
            }
            $current->fill($request->safe()->only(['name', 'screens']));
            $current->lock_version++;
            $current->save();
        });

        return to_route('admin.settings.roles.index')->with('status', '権限ロールを保存しました。');
    }

    public function destroy(AdminRole $role): RedirectResponse
    {
        DB::transaction(function () use ($role): void {
            $current = AdminRole::query()->lockForUpdate()->findOrFail($role->id);
            if ($current->users()->exists()) {
                throw ValidationException::withMessages(['role' => 'このロールを割り当てているアカウントがあるため削除できません。']);
            }
            $current->delete();
        });

        return to_route('admin.settings.roles.index')->with('status', '権限ロールを削除しました。');
    }
}
