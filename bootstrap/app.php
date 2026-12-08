<?php

use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\NoStoreForAuthenticated;
use App\Http\Middleware\RequireAdminTwoFactor;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::middleware(['web', 'auth', 'verified', 'role:patient'])
                ->prefix('patient')->name('patient.')
                ->group(base_path('routes/patient.php'));

            Route::middleware(['web', 'auth', 'verified', 'role:practitioner'])
                ->prefix('practitioner')->name('practitioner.')
                ->group(base_path('routes/practitioner.php'));

            Route::middleware(['web', 'auth', 'verified', 'role:admin', 'admin.2fa'])
                ->prefix('admin')->name('admin.')
                ->group(base_path('routes/admin.php'));

            // Payment gateway callbacks: no session/CSRF, signature-verified in the controller.
            Route::middleware(['api', 'throttle:webhooks'])
                ->prefix('webhooks')->name('webhooks.')
                ->group(base_path('routes/webhooks.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => EnsureRole::class,
            'admin.2fa' => RequireAdminTwoFactor::class,
        ]);

        $middleware->web(append: [
            EnsureUserIsActive::class,
            NoStoreForAuthenticated::class,
            SecurityHeaders::class,
        ]);

        // Gateway return URLs may POST back from the provider's domain.
        $middleware->validateCsrfTokens(except: ['payments/*/return/*']);

        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*', 'webhooks/*') || $request->expectsJson(),
        );

        // Failed form saves are never logged by default, so a doctor who "uploaded but nothing
        // saved" leaves no trace. Record which fields failed (not their values) on sign-up and
        // profile forms, plus too-large uploads (413) and expired forms (419). Returns null so
        // the normal response still goes to the user.
        $exceptions->render(function (Throwable $e, Request $request) {
            if ($request->isMethodSafe() || ! $request->is('practitioner/*', 'patient/*', 'register*', 'email/*', 'account/*')) {
                return null;
            }

            $status = $e instanceof ValidationException ? 422 : ($e instanceof HttpExceptionInterface ? $e->getStatusCode() : null);
            if (! in_array($status, [413, 419, 422], true)) {
                return null;
            }

            Log::warning('Form save failed', [
                'status' => $status,
                'path' => $request->path(),
                'user_id' => $request->user()?->id,
                'errors' => $e instanceof ValidationException ? $e->errors() : null,
                'content_length' => $request->server('CONTENT_LENGTH'),
                'post_max_size' => ini_get('post_max_size'),
                'upload_max_filesize' => ini_get('upload_max_filesize'),
            ]);

            return null;
        });

        // Upload bigger than the server's post_max_size: explain it instead of a bare 413.
        $exceptions->render(function (PostTooLargeException $e, Request $request) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'That file is too large for the server. Please upload a smaller or compressed file.'], 413);
            }
        });
    })->create();
