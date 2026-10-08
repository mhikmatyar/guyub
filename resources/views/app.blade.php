<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#1F5C3F">

        {{-- Tema (F-21) dipasang sebelum halaman digambar, supaya mode gelap tidak berkedip terang dulu. --}}
        {{-- Pengurus yang sedang login memakai pilihan di akunnya; selain itu pilihan yang tersimpan di HP ini. --}}
        @php
            $accountTheme = app(\App\Support\Tenancy\TenantContext::class)->has() ? auth()->user()?->preferred_theme : null;
            $accountTheme = $accountTheme === 'dark' || $accountTheme === 'light' ? $accountTheme : null;
        @endphp
        <script>
            (function () {
                var theme = 'light';
                var account = @json($accountTheme);
                try {
                    if (account) {
                        theme = account;
                        localStorage.setItem('guyub-theme', account);
                    } else if (localStorage.getItem('guyub-theme') === 'dark') {
                        theme = 'dark';
                    }
                } catch (error) {}
                document.documentElement.dataset.theme = theme;
            })();
        </script>

        <title inertia>{{ config('app.name', 'Guyub') }}</title>

        {{-- PWA: ikon dan layar penuh saat ditambahkan ke layar utama HP. Manifestnya per perumahan. --}}
        @php($pwaTenant = app(\App\Support\Tenancy\TenantContext::class)->get())
        @if ($pwaTenant !== null)
            <link rel="manifest" href="/{{ $pwaTenant->slug }}/manifest.webmanifest">
        @endif
        <link rel="icon" type="image/png" sizes="192x192" href="/icons/guyub-192.png">
        <link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
        <meta name="apple-mobile-web-app-title" content="Guyub">
        <meta name="mobile-web-app-capable" content="yes">

        @fonts

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @inertiaHead
    </head>
    <body>
        @inertia
    </body>
</html>
