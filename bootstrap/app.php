<?php

use App\Http\Middleware\EnsureAccountIsSecured;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RejectInactiveUsers;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: fn () => Route::group([], __DIR__.'/../routes/webhooks.php'),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            SecurityHeaders::class,
            RejectInactiveUsers::class,
            SetLocale::class,
            HandleInertiaRequests::class,
        ]);
        // The unsubscribe button of a mail program has no session; the link itself is signed.
        $middleware->validateCsrfTokens(except: ['unsubscribe/*']);
        $middleware->alias([
            'secured' => EnsureAccountIsSecured::class,
            'permission' => PermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            $status = $response->getStatusCode();
            if ($status === 419) {
                return back()->withErrors(['session' => __('messages.session_expired')]);
            }
            if (! $request->expectsJson() && (in_array($status, [403, 404, 405, 429]) || ($status >= 500 && ! config('app.debug')))) {
                return Inertia::render('Error', ['status' => $status])->toResponse($request)->setStatusCode($status);
            }

            return $response;
        });
    })->create();
