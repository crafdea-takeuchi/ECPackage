<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\AccountRequest;
use App\Models\AdminRole;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/Dashboard', [
            'users' => User::query()->with('adminRole:id,name')->latest('id')->paginate(15)
                ->through(fn (User $user) => [...$user->only('id', 'name', 'email', 'role', 'email_verified_at'), 'role_label' => $user->roleLabel()]),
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
        $user = new User($request->safe()->only(['name', 'email', 'password']));
        $user->role = $request->validated('role');
        $user->admin_role_id = $user->role === 'staff' ? $request->validated('admin_role_id') : null;
        $user->email_verified_at = now();
        $user->save();
        event(new Registered($user));

        return redirect()->route('admin.dashboard')->with('status', 'アカウントを作成しました。');
    }
}
