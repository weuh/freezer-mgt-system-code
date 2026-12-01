<?php
declare(strict_types=1);

require_once __DIR__ . '/session.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.html', true, 303);
    exit;
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Loading your SubZero dashboard.">
    <meta http-equiv="refresh" content="2;url=index.php">
    <title>Loading your workspace | SubZero</title>
    <style>
        :root {
            color-scheme: light;
            --ink: #172a3a;
            --muted: #778896;
            --teal: #168c87;
            --nav: #142b3b;
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif;
        }
        * { box-sizing: border-box; }
        body {
            display: grid;
            min-width: 320px;
            min-height: 100vh;
            margin: 0;
            place-items: center;
            color: var(--ink);
            background: radial-gradient(ellipse at 50% 36%, #e3f3f1 0, transparent 38%), #f5f8fa;
        }
        .loading-card {
            width: min(100% - 36px, 420px);
            padding: 42px 32px;
            border: 1px solid #e5ecef;
            border-radius: 16px;
            background: #fff;
            box-shadow: 0 12px 40px #172a3a0b;
            text-align: center;
        }
        .brand {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            color: var(--nav);
            font-size: 19px;
            font-weight: 750;
            letter-spacing: -.6px;
            text-decoration: none;
        }
        .brand-mark {
            display: grid;
            width: 36px;
            height: 36px;
            place-items: center;
            border-radius: 11px;
            color: #fff;
            background: #188f89;
        }
        .brand-mark svg { width: 20px; height: 20px; }
        .loader {
            width: 42px;
            height: 42px;
            margin: 38px auto 19px;
            border: 3px solid #e4f2f0;
            border-top-color: var(--teal);
            border-radius: 50%;
            animation: spin .8s linear infinite;
        }
        h1 { margin: 0; font-size: 20px; font-weight: 700; letter-spacing: -.5px; }
        .message { margin: 9px 0 0; color: var(--muted); font-size: 12px; line-height: 1.6; }
        .fallback {
            display: inline-block;
            margin-top: 23px;
            color: var(--teal);
            font-size: 11px;
            font-weight: 650;
            text-decoration: none;
        }
        .fallback:hover { text-decoration: underline; }
        @keyframes spin { to { transform: rotate(360deg); } }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { animation-duration: .01ms !important; animation-iteration-count: 1 !important; scroll-behavior: auto !important; }
        }
    </style>
</head>
<body>
    <main class="loading-card" aria-labelledby="loadingTitle">
        <a class="brand" href="index.php" aria-label="SubZero home">
            <span class="brand-mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2v20M4 7l16 10M4 17 20 7M8 4l4 2 4-2M8 20l4-2 4 2M3 10l1 4-2 3M22 7l-1 4 2 3M2 7l3 1 1-3M18 19l1-3 3 1"/></svg></span>
            SubZero
        </a>
        <div class="loader" role="img" aria-label="Loading"></div>
        <h1 id="loadingTitle">Preparing your workspace</h1>
        <p class="message" role="status" aria-live="polite">Please wait while we take you to your dashboard.</p>
        <a class="fallback" href="index.php">Continue to dashboard</a>
    </main>
</body>
</html>
