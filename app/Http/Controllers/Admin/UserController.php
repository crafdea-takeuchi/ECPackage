<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\AccountRequest;
use App\Models\AdminRole;
use App\Models\CustomerRank;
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
     * 顧客管理はお客様に限定する。設定のアカウント一覧ではロールを指定しない場合、お客様以外を出す。
     */
    public function index(Request $request): Response
    {
        $fromSettings = $request->routeIs('admin.users.settings-index');
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            ...($fromSettings ? [
                'role' => ['nullable', Rule::in(['all', 'customer', 'admin', 'staff'])],
                'admin_role_id' => ['nullable', 'integer', Rule::exists('admin_roles', 'id')],
            ] : []),
            'verified' => ['nullable', Rule::in(['verified', 'unverified'])],
        ]);
        $term = trim((string) ($filters['q'] ?? ''));
        $role = $filters['role'] ?? null;
        $adminRoleId = isset($filters['admin_role_id']) ? (int) $filters['admin_role_id'] : null;
        $verified = $filters['verified'] ?? null;

        $listQuery = $this->listQuery($request->query());
        unset($listQuery['from']);
        if (! $fromSettings) {
            unset($listQuery['role'], $listQuery['admin_role_id']);
        }
        $formQuery = $fromSettings ? [...$listQuery, 'from' => 'settings'] : $listQuery;

        return Inertia::render($fromSettings ? 'Admin/Settings/Accounts' : 'Admin/Dashboard', [
            'listUrl' => route($fromSettings ? 'admin.users.settings-index' : 'admin.dashboard', [], false),
            'createUrl' => route($fromSettings ? 'admin.users.create' : 'admin.users.customers.create', $fromSettings ? $formQuery : [], false),
            'ranks' => $request->user()->isAdmin() ? CustomerRank::active()->get(['id', 'name']) : [],
            'filters' => ['q' => $term, 'role' => $role, 'admin_role_id' => $adminRoleId, 'verified' => $verified],
            'adminRoles' => $fromSettings ? AdminRole::query()->orderBy('name')->get(['id', 'name']) : [],
            'users' => User::query()
                ->with('adminRole:id,name')
                ->when($term !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                    ->where('name', 'like', '%'.$term.'%')
                    ->orWhere('name_kana', 'like', '%'.$term.'%')
                    ->orWhere('email', 'like', '%'.$term.'%')))
                ->when(! $fromSettings, fn (Builder $query) => $query->where('role', 'customer'))
                ->when($adminRoleId !== null, fn (Builder $query) => $query->where('role', 'staff')->where('admin_role_id', $adminRoleId))
                ->when($adminRoleId === null && in_array($role, ['customer', 'admin', 'staff'], true), fn (Builder $query) => $query->where('role', $role))
                ->when($fromSettings && $adminRoleId === null && $role === null, fn (Builder $query) => $query->where('role', '!=', 'customer'))
                ->when($verified === 'verified', fn (Builder $query) => $query->whereNotNull('email_verified_at'))
                ->when($verified === 'unverified', fn (Builder $query) => $query->whereNull('email_verified_at'))
                ->latest('id')
                ->paginate(15)
                ->appends($listQuery)
                ->through(fn (User $user): array => [
                    ...$user->only('id', 'name', 'name_kana', 'email', 'role', 'email_verified_at', 'admin_password_reset_sent_at'),
                    'customer_rank_id' => $request->user()->isAdmin() ? $user->customer_rank_id : null,
                    'role_label' => $user->roleLabel(),
                    'is_current_user' => $user->is($request->user()),
                    'password_reset_url' => route($fromSettings ? 'admin.users.password-reset' : 'admin.users.customers.password-reset', $user, false),
                    'delete_url' => route($fromSettings ? 'admin.users.destroy' : 'admin.users.customers.destroy', $user, false),
                    'edit_url' => route($fromSettings ? 'admin.users.edit' : 'admin.users.customers.edit', [$user, ...$formQuery], false),
                ]),
            'counts' => $fromSettings ? [
                'all' => User::count(),
                'customers' => User::where('role', 'customer')->count(),
                'admins' => User::where('role', 'admin')->count(),
                'staff' => User::where('role', 'staff')->count(),
            ] : [],
        ]);
    }

    public function create(Request $request): Response
    {
        $customerOnly = $request->routeIs('admin.users.customers.create');
        $listQuery = $customerOnly ? [] : $this->listQuery($request->query());

        return Inertia::render('Admin/CreateUser', [
            'customerOnly' => $customerOnly,
            'createUrl' => route($customerOnly ? 'admin.users.customers.store' : 'admin.users.store', $listQuery, false),
            'listUrl' => $this->listUrl($listQuery),
            'adminRoles' => $customerOnly ? [] : AdminRole::query()->orderBy('name')->get(['id', 'name']),
            'canCreateAdmin' => ! $customerOnly && $request->user()->isAdmin(),
        ]);
    }

    public function store(AccountRequest $request): RedirectResponse
    {
        $user = new User($request->safe()->only(['name', 'name_kana', 'email', 'password']));
        $customerOnly = $request->routeIs('admin.users.customers.store');
        $user->role = $customerOnly ? 'customer' : $request->validated('role');
        $user->admin_role_id = $user->role === 'staff' ? $request->validated('admin_role_id') : null;
        $user->email_verified_at = now();
        DB::transaction(fn () => $user->save());
        event(new Registered($user));

        $listQuery = $customerOnly ? [] : $this->listQuery($request->query());

        return redirect($this->listUrl($listQuery))->with('status', 'アカウントを作成しました。');
    }

    public function edit(Request $request, User $user): Response
    {
        $this->ensureCanManage($request, $user);
        $customerOnly = $request->routeIs('admin.users.customers.edit');
        $listQuery = $this->listQuery($request->query(), $customerOnly);

        return Inertia::render('Admin/EditUser', [
            'customerOnly' => $customerOnly,
            'account' => [
                ...$user->only('id', 'name', 'name_kana', 'email', 'role', 'admin_role_id', 'email_verified_at'),
                'is_current_user' => $user->is($request->user()),
            ],
            'adminRoles' => $customerOnly ? [] : AdminRole::query()->orderBy('name')->get(['id', 'name']),
            'canCreateAdmin' => ! $customerOnly && $request->user()->isAdmin(),
            'updateUrl' => route($customerOnly ? 'admin.users.customers.update' : 'admin.users.update', $user, false),
            'listQuery' => (object) $listQuery,
            'listUrl' => $this->listUrl($listQuery),
        ]);
    }

    /**
     * お名前・フリガナ・メールアドレス・権限を変更する。パスワードは変更せず、必要なら再設定メールを送る。
     * 管理画面で作成したアカウントと同じく、管理者が変更したメールアドレスは確認済みとして扱う。
     */
    public function update(AccountRequest $request, User $user): RedirectResponse
    {
        $this->ensureCanManage($request, $user);
        $customerOnly = $request->routeIs('admin.users.customers.update');
        $role = $request->validated('role');
        $adminRoleId = $role === 'staff' ? (int) $request->validated('admin_role_id') : null;
        if (! $customerOnly && $user->is($request->user()) && ($role !== $user->role || $adminRoleId !== $user->admin_role_id)) {
            throw ValidationException::withMessages(['role' => '現在ログイン中のアカウントの権限は変更できません。']);
        }

        DB::transaction(function () use ($request, $user, $customerOnly, $role, $adminRoleId): void {
            $previousEmail = $user->email;
            $user->fill($request->safe()->only(['name', 'name_kana', 'email']));
            if (! $customerOnly) {
                $user->role = $role;
                $user->admin_role_id = $adminRoleId;
            }
            if ($user->isDirty('email')) {
                $user->email_verified_at = now();
                DB::table('password_reset_tokens')->where('email', $previousEmail)->delete();
            }
            $user->save();
        });

        return redirect($this->listUrl($this->listQuery($request->input('list_query'), $customerOnly)))->with('status', 'アカウントを保存しました。');
    }

    /**
     * 編集画面から一覧へ戻るときに、一覧の検索条件とページを引き継ぐ。
     * 保存時は権限の項目と名前が重ならないよう、検索条件を list_query にまとめて送る。
     *
     * @return array<string, string>
     */
    private function listQuery(mixed $query, bool $customerOnly = false): array
    {
        return collect(is_array($query) ? $query : [])
            ->only($customerOnly ? ['q', 'verified', 'page'] : ['q', 'role', 'admin_role_id', 'verified', 'page', 'from'])
            ->filter(fn (mixed $value, string $key): bool => $key === 'from' ? $value === 'settings' : is_string($value) && $value !== '')
            ->all();
    }

    /** @param array<string, string> $query */
    private function listUrl(array $query): string
    {
        $fromSettings = ($query['from'] ?? null) === 'settings';
        unset($query['from']);

        return route($fromSettings ? 'admin.users.settings-index' : 'admin.dashboard', $query, false);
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

        $fallback = $request->routeIs('admin.users.customers.destroy') ? 'admin.dashboard' : 'admin.users.settings-index';

        return back(fallback: route($fallback))->with('status', 'アカウントを削除しました。');
    }

    /**
     * 管理者アカウントの削除や再設定メールの送信は、管理者だけができる。
     */
    private function ensureCanManage(Request $request, User $user): void
    {
        abort_if($request->routeIs('admin.users.customers.*') && $user->role !== 'customer', 404);
        abort_if($user->isAdmin() && ! $request->user()->isAdmin(), 403, '管理者アカウントは管理者だけが操作できます。');
    }
}
