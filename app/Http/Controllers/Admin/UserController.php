<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\AccountRequest;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Admin/Dashboard', [
            'users' => User::query()->latest('id')->paginate(15)->through(fn (User $user): array => [
                ...$user->only('id', 'name', 'email', 'role', 'email_verified_at'),
                'is_current_user' => $user->is($request->user()),
            ]),
            'counts' => ['all' => User::count(), 'customers' => User::where('role', 'customer')->count(), 'admins' => User::where('role', 'admin')->count()],
        ]);
    }

    public function store(AccountRequest $request): RedirectResponse
    {
        $user = new User($request->safe()->only(['name', 'email', 'password']));
        $user->role = $request->validated('role');
        $user->email_verified_at = now();
        $user->save();
        event(new Registered($user));

        return redirect()->route('admin.dashboard')->with('status', 'アカウントを作成しました。');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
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

        return to_route('admin.dashboard')->with('status', 'アカウントを削除しました。');
    }
}
