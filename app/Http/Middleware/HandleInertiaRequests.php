<?php

namespace App\Http\Middleware;

use App\Enums\AdminScreen;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        return [...parent::share($request),
            'auth' => [
                'user' => $request->user()?->only('id', 'name', 'email', 'role', 'email_verified_at'),
                'adminScreens' => array_map(fn (AdminScreen $screen): string => $screen->value, $request->user()?->accessibleAdminScreens() ?? []),
            ],
            'adminSettingsUrl' => $request->user()?->canAccessAdminScreen(AdminScreen::Settings) ? route('admin.settings.index', [], false) : null,
            'systemName' => config('app.name'),
            'googleAnalyticsId' => $this->googleAnalyticsId($request),
            'cart' => ['count' => count($request->session()->get('cart', []))],
            'flash' => ['status' => fn () => $request->session()->get('status')],
        ];
    }

    /**
     * お客様向け画面にだけ測定IDを渡す。計測するのは未ログインの訪問者とお客様だけで、
     * 管理者や権限設定で追加したロールのアカウントがお客様側を確認しているアクセスは計測しない。
     */
    private function googleAnalyticsId(Request $request): ?string
    {
        $user = $request->user();
        if ($request->is('admin', 'admin/*') || ($user !== null && $user->role !== 'customer')) {
            return null;
        }

        return config('services.google_analytics.id') ?: null;
    }
}
