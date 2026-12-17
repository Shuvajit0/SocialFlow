<?php

use App\Http\Middleware\EnsureWorkspaceTools;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SetCurrentWorkspace;
use App\Http\Middleware\VerifyStripeSignature;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // One-click unsubscribe (RFC 8058): mail clients POST without a CSRF
        // token. The route is protected by its signature instead.
        // Stripe webhooks carry a signature instead (VerifyStripeSignature).
        $middleware->validateCsrfTokens(except: ['reports/unsubscribe/*', 'stripe/webhook']);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias([
            'workspace' => SetCurrentWorkspace::class,
            'workspace.tools' => EnsureWorkspaceTools::class,
            'stripe.signature' => VerifyStripeSignature::class,
        ]);

        // The tenant must be known before route model binding, so bound
        // workspace-scoped models (posts, media) resolve in the right workspace.
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: SetCurrentWorkspace::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // AI prompts are never stored: keep them out of the flashed old input.
        $exceptions->dontFlash(['brief', 'text']);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
