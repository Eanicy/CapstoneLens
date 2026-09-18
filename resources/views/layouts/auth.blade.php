<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $title ?? 'Account' }} - CapstoneLens</title>
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Material+Symbols+Outlined:wght@300..600&display=swap" rel="stylesheet">
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="auth-page">
        <main class="auth-shell">
            <a class="auth-brand" href="{{ route('login') }}">
                <span class="brand-mark"><span class="material-symbols-outlined">school</span></span>
                <span>CapstoneLens</span>
            </a>

            <section class="auth-card" aria-labelledby="auth-title">
                @yield('content')
            </section>
        </main>
    </body>
</html>
