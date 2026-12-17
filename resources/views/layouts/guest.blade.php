{{-- | KB @CerberRus00 - Nexus Invest Team --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#0e0e0e">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>{{ $title ? $title.' · '.config('app.name') : config('app.name') }}</title>
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=manrope:400,500,600,700,800&display=swap" rel="stylesheet" />
        <link rel="icon" href="{{ asset('images/logo-gnd-mark.png') }}" type="image/png">
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body
        class="auth-page"
        x-data="processingGate()"
        data-processing-title="{{ __('aml.processing_title') }}"
        data-processing-body="{{ __('aml.processing_body') }}"
        data-processing-error="{{ __('aml.processing_error') }}"
    >
        <main class="auth-shell">
            <a class="auth-brand" href="{{ route('login') }}" aria-label="{{ config('app.name') }}">
                <x-application-logo variant="hero" />
            </a>
            <section class="auth-card">
                <div class="auth-heading">
                    <span class="eyebrow">ЗАЩИЩЁННЫЙ ВХОД</span>
                    <h1>С возвращением</h1>
                    <p>Войдите, чтобы продолжить работу в {{ config('app.name') }}.</p>
                </div>
                {{ $slot }}
                <p class="auth-switch">{{ __('aml.sign_in_hint') }}</p>
            </section>
            <footer class="auth-footer">
                <span><i class="status-dot"></i> Защищённая рабочая область</span>
                <span>© {{ date('Y') }} {{ config('app.name') }}</span>
            </footer>
        </main>
        <x-processing-overlay />
    </body>
</html>
