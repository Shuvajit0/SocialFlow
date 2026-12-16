<?php

use App\Enums\PostStatus;
use App\Enums\SocialProvider;
use App\Models\User;
use App\Services\Analytics\DateRange;
use App\Services\Reports\Pdf\FakePdfRenderer;
use App\Services\Reports\Pdf\GotenbergPdfRenderer;
use App\Services\Reports\Pdf\PdfRenderer;
use App\Services\Reports\ReportData;
use App\Services\Reports\ReportPdf;
use App\Support\CurrentWorkspace;
use App\Support\ReportBranding;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 06:00:00', 'UTC'));

    $this->owner = User::factory()->withWorkspace()->create(['timezone' => 'Asia/Dhaka']);
    $this->workspace = $this->owner->currentWorkspace;
    $this->workspace->update(['name' => 'ঢাকা বেকস', 'plan' => 'pro']);
    $this->channel = channelIn($this->workspace, SocialProvider::Facebook, ['name' => 'Dhaka Bakes']);

    app(CurrentWorkspace::class)->set($this->workspace);
});

function reportPost($channel, string $publishedAt, string $content, array $counters = ['reach' => 1000, 'likes' => 50], PostStatus $status = PostStatus::Published)
{
    $target = publishedTarget($channel, $publishedAt, $status, ['content' => $content]);
    snapshotOf($target, $counters, CarbonImmutable::parse($publishedAt)->addHour());

    return $target;
}

function reportHtml($workspace): string
{
    return app(ReportPdf::class)->html($workspace->fresh(), DateRange::forDays(7, 'Asia/Dhaka'));
}

function renderReport($workspace): string
{
    return app(ReportPdf::class)->render($workspace->fresh(), DateRange::forDays(7, 'Asia/Dhaka'));
}

it('has KPIs, the trend chart, top posts and insights, with the dashboard rules', function () {
    reportPost($this->channel, '2027-03-09 04:00', 'Big post', ['reach' => 10_000, 'likes' => 150, 'comments' => 30, 'shares' => 20]);
    reportPost($this->channel, '2027-03-09 05:00', 'Small post', ['reach' => 10, 'likes' => 5]);
    reportPost($this->channel, '2027-03-09 06:00', 'Hidden draft', ['reach' => 99_999, 'likes' => 1], PostStatus::Draft);

    $data = app(ReportData::class)->build($this->workspace->fresh(), DateRange::forDays(7, 'Asia/Dhaka'));

    expect($data['kpis']['reach']['value'])->toBe(10_010)
        // Σ engagements / Σ reach, not the average of 2% and 50%.
        ->and($data['kpis']['engagement_rate']['value'])->toEqualWithDelta(205 / 10_010, 1e-9)
        ->and($data['kpis']['engagement_rate']['change_unit'])->toBe('pp')
        ->and($data['top_posts'])->toHaveCount(2)
        ->and(collect($data['top_posts'])->pluck('excerpt'))->not->toContain('Hidden draft')
        ->and($data['insights']['heatmap'])->toHaveCount(168)
        ->and($data['workspace']['initials'])->toBe('ঢব')
        ->and($data['powered_by'])->toBeFalse();

    $html = reportHtml($this->workspace);

    expect($html)->toContain('ঢাকা বেকস')
        ->toContain('<svg')
        ->toContain('Best time to post')
        ->toContain('Big post')
        ->not->toContain('Hidden draft')
        ->toContain("default-src 'none'; img-src data:; font-src data:")
        ->toContain('dir="auto"');
});

it('escapes post text and never prints user input raw', function () {
    reportPost($this->channel, '2027-03-09 04:00', '<img src="http://evil.test/x.png"><script>alert(1)</script>');

    $html = reportHtml($this->workspace);

    expect($html)->toContain('&lt;img src=&quot;http://evil.test/x.png&quot;&gt;')
        ->not->toContain('<script>alert(1)</script>')
        ->not->toContain('<img src="http://evil.test');

    // The template's only raw echoes are the font CSS and the chart SVG.
    preg_match_all('/\{!!\s*(.*?)\s*!!\}/', file_get_contents(resource_path('views/reports/pdf.blade.php')), $raw);
    expect($raw[1])->toBe(['$fontCss', '$trendSvg']);
});

it('shows "Made with SocialFlow" only on the free plan', function () {
    reportPost($this->channel, '2027-03-09 04:00', 'Hello');

    $this->workspace->update(['plan' => 'free']);
    expect(reportHtml($this->workspace))->toContain('data-powered-by')->toContain('Made with '.config('app.name'));

    $this->workspace->update(['plan' => 'starter']);
    expect(reportHtml($this->workspace))->not->toContain('data-powered-by');

    $this->workspace->update(['plan' => 'agency']);
    expect(reportHtml($this->workspace))->not->toContain('Made with');
});

it('embeds the workspace logo as a data URI, or shows initials', function () {
    Storage::fake('local');
    config(['media.disk' => 'local']);

    expect(reportHtml($this->workspace))->toContain('class="badge"');

    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
    Storage::disk('local')->put('logo.png', $png);
    ReportBranding::saveLogo($this->workspace, ['disk' => 'local', 'path' => 'logo.png', 'mime' => 'image/png']);

    expect(reportHtml($this->workspace))->toContain('src="data:image/png;base64,'.base64_encode($png).'"');
});

it('renders Bangla with conjuncts into a real PDF (Chrome)', function () {
    realChromeRenderer();
    reportPost($this->channel, '2027-03-09 04:00', 'আমাদের দোকানে নতুন ক্ষীরের কেক, যন্ত্র ও স্কুল');

    $pdf = renderReport($this->workspace);

    expect($pdf)->toStartWith('%PDF');

    $text = squashText(popplerOn('pdftotext', $pdf));
    foreach (['ঢাকাবেকস', 'ক্ষীরের', 'যন্ত্র', 'স্কুল'] as $word) {
        expect($text)->toContain(squashText($word));
    }

    expect(popplerOn('pdffonts', $pdf))->toMatch('/HindSiliguri\S*\s.*yes\s+yes/');
});

it('renders Bangla, Arabic, Hindi, Japanese, Thai and Korean with embedded subset fonts', function () {
    realChromeRenderer();
    $samples = [
        'bn' => 'ক্ষমতা স্কুল',
        'ar' => 'مرحبا بالعالم',
        'hi' => 'नमस्ते दुनिया क्षत्रिय',
        'ja' => 'こんにちは世界',
        'th' => 'สวัสดีชาวโลก',
        'ko' => '안녕하세요 세계',
    ];

    // The PDF lists the top 5 posts: Japanese and Thai share one.
    $posts = [$samples['bn'], $samples['ar'], $samples['hi'], $samples['ja'].' · '.$samples['th'], $samples['ko']];

    foreach ($posts as $i => $text) {
        reportPost($this->channel, '2027-03-09 0'.($i + 1).':00', $text, ['reach' => 1000 - $i, 'likes' => 50]);
    }

    $pdf = renderReport($this->workspace);
    $text = squashText(popplerOn('pdftotext', $pdf));
    $fonts = popplerOn('pdffonts', $pdf);

    foreach ($samples as $lang => $sample) {
        // pdftotext may emit an RTL run in visual order; accept either.
        $found = str_contains($text, squashText($sample))
            || str_contains($text, squashText(implode(' ', array_reverse(explode(' ', $sample)))));
        expect($found)->toBeTrue("{$lang} text missing from the PDF");
    }

    foreach (['HindSiliguri', 'NotoSansArabic', 'NotoSansDevanagari', 'NotoSansJP', 'NotoSansKR', 'NotoSansThai'] as $font) {
        expect($fonts)->toMatch("/{$font}\\S*\\s.*yes\\s+yes\\s+yes/");
    }

    fwrite(STDERR, sprintf("\n  [report size] multi-script PDF: %d KB\n", intdiv(strlen($pdf), 1024)));
    expect(strlen($pdf))->toBeLessThan(2 * 1024 * 1024);
});

it('embeds no CJK font when the report has no CJK text', function () {
    realChromeRenderer();
    $this->workspace->update(['name' => 'Dhaka Bakes']);
    reportPost($this->channel, '2027-03-09 04:00', 'Plain Latin text only');

    $pdf = renderReport($this->workspace);
    $fonts = popplerOn('pdffonts', $pdf);

    fwrite(STDERR, sprintf("\n  [report size] Latin-only PDF: %d KB\n", intdiv(strlen($pdf), 1024)));

    expect(strlen($pdf))->toBeLessThan(300 * 1024)
        ->and($fonts)->not->toContain('NotoSansJP')
        ->and($fonts)->not->toContain('NotoSansSC')
        ->and($fonts)->not->toContain('NotoSansKR')
        ->and($fonts)->toContain('InstrumentSans');
});

it('loads nothing from the network and runs no script while rendering (Chrome)', function () {
    $renderer = realChromeRenderer();

    // A local listener that counts every connection it accepts.
    $hits = tempnam(sys_get_temp_dir(), 'hits');
    $portFile = tempnam(sys_get_temp_dir(), 'port');
    file_put_contents($hits, '0');
    $listener = new Process([PHP_BINARY, '-r', '
        $s = stream_socket_server("tcp://127.0.0.1:0", $e, $es);
        file_put_contents($argv[1], explode(":", stream_socket_get_name($s, false))[1]);
        $n = 0; $end = time() + 30;
        while (time() < $end) { if ($c = @stream_socket_accept($s, 0.2)) { $n++; file_put_contents($argv[2], (string) $n); fclose($c); } }
    ', $portFile, $hits]);
    $listener->start();

    $port = null;
    for ($i = 0; $i < 50 && ! $port; $i++) {
        usleep(100_000);
        $port = (int) trim((string) file_get_contents($portFile));
    }
    expect($port)->toBeGreaterThan(0);

    $evil = "<img src=\"http://127.0.0.1:{$port}/x.png\"> <script>document.title='pwned'</script> "
        ."<link rel=stylesheet href=\"http://localhost:{$port}/a.css\">";
    reportPost($this->channel, '2027-03-09 04:00', $evil);

    $pdf = renderReport($this->workspace);

    // Also a page with real (unescaped) tags, straight into the renderer:
    // the renderer itself must block them, not only the template's escaping.
    $raw = $renderer->render("<!DOCTYPE html><html><body><p>Raw</p><img src=\"http://127.0.0.1:{$port}/raw.png\">"
        ."<img src=\"http://localhost:{$port}/l.png\"><link rel=stylesheet href=\"http://127.0.0.1:{$port}/r.css\">"
        ."<iframe src=\"http://127.0.0.1:{$port}/f\"></iframe><script>document.body.append('JS-RAN')</script></body></html>");

    usleep(300_000);
    $listener->stop(0);

    expect((int) file_get_contents($hits))->toBe(0)
        ->and(popplerOn('pdftotext', $pdf))->toContain('<img src=')->toContain('<script>')
        ->and(popplerOn('pdftotext', $raw))->not->toContain('JS-RAN')
        ->and($renderer->blocked)->not->toBeEmpty();

    @unlink($hits);
    @unlink($portFile);
});

it('sends Gotenberg the HTML with network idle skipped', function () {
    Http::fake(['gotenberg.test/*' => Http::response('%PDF-1.7 fake', 200)]);

    $pdf = (new GotenbergPdfRenderer('http://gotenberg.test'))->render('<p>hi</p>');

    expect($pdf)->toStartWith('%PDF');
    Http::assertSent(function (Request $request) {
        $fields = collect($request->data())->pluck('contents', 'name');

        return $request->url() === 'http://gotenberg.test/forms/chromium/convert/html'
            && $fields['skipNetworkIdleEvent'] === 'true'
            && $fields['printBackground'] === 'true'
            && $fields['files'] === '<p>hi</p>';
    });
});

it('uses the fake renderer in tests', function () {
    expect(app(PdfRenderer::class))->toBeInstanceOf(FakePdfRenderer::class);
});

/**
 * Listening TCP sockets ("ip:port"), from /proc/net/tcp and tcp6 (state 0A).
 *
 * @return array<int, string>
 */
function listeningSockets(): array
{
    $sockets = [];

    foreach (array_filter(['/proc/net/tcp', '/proc/net/tcp6'], 'is_readable') as $file) {
        foreach (array_slice(file($file, FILE_IGNORE_NEW_LINES) ?: [], 1) as $line) {
            $cols = preg_split('/\s+/', trim($line));

            if (($cols[3] ?? null) === '0A') {
                $sockets[] = $cols[1];
            }
        }
    }

    return array_values(array_unique($sockets));
}

it('talks to Chrome over a pipe, never a DevTools port, and closes it after the render', function () {
    if (! is_readable('/proc/net/tcp')) {
        test()->markTestSkipped('Needs Linux /proc.');
    }

    $renderer = realChromeRenderer();
    reportPost($this->channel, '2027-03-09 04:00', 'Pipe only');

    $before = listeningSockets();
    $during = null;
    $activePortFile = null;
    $renderer->beforeClose = function (int $pid, string $profile) use (&$during, &$activePortFile): void {
        expect(file_exists("/proc/{$pid}"))->toBeTrue();
        $during = listeningSockets();
        $activePortFile = file_exists($profile.'/DevToolsActivePort');
    };

    $pdf = renderReport($this->workspace);

    expect($pdf)->toStartWith('%PDF')
        ->and($renderer->lastCommand)->toContain('--remote-debugging-pipe')
        ->and(implode(' ', $renderer->lastCommand))->not->toContain('--remote-debugging-port')
        ->not->toContain('--remote-debugging-address')
        // While Chrome was running: no new listening port, no DevTools port file.
        ->and($during)->not->toBeNull()
        ->and(array_diff($during, $before))->toBe([])
        ->and($activePortFile)->toBeFalse();

    // After the render, Chrome is gone and nothing new is listening.
    usleep(200_000);
    expect(file_exists("/proc/{$renderer->lastPid}"))->toBeFalse()
        ->and(array_diff(listeningSockets(), $before))->toBe([]);
});
