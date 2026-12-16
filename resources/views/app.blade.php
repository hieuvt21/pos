<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />
        <title inertia>{{ config('app.name') }}</title>
        @php($pwa = $page['props']['pwa'] ?? null)
        <link rel="manifest" href="{{ $pwa['manifest'] ?? '/manifest.webmanifest' }}" />
        @if (! empty($pwa['icon']))
            <link rel="apple-touch-icon" href="{{ $pwa['icon'] }}" />
        @endif
        <meta name="apple-mobile-web-app-title" content="{{ $pwa['name'] ?? config('app.name') }}" />
        <meta name="mobile-web-app-capable" content="yes" />
        <meta name="apple-mobile-web-app-capable" content="yes" />
        <meta name="apple-mobile-web-app-status-bar-style" content="default" />
        @routes
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        <x-inertia::head />
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
