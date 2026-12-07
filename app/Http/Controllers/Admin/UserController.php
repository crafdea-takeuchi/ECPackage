<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\AccountRequest;
use App\Models\AdminRole;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    /**
     * アカウント一覧。キーワード・ロール・メール確認状態で絞り込める。
     * お客様は件数が多くなるため、ロールを指定しない初期表示では管理者と追加したロールのアカウントだけを出す。
     */
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'role' => ['nullable', Rule::in(['all', 'customer', 'admin', 'staff'])],
            'admin_role_id' => ['nullable', 'integer', Rule::exists('admin_roles', 'id')],
            'verified' => ['nullable', Rule::in(['verified', 'unverified'])],
        ]);
        $term = trim((string) ($filters['q'] ?? ''));
        $role = $filters['role'] ?? null;
        $adminRoleId = isset($filters['admin_role_id']) ? (int) $filters['admin_role_id'] : null;
        $verified = $filters['verified'] ?? null;

        return Inertia::render('Admin/Dashboard', [
            'filters' => ['q' => $term, 'role' => $role, 'admin_role_id' => $adminRoleId, 'verified' => $verified],
            'adminRoles' => AdminRole::query()->orderBy('name')->get(['id', 'name']),
            'users' => User::query()
                ->with('adminRole:id,name')
                ->when($term !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                    ->where('name', 'like', '%'.$term.'%')
                    ->orWhere('name_kana', 'like', '%'.$term.'%')
                    ->orWhere('email', 'like', '%'.$term.'%')))
                ->when($adminRoleId !== null, fn (Builder $query) => $query->where('role', 'staff')->where('admin_role_id', $adminRoleId))
                ->when($adminRoleId === null && in_array($role, ['customer', 'admin', 'staff'], true), fn (Builder $query) => $query->where('role', $role))
                ->when($adminRoleId === null && $role === null, fn (Builder $query) => $query->where('role', '!=', 'customer'))
                ->when($verified === 'verified', fn (Builder $query) => $query->whereNotNull('email_verified_at'))
                ->when($verified === 'unverified', fn (Builder $query) => $query->whereNull('email_verified_at'))
                ->latest('id')
                ->paginate(15)
                ->withQueryString()
                ->through(fn (User $user): array => [
                    ...$user->only('id', 'name', 'name_kana', 'email', 'role', 'email_verified_at', 'admin_password_reset_sent_at'),
                    'role_label' => $user->roleLabel(),
                    'is_current_user' => $user->is($request->user()),
                    'password_reset_url' => route('admin.users.password-reset', $user, false),
                ]),
            'counts' => [
                'all' => User::count(),
                'customers' => User::where('role', 'customer')->count(),
                'admins' => User::where('role', 'admin')->count(),
                'staff' => User::where('role', 'staff')->count(),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Admin/CreateUser', [
            'adminRoles' => AdminRole::query()->orderBy('name')->get(['id', 'name']),
            'canCreateAdmin' => $request->user()->isAdmin(),
        ]);
    }

    public function store(AccountRequest $request): RedirectResponse
    {
        $user = new User($request->safe()->only(['name', 'name_kana', 'email', 'password']));
        $user->role = $request->validated('role');
        $user->admin_role_id = $user->role === 'staff' ? $request->validated('admin_role_id') : null;
        $user->email_verified_at = now();
        $user->save();
        event(new Registered($user));

        return redirect()->route('admin.dashboard')->with('status', 'アカウントを作成しました。');
    }

    public function sendPasswordResetLink(Request $request, User $user): RedirectResponse
    {
        $this->ensureCanManage($request, $user);
        $status = Password::sendResetLink(['email' => $user->email]);

        if ($status !== Password::ResetLinkSent) {
            throw ValidationException::withMessages([
                'user' => $status === Password::ResetThrottled
                    ? '再設定メールは送信済みです。しばらく待ってからもう一度お試しください。'
                    : 'パスワード再設定メールを送信できませんでした。',
            ]);
        }

        $user->forceFill(['admin_password_reset_sent_at' => now()])->save();

        return back()->with('status', $user->name.'さんへパスワード再設定メールを送信しました。');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->ensureCanManage($request, $user);
        if ($user->is($request->user())) {
            throw ValidationException::withMessages([
                'user' => '現在ログイン中のアカウントは削除できません。',
            ]);
        }

        DB::transaction(function () use ($user): void {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);

            DB::table('sessions')->where('user_id', $lockedUser->id)->delete();
            DB::table('password_reset_tokens')->where('email', $lockedUser->email)->delete();
            $lockedUser->delete();
        }, 3);

        return back(fallback: route('admin.dashboard'))->with('status', 'アカウントを削除しました。');
    }

    /**
     * 管理者アカウントの削除や再設定メールの送信は、管理者だけができる。
     */
    private function ensureCanManage(Request $request, User $user): void
    {
        abort_if($user->isAdmin() && ! $request->user()->isAdmin(), 403, '管理者アカウントは管理者だけが操作できます。');
    }
}
