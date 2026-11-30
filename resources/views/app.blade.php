<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        {{-- Pages with their own identity (e.g. Fields of Sorrow) pass $meta from the controller. --}}
        @php
            $meta ??= [];
        @endphp
        <meta name="theme-color" content="{{ $meta['theme'] ?? '#121214' }}">
        <meta name="description" content="{{ $meta['description'] ?? $site['site_description'] }}">
        @if ($site['meta_keywords'] && ! $meta)
            <meta name="keywords" content="{{ $site['meta_keywords'] }}">
        @endif
        <meta property="og:site_name" content="{{ $site['site_name'] }}">
        <meta property="og:type" content="website">
        <meta property="og:url" content="{{ url()->current() }}">
        @isset($meta['title'])
            <meta property="og:title" content="{{ $meta['title'] }}">
        @endisset
        <meta property="og:description" content="{{ $meta['description'] ?? $site['site_description'] }}">
        <meta property="og:image" content="{{ $meta['image'] ?? ($site['og_image'] ?: asset('og-image.png')) }}">
        <meta name="twitter:card" content="summary_large_image">

        <link rel="icon" href="{{ $site['favicon'] ?: asset('favicon.svg') }}">
        <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">

        <style>:root { --accent: {{ $site['accent_color'] }}; }</style>

        <title inertia>{{ $meta['title'] ?? $site['site_name'] }}</title>

        {{-- The text fonts are referenced from CSS, so preload them to avoid a late swap. --}}
        @php
            $fonts = str_starts_with($page['component'], 'FieldsOfSorrow/')
                ? ['resources/fonts/fields-of-sorrow/league-gothic.woff2', 'resources/fonts/fields-of-sorrow/old-standard-regular.woff2']
                : ['node_modules/@fontsource-variable/onest/files/onest-latin-wght-normal.woff2', 'node_modules/@fontsource-variable/geist/files/geist-latin-wght-normal.woff2'];
        @endphp
        @foreach ($fonts as $font)
            <link rel="preload" as="font" type="font/woff2" href="{{ Vite::asset($font) }}" crossorigin>
        @endforeach

        @vite(['resources/js/app.js', "resources/js/pages/{$page['component']}.vue"])
        @inertiaHead

        {{-- Google Analytics only loads after consent — see components/legal/CookieConsent.vue. --}}
    </head>
    <body>
        @inertia
    </body>
</html>
