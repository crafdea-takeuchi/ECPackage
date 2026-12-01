<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\AccountWithdrawalRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AccountWithdrawalController extends Controller
{
    public function create(Request $request): Response
    {
        $this->ensureCustomer($request);

        return Inertia::render('Account/Withdrawal');
    }

    public function confirm(Request $request): Response
    {
        $this->ensureCustomer($request);

        return Inertia::render('Account/WithdrawalConfirm');
    }

    public function destroy(AccountWithdrawalRequest $request): RedirectResponse
    {
        $userId = $request->user()->id;

        DB::transaction(function () use ($userId): void {
            $user = User::query()->lockForUpdate()->findOrFail($userId);

            DB::table('sessions')->where('user_id', $user->id)->delete();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            $user->delete();
        }, 3);

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('status', '退会手続きが完了しました。');
    }

    private function ensureCustomer(Request $request): void
    {
        abort_unless($request->user() !== null && ! $request->user()->canAccessAdmin(), 403);
    }
}
