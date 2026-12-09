<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#060a14">
    <link rel="icon" href="/icons/favicon-64.png">
    <link rel="manifest" href="/manifest.webmanifest">
    <title>{{ config('guard.company') }} MailBosun</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet">
    <style>
        body { margin: 0; min-height: 100vh; padding: 16px; box-sizing: border-box; display: grid; place-items: center; color: #e6e8eb;
            font-family: 'Inter', ui-sans-serif, system-ui, sans-serif; background: #060a14;
            background-image: radial-gradient(900px 500px at 15% -10%, rgba(56,189,248,.12), transparent 60%), radial-gradient(700px 400px at 100% 0%, rgba(129,140,248,.10), transparent 55%); }
        .card { width: 100%; max-width: 440px; background: linear-gradient(180deg, rgba(17,27,48,.95), rgba(13,21,38,.95)); border: 1px solid rgba(148,163,184,.14); border-radius: 16px; padding: 28px; box-shadow: 0 20px 50px -20px rgba(0,0,0,.7); }
        .brand { display: flex; align-items: center; gap: 10px; margin-bottom: 18px; font-weight: 700; font-size: 17px; }
        .brand img { width: 40px; height: 40px; }
        .brand small { display: block; font-size: 12px; font-weight: 500; color: #8b98ad; }
        h1 { font-size: 20px; margin: 0 0 8px; color: #ffffff; letter-spacing: -.01em; }
        p { color: #8b98ad; line-height: 1.6; font-size: 13px; }
        label { display: block; font-weight: 600; margin: 14px 0 6px; font-size: 13px; color: #d5d9de; }
        input { width: 100%; box-sizing: border-box; padding: 11px 12px; border: 1px solid rgba(148,163,184,.2); border-radius: 10px; font: inherit; font-size: 16px; background: rgba(2,6,16,.5); color: #e2e8f0; }
        input:focus { outline: none; border-color: #38bdf8; box-shadow: 0 0 0 3px rgba(56,189,248,.25); }
        button { margin-top: 18px; width: 100%; padding: 11px; background: #38bdf8; color: #04101f; border: 0; border-radius: 10px; font: inherit; font-weight: 700; font-size: 14px; cursor: pointer; }
        .error { color: #ff6b6b; margin-top: 8px; font-size: 13px; }
        .qr { text-align: center; margin: 16px 0; }
        .qr svg { background: #fff; padding: 10px; border-radius: 10px; }
        code { background: rgba(2,6,16,.5); color: #7dd3fc; padding: 2px 6px; border-radius: 4px; word-break: break-all; }
        a { color: #38bdf8; }
    </style>
</head>
<body>
    <div class="card">
        <div class="brand"><img src="/images/mailbosun-mark.svg" alt=""><span>MailBosun<small>{{ config('guard.company') }}</small></span></div>
        @yield('content')
    </div>
</body>
</html>
