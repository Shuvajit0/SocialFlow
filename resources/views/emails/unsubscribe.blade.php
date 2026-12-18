<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{{ __('Email preferences') }} · {{ config('app.name') }}</title>
<style>
body { font-family: 'Instrument Sans', 'Hind Siliguri', 'Noto Sans', system-ui, sans-serif; background: #f9fafb; color: #111827; display: flex; min-height: 100vh; align-items: center; justify-content: center; margin: 0; }
main { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 32px; max-width: 420px; text-align: center; }
button { background: #4f46e5; color: #fff; border: 0; border-radius: 8px; padding: 10px 18px; font-size: 15px; cursor: pointer; }
p { color: #4b5563; }
</style>
</head>
<body>
<main>
    @if ($done)
        <h1>{{ __("You're unsubscribed") }}</h1>
        <p>{{ __('You will no longer get these emails: :label. You can turn them back on in your notification settings.', ['label' => __($label)]) }}</p>
    @else
        <h1>{{ __('Stop these emails?') }}</h1>
        <p>{{ __('You will no longer get these emails: :label.', ['label' => __($label)]) }}</p>
        <form method="POST" action="{{ $action }}">
            <button type="submit" data-test="unsubscribe">{{ __('Unsubscribe') }}</button>
        </form>
    @endif
</main>
</body>
</html>
