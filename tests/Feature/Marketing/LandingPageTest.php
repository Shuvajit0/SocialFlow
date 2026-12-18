<?php

use App\Enums\SocialProvider;
use App\Services\Social\FakeProvider;
use App\Support\PageLayouts;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ForbiddenCopy;

/**
 * Made-up social proof the public pages must never show (testimonials,
 * ratings, "trusted by" logos, aggregateRating, stars). Word boundaries, so
 * ordinary words such as "generating" or "integrating" don't match.
 *
 * @return array<int, string> the patterns that matched
 */
function socialProofIn(string $text): array
{
    $patterns = ['/\brating\b/i', '/\btestimonials?\b/i', '/trusted by/i', '/aggregateRating/i', '/★/u'];

    return array_values(array_filter($patterns, fn (string $pattern) => preg_match($pattern, $text) === 1));
}

/**
 * The page sources that render public text (no SSR, so the HTML alone
 * doesn't show what React writes).
 */
function publicPageSources(): string
{
    $files = [
        resource_path('js/pages/welcome.tsx'),
        resource_path('js/pages/pricing.tsx'),
        resource_path('js/layouts/public-layout.tsx'),
        resource_path('js/layouts/legal-layout.tsx'),
        ...glob(resource_path('js/components/marketing/*.tsx')),
    ];

    return implode("\n", array_map(fn (string $file) => (string) file_get_contents($file), $files));
}

it('renders the landing page with SEO props, FAQ and trial', function () {
    $this->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('welcome')
            ->where('seo.canonical', rtrim(config('app.url'), '/').'/')
            ->where('seo.index', true)
            ->where('seo.og.image', rtrim(config('app.url'), '/').'/og-image.png')
            ->where('seo.twitter.card', 'summary_large_image')
            ->has('faq.0.question')
            ->has('faq.0.answer')
            ->where('trial.plan', config('billing.trial.plan'))
            ->where('trial.days', config('billing.trial.days'))
            ->where('platforms', []));
});

it('renders title, description, canonical, Open Graph and Twitter tags on the server', function (string $path) {
    $html = $this->get($path)->assertOk()->getContent();
    $url = rtrim(config('app.url'), '/');

    expect($html)
        ->toContain('<title data-inertia="">')
        ->toContain('<meta name="description"')
        ->toContain('<link rel="canonical" href="'.$url.($path === '/' ? '/' : $path).'"')
        ->toContain('<meta property="og:title"')
        ->toContain('<meta property="og:description"')
        ->toContain('<meta property="og:url" content="'.$url.($path === '/' ? '/' : $path).'"')
        ->toContain('<meta property="og:image" content="'.$url.'/og-image.png"')
        ->toContain('<meta name="twitter:card" content="summary_large_image"')
        ->toContain('<meta name="twitter:title"')
        ->not->toContain('name="robots"');

    // One title only.
    expect(substr_count($html, '<title'))->toBe(1);
})->with(['/', '/pricing', '/privacy', '/terms', '/data-deletion', '/cookies']);

it('adds JSON-LD without ratings or reviews', function () {
    $html = $this->get('/')->getContent();

    preg_match_all('#<script type="application/ld\+json"[^>]*>(.*?)</script>#s', $html, $matches);
    $graph = array_map(fn (string $json) => json_decode($json, true, flags: JSON_THROW_ON_ERROR), $matches[1]);
    $all = implode("\n", $matches[1]);

    expect(array_column($graph, '@type'))->toBe(['Organization', 'SoftwareApplication', 'FAQPage'])
        ->and($all)->not->toContain('aggregateRating')
        ->not->toContain('"review');

    $app = collect($graph)->firstWhere('@type', 'SoftwareApplication');
    expect(collect($app['offers'])->pluck('price')->all())
        ->toContain(number_format(config('billing.display.pro.monthly') / 100, 2, '.', ''));
});

it('keeps the staging noindex and never indexes when noindex is on', function () {
    config(['security.noindex' => true]);

    $html = $this->get('/')->getContent();

    expect(substr_count($html, 'name="robots"'))->toBe(1)
        ->and($html)->toContain('<meta name="robots" content="noindex, nofollow">');

    $this->get('/robots.txt')->assertOk()->assertSeeText("User-agent: *\nDisallow: /", false);
});

it('marks the data deletion status page noindex', function () {
    $this->get('/data-deletion/status/unknowncode')
        ->assertInertia(fn (Assert $page) => $page->where('seo.index', false));
});

it('lists the public pages in sitemap.xml', function () {
    $response = $this->get('/sitemap.xml')->assertOk();
    $url = rtrim(config('app.url'), '/');

    expect($response->headers->get('Content-Type'))->toContain('xml');

    foreach (['/', '/pricing', '/register', '/privacy', '/terms', '/data-deletion', '/cookies'] as $path) {
        expect($response->getContent())->toContain("<loc>{$url}{$path}</loc>");
    }

    expect($response->getContent())->not->toContain('/dashboard')->not->toContain('/admin');
});

it('disallows only the user app in robots.txt, never naming /admin', function () {
    config(['security.noindex' => false]);

    $body = $this->get('/robots.txt')->assertOk()->getContent();

    expect($body)
        ->toContain('Disallow: /dashboard')
        ->toContain('Disallow: /settings')
        ->toContain('Disallow: /posts')
        ->toContain('Sitemap: '.rtrim(config('app.url'), '/').'/sitemap.xml')
        ->not->toContain('admin')
        ->not->toContain('Disallow: /'."\n");
});

it('finds social proof by whole words only', function () {
    expect(socialProofIn('Generating captions while integrating your calendar, with accurate ratings? no: operating.'))
        ->toBe([])
        ->and(socialProofIn('<p>Generating captions</p>'))->toBe([])
        ->and(socialProofIn('Rated 4.9 rating by users'))->toBe(['/\brating\b/i'])
        ->and(socialProofIn('<h2>Testimonials</h2>'))->toBe(['/\btestimonials?\b/i'])
        ->and(socialProofIn('Trusted by 10,000 teams'))->toBe(['/trusted by/i'])
        ->and(socialProofIn('{"aggregateRating": {}}'))->toBe(['/aggregateRating/i'])
        ->and(socialProofIn('★★★★★'))->toBe(['/★/u']);
});

it('shows no made-up social proof on the landing and pricing pages', function () {
    expect(socialProofIn($this->get('/')->getContent()))->toBe([])
        ->and(socialProofIn($this->get('/pricing')->getContent()))->toBe([])
        ->and(socialProofIn(publicPageSources()))->toBe([]);
});

it('scans the marketing components too', function () {
    expect(glob(resource_path('js/components/marketing/*.tsx')))->not->toBeEmpty()
        ->and(publicPageSources())->toContain('HeroWeekDemo');
});

it('shows none of the mockup product\'s name or features on the public pages', function () {
    expect(ForbiddenCopy::inPublicCopy($this->get('/')->getContent()))->toBe([])
        ->and(ForbiddenCopy::inPublicCopy($this->get('/pricing')->getContent()))->toBe([])
        ->and(ForbiddenCopy::inPublicCopy(publicPageSources()))->toBe([]);
});

it('matches the forbidden public words as whole words, in any case', function () {
    expect(ForbiddenCopy::inPublicCopy('Sign in with a Magic Link'))->toBe(['magic link'])
        ->and(ForbiddenCopy::inPublicCopy('<h2>Automations</h2>'))->toBe(['automations'])
        ->and(ForbiddenCopy::inPublicCopy('Follow us on'))->toBe(['follow us'])
        ->and(ForbiddenCopy::inPublicCopy('Evergreen posts, a Shared Inbox and Spreadsheet import'))
        ->toBe(['evergreen', 'shared inbox', 'spreadsheet'])
        ->and(ForbiddenCopy::inPublicCopy('automation and automated publishing'))->toBe([]);

    foreach (ForbiddenCopy::CODE_WORDS as $word) {
        expect(ForbiddenCopy::PUBLIC_WORDS)->toContain($word)
            ->and(ForbiddenCopy::inPublicCopy('© 2026 '.ucfirst($word)))->toBe([$word]);
    }
});

it('shares the support email for the footer only when it is configured', function (?string $email) {
    config(['app.support_email' => $email]);

    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('supportEmail', $email));
})->with([null, 'help@socialflow.test']);

it('shows the support line only with an address', function () {
    $footer = (string) file_get_contents(resource_path('js/components/marketing/site-footer.tsx'));

    expect($footer)->toContain('{supportEmail && (')
        ->and($footer)->toContain('mailto:${supportEmail}');
});

it('reads the support email from SUPPORT_EMAIL, empty meaning none', function () {
    expect((string) file_get_contents(config_path('app.php')))
        ->toContain("'support_email' => env('SUPPORT_EMAIL') ?: null");
});

it('names no platform while the fake driver is on', function () {
    config(['social.driver' => 'fake']);

    $html = $this->get('/')->assertInertia(fn (Assert $page) => $page->where('platforms', []))->getContent();

    foreach (SocialProvider::cases() as $provider) {
        if ($provider === SocialProvider::X) {
            continue; // a single letter: too short to search for
        }

        expect($html)->not->toContain($provider->label());
    }
});

it('names only the live providers while the live driver is on', function () {
    config(['social.driver' => 'live', 'social.providers' => ['linkedin' => FakeProvider::class]]);

    $html = $this->get('/')
        ->assertInertia(fn (Assert $page) => $page
            ->where('platforms', [['key' => 'linkedin', 'label' => SocialProvider::LinkedIn->label()]]))
        ->getContent();

    expect($html)->toContain(SocialProvider::LinkedIn->label())
        ->not->toContain(SocialProvider::Facebook->label())
        ->not->toContain(SocialProvider::Instagram->label());
});

it('describes multi-language as AI writing, not a translated app', function () {
    $faq = collect($this->get('/')->viewData('page')['props']['faq']);

    expect($faq->pluck('answer')->implode(' '))->toContain('The app itself is in English for now.');
});

it('ships a parseable translation file for every locale', function () {
    foreach (glob(lang_path('*.json')) as $file) {
        expect(json_decode((string) file_get_contents($file), true))->toBeArray();
    }

    expect(file_exists(lang_path('en.json')))->toBeTrue();
});

it('preloads the app shell only for pages that use it', function () {
    expect(PageLayouts::for('welcome'))->toBe([])
        ->and(PageLayouts::for('pricing'))->toBe([])
        ->and(PageLayouts::for('legal/privacy'))->toBe([])
        ->and(PageLayouts::for('auth/login'))->toBe(['resources/js/layouts/auth-layout.tsx'])
        ->and(PageLayouts::for('dashboard'))->toBe(['resources/js/layouts/app-layout.tsx'])
        ->and(PageLayouts::for('settings/profile'))->toBe(['resources/js/layouts/app-layout.tsx', 'resources/js/layouts/settings/layout.tsx']);

    $app = (string) file_get_contents(resource_path('js/app.tsx'));

    foreach (['dashboard', 'auth/login', 'admin/dashboard', 'settings/profile', 'invitations/show'] as $component) {
        foreach (PageLayouts::for($component) as $file) {
            expect(base_path($file))->toBeFile()
                // app.tsx imports the same file (keep both lists in step).
                ->and($app)->toContain("import('@/".substr($file, strlen('resources/js/'), -strlen('.tsx'))."')");
        }
    }
});
