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
        {{-- Loại thiết bị + tắt màu nền: đặt trước khi vẽ trang để không nháy màu. JS dùng lại data-device (useBranding.js). --}}
        <script>
            (function (on) {
                var root = document.documentElement;
                var touch = window.matchMedia('(pointer: coarse)').matches || (navigator.maxTouchPoints > 1 && !window.matchMedia('(any-pointer: fine)').matches);
                var side = Math.min(screen.width, screen.height); // cạnh ngắn: xoay ngang vẫn là điện thoại
                root.dataset.device = !touch ? 'pc' : side < 600 ? 'phone' : 'tablet';
                root.dataset.tint = on[root.dataset.device] === false ? 'off' : 'on';
            })({{ Js::from((object) ($page['props']['branding']['background_on'] ?? [])) }});
        </script>
        @routes
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        <x-inertia::head />
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
