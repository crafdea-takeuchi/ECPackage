<?php

namespace App\Http\Middleware;

use App\Enums\AdminScreen;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * スタッフは、ロールで許可された管理画面だけを利用できる。
 * どの画面にも属さないルート（権限設定など）は管理者だけが利用できる。
 */
class AuthorizeAdminScreen
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null || $user->isAdmin()) {
            return $next($request);
        }
        $routeName = $request->route()?->getName();
        $screen = AdminScreen::forRouteName($routeName);
        if ($screen !== null && $user->canAccessAdminScreen($screen)) {
            return $next($request);
        }
        $home = $user->adminHomeUrl();
        if ($routeName === 'admin.dashboard' && $home !== null && $request->isMethod('GET')) {
            return redirect($home);
        }
        abort(403, 'この画面を利用する権限がありません。');
    }
}
