{{-- | KB @CerberRus00 - Nexus Invest Team --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#0e0e0e">
        <title>{{ config('app.name') }}</title>
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=manrope:400,500,600,700,800&display=swap" rel="stylesheet" />
        <link rel="icon" href="{{ asset('images/logo-gnd-mark.png') }}" type="image/png">
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="auth-page">
        <main class="auth-shell">
            <a class="auth-brand" href="{{ route('login') }}" aria-label="{{ config('app.name') }}">
                <x-application-logo variant="hero" />
            </a>

            <section class="auth-card">
                <div class="auth-heading">
                    <span class="eyebrow">AML / SCREENING</span>
                    <h1>{{ config('app.name') }}</h1>
                    <p>Рабочее пространство для AML-проверок, watchlist и отчётов.</p>
                </div>

                @auth
                    <a class="button button-primary button-wide" href="{{ route('dashboard') }}">
                        {{ __('aml.dashboard') }} <span aria-hidden="true">→</span>
                    </a>
                @else
                    <a class="button button-primary button-wide" href="{{ route('login') }}">
                        {{ __('aml.log_in') }} <span aria-hidden="true">→</span>
                    </a>
                @endauth
            </section>

            <footer class="auth-footer">
                <span><i class="status-dot"></i> Nexus Invest Team</span>
                <span>© {{ date('Y') }} {{ config('app.name') }}</span>
            </footer>
        </main>
    </body>
</html>
