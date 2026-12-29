<?php

return [

    'ssr' => [
        'enabled' => (bool) env('INERTIA_SSR_ENABLED', true),
        'url' => env('INERTIA_SSR_URL', 'http://127.0.0.1:13714'),
        // Seconds for one page, that normally takes a few hundredths of one. Without a limit a renderer that hangs holds every worker of PHP.
        'timeout' => (int) env('INERTIA_SSR_TIMEOUT', 4),
        'bundle' => base_path('bootstrap/ssr/ssr.mjs'),
        // On in tests and comparisons: otherwise a page that fails on the server silently falls back to an empty page.
        'throw_on_error' => (bool) env('INERTIA_SSR_THROW_ON_ERROR', false),
    ],

    'pages' => [
        'ensure_pages_exist' => false,
        'paths' => [base_path('../frontend/src/pages')],
        'extensions' => ['vue'],
    ],

];
