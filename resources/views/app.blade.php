<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        @if (config('security.noindex'))
            <meta name="robots" content="noindex, nofollow">
        @endif

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
            (function() {
                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{-- Inline style to set the HTML background color based on our theme in app.css --}}
        <style>
            html {
                background-color: #ddeaf6;
            }

            html.dark {
                background-color: #0a1430;
            }
        </style>

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        @foreach (\App\Support\FontPreloads::urls() as $font)
            <link rel="preload" href="{{ $font }}" as="font" type="font/woff2" crossorigin>
        @endforeach

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx", ...\App\Support\PageLayouts::for($page['component'])])
        @php($seo = $page['props']['seo'] ?? null)
        <x-inertia::head>
            @if (is_array($seo))
                {{-- Public pages (App\Support\Seo): rendered here for crawlers and link
                     previews. The data-inertia keys match resources/js/components/seo-head.tsx,
                     so the browser updates them on navigation instead of duplicating them. --}}
                <title data-inertia="">{{ $seo['full_title'] }}</title>
                <meta name="description" content="{{ $seo['description'] }}" data-inertia="description">
                <link rel="canonical" href="{{ $seo['canonical'] }}" data-inertia="canonical">
                @if (! $seo['index'] && ! config('security.noindex'))
                    <meta name="robots" content="noindex" data-inertia="robots">
                @endif
                <meta property="og:type" content="{{ $seo['og']['type'] }}" data-inertia="og:type">
                <meta property="og:site_name" content="{{ $seo['og']['site_name'] }}" data-inertia="og:site_name">
                <meta property="og:url" content="{{ $seo['og']['url'] }}" data-inertia="og:url">
                <meta property="og:title" content="{{ $seo['og']['title'] }}" data-inertia="og:title">
                <meta property="og:description" content="{{ $seo['og']['description'] }}" data-inertia="og:description">
                <meta property="og:image" content="{{ $seo['og']['image'] }}" data-inertia="og:image">
                <meta property="og:image:width" content="{{ $seo['og']['image_width'] }}" data-inertia="og:image:width">
                <meta property="og:image:height" content="{{ $seo['og']['image_height'] }}" data-inertia="og:image:height">
                <meta name="twitter:card" content="{{ $seo['twitter']['card'] }}" data-inertia="twitter:card">
                <meta name="twitter:title" content="{{ $seo['twitter']['title'] }}" data-inertia="twitter:title">
                <meta name="twitter:description" content="{{ $seo['twitter']['description'] }}" data-inertia="twitter:description">
                <meta name="twitter:image" content="{{ $seo['twitter']['image'] }}" data-inertia="twitter:image">
            @else
                <title>{{ config('app.name', 'SocialFlow') }}</title>
            @endif
        </x-inertia::head>
        @if (! empty($jsonLd))
            {{-- Structured data (view data, not page props): real facts only, no ratings or reviews. --}}
            @foreach ($jsonLd as $item)
                <script type="application/ld+json" nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">{!! json_encode($item, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
            @endforeach
        @endif
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
