<?php

use App\Actions\Orders\BankTransferDetails;
use App\Http\Middleware\ApplySystemSettings;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [ApplySystemSettings::class, HandleInertiaRequests::class]);
        $middleware->redirectGuestsTo(fn (Request $request) => route($request->is('admin*') ? 'admin.login' : 'login'));
        $middleware->redirectUsersTo(fn (Request $request) => route($request->user()?->canAccessAdmin() ? 'admin.dashboard' : 'home'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(array_keys(BankTransferDetails::FIELDS));
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
