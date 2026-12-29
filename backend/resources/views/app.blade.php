<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@100;200;300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Kanit:ital,wght@0,100;0,200;0,300;0,400;0,500;0,600;0,700;0,800;0,900;1,100;1,200;1,300;1,400;1,500;1,600;1,700;1,800;1,900&display=swap" rel="stylesheet">
    {{-- The stylesheet of the old site, unchanged. The libraries come after it, as they did there. --}}
    <link rel="stylesheet" href="/css/style.css?v=6">
    @vite('src/app.ts')
    <link rel="icon" type="image/png" href="/img/favicon.png">
    @inject('settings', 'App\Domains\Settings\Settings')
    {{-- Only the real site measures its visitors, not a test address. --}}
    @php($measures = in_array(request()->getHost(), config('site.hosts'), true))
    @if ($measures && $analytics = $settings->get('google_analytics_id'))
        <script async src="https://www.googletagmanager.com/gtag/js?id={{ $analytics }}"></script>
        <script>
            window.dataLayer = window.dataLayer || [];
            function gtag(){dataLayer.push(arguments);}
            gtag('js', new Date());
            gtag('config', @js($analytics));
        </script>
    @endif
    @if ($measures && $leadinfo = $settings->get('leadinfo_id'))
        <script>
            (function(l,e,a,d,i,n,f,o){if(!l[i]){l.GlobalLeadinfoNamespace=l.GlobalLeadinfoNamespace||[];
                l.GlobalLeadinfoNamespace.push(i);l[i]=function(){(l[i].q=l[i].q||[]).push(arguments)};l[i].t=l[i].t||n;
                l[i].q=l[i].q||[];o=e.createElement(a);f=e.getElementsByTagName(a)[0];o.async=1;o.src=d;f.parentNode.insertBefore(o,f);}
            }(window,document,'script','https://cdn.leadinfo.net/ping.js','leadinfo',@js($leadinfo)));
        </script>
    @endif
    @inertiaHead
</head>
<body>
    @inertia
</body>
</html>
