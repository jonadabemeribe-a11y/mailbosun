<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#070c18">
    <link rel="icon" href="/icons/favicon-64.png">
    <link rel="manifest" href="/manifest.webmanifest">
    <title>Live map · {{ config('guard.company') }} MailBosun</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet">
    <style>
        html, body { margin: 0; height: 100%; background: #070c18; overflow: hidden; font-family: 'Inter', ui-sans-serif, system-ui, sans-serif; }
    </style>
    @include('filament.mail-origins-map-script')
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.1/dist/cdn.min.js"></script>
</head>
<body>
    @include('map.live-map', ['initial' => $initial, 'page' => true])
</body>
</html>
