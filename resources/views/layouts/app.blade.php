{{-- | KB @CerberRus00 - Nexus Invest Team --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>{{ $title ? $title.' · '.config('app.name') : config('app.name') }}</title>
        <meta name="theme-color" content="#0e0e0e">
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=manrope:400,500,600,700,800&display=swap" rel="stylesheet" />
        <link rel="icon" href="{{ asset('images/logo-gnd-mark.png') }}" type="image/png">
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body
        class="font-sans antialiased text-mist"
        x-data="processingGate()"
        data-processing-title="{{ __('aml.processing_title') }}"
        data-processing-body="{{ __('aml.processing_body') }}"
        data-processing-error="{{ __('aml.processing_error') }}"
    >
        <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-md focus:bg-lime focus:px-3 focus:py-2 focus:text-ink">{{ __('aml.skip_content') }}</a>
        <div class="min-h-screen flex flex-col">
            @include('layouts.navigation')

            @isset($header)
                <header class="border-b border-line bg-ink/80 backdrop-blur-md">
                    <div class="page py-6">
                        {{ $header }}
                    </div>
                </header>
            @endisset

            <main id="main" class="flex-1">
                {{ $slot }}
            </main>

            <x-site-footer />
        </div>
        <x-processing-overlay />
    </body>
</html>
