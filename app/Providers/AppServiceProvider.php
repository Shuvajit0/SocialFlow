<?php

namespace App\Providers;

use App\Models\Workspace;
use App\Services\Admin\Impersonation;
use App\Services\Agent\Drivers\AgentDriverManager;
use App\Services\Ai\AiWriterManager;
use App\Services\Billing\BillingGateway;
use App\Services\Billing\FakeBillingGateway;
use App\Services\Billing\StripeBillingGateway;
use App\Services\Net\DnsHostResolver;
use App\Services\Net\HostResolver;
use App\Services\Reports\Pdf\ChromePdfRenderer;
use App\Services\Reports\Pdf\FakePdfRenderer;
use App\Services\Reports\Pdf\GotenbergPdfRenderer;
use App\Services\Reports\Pdf\PdfRenderer;
use App\Services\Reports\ReportFonts;
use App\Services\Social\FakeProviderState;
use App\Services\Social\SocialProviderManager;
use App\Support\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageManagerInterface;
use Laravel\Cashier\Cashier;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Scoped: reset for every request and every queued job.
        $this->app->scoped(CurrentWorkspace::class);
        $this->app->scoped(Impersonation::class);

        // Picks FakeProvider or the live provider per config('social.driver').
        $this->app->singleton(SocialProviderManager::class);
        $this->app->singleton(FakeProviderState::class);

        // Picks FakeAiWriter or SdkAiWriter per config('assistant.driver').
        $this->app->singleton(AiWriterManager::class);
        $this->app->singleton(AgentDriverManager::class);

        // Media processing (ProcessMedia): GD driver, bound by interface so tests can mock it.
        $this->app->bind(ImageManagerInterface::class, fn () => ImageManager::gd());

        // DNS for outgoing fetches of third-party URLs (AvatarFetcher).
        $this->app->bind(HostResolver::class, DnsHostResolver::class);

        // PDF reports: config('reports.pdf.driver') = chrome | gotenberg | fake.
        $this->app->singleton(ReportFonts::class);
        $this->app->bind(PdfRenderer::class, fn () => match (config('reports.pdf.driver')) {
            'gotenberg' => new GotenbergPdfRenderer((string) config('reports.pdf.gotenberg_url'), (int) config('reports.pdf.timeout', 90)),
            'fake' => $this->app->make(FakePdfRenderer::class),
            default => new ChromePdfRenderer(config('reports.pdf.chrome_path'), (int) config('reports.pdf.timeout', 90)),
        });
        $this->app->singleton(FakePdfRenderer::class);

        // Billing (docs/PLAN.md, "Billing"): the webhook route is our own
        // (routes/web.php, 400 on a bad signature); config('billing.driver')
        // = stripe | fake picks the Checkout / Portal gateway.
        Cashier::ignoreRoutes();
        $this->app->singleton(FakeBillingGateway::class);
        $this->app->bind(BillingGateway::class, fn () => config('billing.driver') === 'fake'
            ? $this->app->make(FakeBillingGateway::class)
            : $this->app->make(StripeBillingGateway::class));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureHardening();

        // The workspace is the Stripe customer; Stripe Tax on Checkout.
        Cashier::useCustomerModel(Workspace::class);

        if (config('billing.tax')) {
            Cashier::calculateTaxes();
        }

        // Composer AI helper: per user, per workspace. Throttling runs before
        // SetCurrentWorkspace (middleware priority), so the key reads the
        // user's current workspace instead of CurrentWorkspace.
        RateLimiter::for('ai', fn (Request $request) => Limit::perMinute((int) config('assistant.rate_limit_per_minute', 20))
            ->by('ai:'.$request->user()?->id.':'.$request->user()?->current_workspace_id));

        // Starting agent runs: a few per minute per user and workspace.
        RateLimiter::for('agent', fn (Request $request) => Limit::perMinute(5)
            ->by('agent:'.$request->user()?->id.':'.$request->user()?->current_workspace_id));
    }

    /**
     * Production hardening (docs/DEPLOY.md, "Security"; config/security.php).
     */
    protected function configureHardening(): void
    {
        $proxies = config('security.trusted_proxies');

        if (filled($proxies)) {
            TrustProxies::at($proxies === '*' ? '*' : array_values(array_filter(array_map('trim', explode(',', (string) $proxies)))));
        }

        if (config('security.force_https')) {
            URL::forceHttps();
        }

        // A debug page leaks env values and stack traces: never on a deployed
        // server. app:doctor fails on it too.
        if (app()->environment(['production', 'staging']) && config('app.debug') && ! app()->runningUnitTests()) {
            Log::critical('APP_DEBUG is true on a deployed environment; set APP_DEBUG=false.');
        }
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
