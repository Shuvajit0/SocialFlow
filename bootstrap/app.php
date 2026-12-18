<?php

use App\Http\Controllers\Ops\HealthController;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\EnsureUserNotSuspended;
use App\Http\Middleware\EnsureWorkspaceTools;
use App\Http\Middleware\ForceHttps;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleImpersonation;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetCurrentWorkspace;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\StagingGuard;
use App\Http\Middleware\VerifyStripeSignature;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;
use Sentry\Laravel\Integration;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        then: function (): void {
            // Health check (docs/DEPLOY.md): no session, cookies or CSRF, so
            // it works while Redis-backed sessions are down and says "fail".
            Route::get('up', HealthController::class)->name('health');

            // The super-admin panel (SocialFlow team only): own prefix and
            // layout, outside the workspace middleware.
            Route::middleware('web')->group(base_path('routes/admin.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Trusted proxies come from config/security.php (AppServiceProvider).
        $middleware->prepend([ForceHttps::class, StagingGuard::class, SecurityHeaders::class]);

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state', 'locale']);

        // One-click unsubscribe (RFC 8058): mail clients POST without a CSRF
        // token. The route is protected by its signature instead.
        // Stripe webhooks carry a signature instead (VerifyStripeSignature).
        // Meta's data deletion callback is signed (signed_request).
        $middleware->validateCsrfTokens(except: ['reports/unsubscribe/*', 'email/unsubscribe/*', 'stripe/webhook', 'meta/data-deletion']);

        $middleware->web(append: [
            SetLocale::class,
            HandleAppearance::class,
            EnsureUserNotSuspended::class,
            HandleImpersonation::class,
            HandleInertiaRequests::class,
            // Only the first assets as an early hint: the full list made the
            // response headers ~5 KB, over Nginx's default 4–8 KB header
            // buffer (502 "upstream sent too big header"). The page still has
            // every <link rel="modulepreload"> tag in its HTML.
            AddLinkHeadersForPreloadedAssets::using(8),
        ]);

        $middleware->alias([
            'workspace' => SetCurrentWorkspace::class,
            'workspace.tools' => EnsureWorkspaceTools::class,
            'stripe.signature' => VerifyStripeSignature::class,
            'super-admin' => EnsureSuperAdmin::class,
        ]);

        // Impersonation and suspension checks run before throttling, auth and
        // bindings, so a blocked request never counts against a rate limit.
        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: EnsureUserNotSuspended::class,
        );
        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: HandleImpersonation::class,
        );

        // The tenant must be known before route model binding, so bound
        // workspace-scoped models (posts, media) resolve in the right workspace.
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: SetCurrentWorkspace::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Sentry (no-op without SENTRY_LARAVEL_DSN); events are scrubbed by
        // App\Support\SentryScrubber (config/sentry.php).
        Integration::handles($exceptions);

        // AI prompts are never stored: keep them out of the flashed old input.
        $exceptions->dontFlash(['brief', 'text', 'confirmation']);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
