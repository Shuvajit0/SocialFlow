<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Scheduled report emails · {{ config('app.name') }}</title>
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
        <h1>You're unsubscribed</h1>
        <p>You won't get the scheduled analytics report of <strong dir="auto">{{ $workspaceName }}</strong> any more. A workspace admin can add you back in the workspace settings.</p>
    @else
        <h1>Stop receiving this report?</h1>
        <p>You'll no longer get the scheduled analytics report email of <strong dir="auto">{{ $workspaceName }}</strong>.</p>
        <form method="POST" action="{{ $action }}">
            <button type="submit" data-test="unsubscribe">Unsubscribe</button>
        </form>
    @endif
</main>
</body>
</html>
