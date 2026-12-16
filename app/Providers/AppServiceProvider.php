<?php

namespace App\Providers;

use App\Services\Reports\Pdf\ChromePdfRenderer;
use App\Services\Reports\Pdf\FakePdfRenderer;
use App\Services\Reports\Pdf\GotenbergPdfRenderer;
use App\Services\Reports\Pdf\PdfRenderer;
use App\Services\Reports\ReportFonts;
use App\Services\Social\FakeProviderState;
use App\Services\Social\SocialProviderManager;
use App\Support\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageManagerInterface;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Scoped: reset for every request and every queued job.
        $this->app->scoped(CurrentWorkspace::class);

        // Picks FakeProvider or the live provider per config('social.driver').
        $this->app->singleton(SocialProviderManager::class);
        $this->app->singleton(FakeProviderState::class);

        // Media processing (ProcessMedia): GD driver, bound by interface so tests can mock it.
        $this->app->bind(ImageManagerInterface::class, fn () => ImageManager::gd());

        // PDF reports: config('reports.pdf.driver') = chrome | gotenberg | fake.
        $this->app->singleton(ReportFonts::class);
        $this->app->bind(PdfRenderer::class, fn () => match (config('reports.pdf.driver')) {
            'gotenberg' => new GotenbergPdfRenderer((string) config('reports.pdf.gotenberg_url'), (int) config('reports.pdf.timeout', 90)),
            'fake' => $this->app->make(FakePdfRenderer::class),
            default => new ChromePdfRenderer(config('reports.pdf.chrome_path'), (int) config('reports.pdf.timeout', 90)),
        });
        $this->app->singleton(FakePdfRenderer::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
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
