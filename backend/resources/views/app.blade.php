<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    {{-- The stylesheet of the old site, unchanged. The libraries come after it, as they did there. --}}
    <link rel="stylesheet" href="/css/style.css?v=6">
    @vite('src/app.ts')
    <link rel="icon" type="image/png" href="/img/favicon.png">
    @inject('settings', 'App\Domains\Settings\Settings')
    {{-- What may measure visitors, after they agreed (frontend/src/site/measuring.ts). A test address only asks. --}}
    @if ($analytics = $settings->get('google_analytics_id'))
        <meta name="measure-google-analytics" content="{{ $analytics }}">
    @endif
    @if ($clarity = $settings->get('microsoft_clarity_id'))
        <meta name="measure-clarity" content="{{ $clarity }}">
    @endif
    @if (in_array(request()->getHost(), config('site.hosts'), true))
        <meta name="measure-live" content="1">
    @endif
    @inertiaHead
</head>
<body>
    @inertia
</body>
</html>
