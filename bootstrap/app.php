<?php

use App\Http\Middleware\EnsureAccountIsSecured;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RejectInactiveUsers;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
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
        // A database error quotes the values of the query. Names and numbers do not belong in a log file.
        $exceptions->report(function (QueryException $e) {
            if (! app()->isProduction()) {
                return true;
            }
            $frame = collect($e->getTrace())->first(fn ($f) => str_starts_with($f['file'] ?? '', app_path()));
            Log::error('Database error', ['code' => $e->errorInfo[1] ?? $e->getCode(), 'sql' => $e->getSql(), 'at' => $frame ? "{$frame['file']}:{$frame['line']}" : null]);

            return false;
        });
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
