<?php

use App\Http\Controllers\TelegramController;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ResolveAccount;
use App\Http\Middleware\SetLocale;
use App\Support\ErrorPage;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // Telegram calls this without a login, cookies or a CSRF token.
        then: fn () => Route::post('telegram/webhook', [TelegramController::class, 'webhook'])->name('telegram.webhook'),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [SetLocale::class, HandleInertiaRequests::class]);

        // The account must be known before a link such as /rooms/{room} is looked up.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: ResolveAccount::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->respond(ErrorPage::respond(...));
    })->create();
