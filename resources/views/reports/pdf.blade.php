{{--
    PDF analytics report (App\Services\Reports\ReportPdf). Rendered by headless
    Chrome / Gotenberg with JavaScript off and only data: URIs allowed.

    SECURITY: every value is printed escaped with {{ }}. The only raw outputs
    are $fontCss (built by ReportFonts from the committed font files) and
    $trendSvg (built by ReportCharts from numbers and dates); neither contains
    user input. Never add another raw echo here.
--}}
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta http-equiv="Content-Security-Policy" content="default-src 'none'; img-src data:; font-src data:; style-src 'unsafe-inline'">
<title>{{ $workspace['name'] }} · {{ $period['label'] }}</title>
<style>
{!! $fontCss !!}
@page { size: A4; margin: 16mm 14mm 18mm; }
* { box-sizing: border-box; }
html, body { margin: 0; padding: 0; }
body { color: #111827; font-size: 10.5pt; line-height: 1.45; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
h1 { font-size: 18pt; margin: 0; font-weight: 600; }
h2 { font-size: 12pt; margin: 0 0 8px; font-weight: 600; }
.muted { color: #6b7280; }
.small { font-size: 8.5pt; }
header { display: flex; align-items: center; gap: 12px; border-bottom: 2px solid #4f46e5; padding-bottom: 10px; margin-bottom: 14px; }
.logo { width: 44px; height: 44px; border-radius: 8px; object-fit: contain; }
.badge { width: 44px; height: 44px; border-radius: 8px; background: #4f46e5; color: #fff; display: flex; align-items: center; justify-content: center; font-weight: 600; font-size: 14pt; }
section { margin-bottom: 16px; page-break-inside: avoid; break-inside: avoid; }
.kpis { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; }
.kpi { border: 1px solid #e5e7eb; border-radius: 8px; padding: 8px 10px; }
.kpi .value { font-size: 15pt; font-weight: 600; }
.up { color: #047857; } .down { color: #b91c1c; }
table { width: 100%; border-collapse: collapse; }
th { text-align: left; font-weight: 600; font-size: 8.5pt; color: #6b7280; border-bottom: 1px solid #e5e7eb; padding: 4px 6px; }
td { border-bottom: 1px solid #f3f4f6; padding: 5px 6px; vertical-align: top; }
td.num, th.num { text-align: right; white-space: nowrap; }
.post-text { unicode-bidi: plaintext; overflow-wrap: anywhere; }
.heatmap td { padding: 0; border: 1px solid #fff; height: 11px; }
.heatmap th { font-size: 7pt; padding: 0 2px; border: 0; text-align: center; font-weight: 400; }
.heatmap th.day { text-align: right; padding-right: 4px; }
.cols { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
footer { margin-top: 18px; border-top: 1px solid #e5e7eb; padding-top: 6px; display: flex; justify-content: space-between; }
footer a { color: #4f46e5; text-decoration: none; }
</style>
</head>
<body>
<header>
    @if ($workspace['logo'])
        <img class="logo" src="{{ $workspace['logo'] }}" alt="">
    @else
        <div class="badge" dir="auto">{{ $workspace['initials'] }}</div>
    @endif
    <div>
        <h1 dir="auto">{{ $workspace['name'] }}</h1>
        <div class="muted">
            Analytics report · {{ $period['label'] }}
            @if ($channel) · <span dir="auto">{{ $channel['name'] }}</span> ({{ $channel['platform'] }}) @endif
        </div>
        <div class="muted small">Compared with {{ $period['previous_label'] }}, read as it looked then · Times in {{ $period['timezone'] }}</div>
    </div>
</header>

<section>
    <div class="kpis">
        @foreach ($kpiLabels as $key => $label)
            @php($kpi = $kpis[$key])
            <div class="kpi" data-kpi="{{ $key }}">
                <div class="muted small">{{ $label }}</div>
                <div class="value">{{ \App\Services\Reports\ReportFormat::kpiValue($key, $kpi) }}</div>
                <div class="small {{ ($kpi['change'] ?? 0) > 0 ? 'up' : (($kpi['change'] ?? 0) < 0 ? 'down' : 'muted') }}">
                    {{ \App\Services\Reports\ReportFormat::change($kpi) }}
                </div>
            </div>
        @endforeach
    </div>
    <div class="muted small" style="margin-top:6px">{{ number_format($posts) }} published {{ $posts === 1 ? 'post' : 'posts' }} in this period. Engagement rate = all engagements ÷ all reach.</div>
</section>

<section>
    <h2>Reach per day</h2>
    {!! $trendSvg !!}
</section>

<section>
    <h2>Top posts</h2>
    @if ($top_posts === [])
        <p class="muted">No published posts with reach in this period.</p>
    @else
        <table>
            <thead><tr><th>Post</th><th>Channel</th><th class="num">Reach</th><th class="num">Engagements</th><th class="num">Rate</th></tr></thead>
            <tbody>
            @foreach ($top_posts as $post)
                <tr>
                    <td><div class="post-text" dir="auto">{{ $post['excerpt'] }}</div>
                        <div class="muted small">{{ $post['published_at'] ? \Carbon\CarbonImmutable::parse($post['published_at'])->setTimezone($period['timezone'])->format('M j, H:i') : '' }}</div></td>
                    <td><span dir="auto">{{ $post['channel_name'] }}</span><div class="muted small">{{ $post['platform_label'] }}</div></td>
                    <td class="num">{{ number_format($post['reach']) }}</td>
                    <td class="num">{{ number_format($post['engagements']) }}</td>
                    <td class="num">{{ \App\Services\Reports\ReportFormat::rate($post['engagement_rate']) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
</section>

@if ($platforms !== [])
<section>
    <h2>By platform</h2>
    <table>
        <thead><tr><th>Platform</th><th class="num">Posts</th><th class="num">Reach</th><th class="num">Impressions</th><th class="num">Engagement rate</th></tr></thead>
        <tbody>
        @foreach ($platforms as $platform)
            <tr><td>{{ $platform['label'] }}</td><td class="num">{{ number_format($platform['posts']) }}</td><td class="num">{{ number_format($platform['reach']) }}</td><td class="num">{{ number_format($platform['impressions']) }}</td><td class="num">{{ \App\Services\Reports\ReportFormat::rate($platform['engagement_rate']) }}</td></tr>
        @endforeach
        </tbody>
    </table>
</section>
@endif

<section>
    <h2>Best time to post</h2>
    <div class="muted small" style="margin-bottom:6px">Last {{ $insights['days'] }} days, each post's 7-day numbers ({{ number_format($insights['posts']) }} posts). Darker = higher engagement rate; grey = not enough posts.</div>
    <table class="heatmap">
        <thead><tr><th></th>@for ($h = 0; $h < 24; $h++)<th>{{ $h % 3 === 0 ? $h : '' }}</th>@endfor</tr></thead>
        <tbody>
        @foreach (\App\Models\TimeSlot::DAYS as $d => $dayName)
            <tr><th class="day">{{ mb_substr($dayName, 0, 3) }}</th>
            @for ($h = 0; $h < 24; $h++)
                @php($cell = $insights['heatmap'][$d * 24 + $h])
                <td style="background: {{ \App\Services\Reports\ReportFormat::heatColor($cell['engagement_rate'], $insights['min_rate'], $insights['max_rate']) }}"></td>
            @endfor
            </tr>
        @endforeach
        </tbody>
    </table>
    <div class="cols" style="margin-top:10px">
        <div>
            <h2>Best times</h2>
            @if ($insights['best_times'] === [])
                <p class="muted small">Not enough posts yet.</p>
            @else
                <table><tbody>
                @foreach ($insights['best_times'] as $slot)
                    <tr><td>{{ $slot['label'] }}</td><td class="num">{{ \App\Services\Reports\ReportFormat::rate($slot['engagement_rate']) }}</td><td class="num muted">{{ $slot['posts'] }} posts</td></tr>
                @endforeach
                </tbody></table>
            @endif
        </div>
        <div>
            <h2>Content type</h2>
            <table><tbody>
            @foreach ($insights['content_types'] as $type)
                <tr><td>{{ $type['label'] }}</td><td class="num">{{ \App\Services\Reports\ReportFormat::rate($type['engagement_rate']) }}</td><td class="num muted">{{ $type['posts'] }} posts</td></tr>
            @endforeach
            </tbody></table>
        </div>
    </div>
</section>

<footer class="small muted">
    <span>Generated {{ $generated_at }} ({{ $period['timezone'] }})</span>
    @if ($powered_by)
        <a href="{{ $app_url }}" data-powered-by>Made with {{ $app_name }}</a>
    @endif
</footer>
</body>
</html>
