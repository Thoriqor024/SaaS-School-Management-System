<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @php $settings = \App\Models\SystemSetting::current(); @endphp
    <title inertia>{{ $settings->seo_title ?: ($settings->system_name ?? config('app.name', 'SiswaHub')) }}</title>

    @if ($settings->seo_description)
        <meta name="description" content="{{ $settings->seo_description }}">
    @endif
    @if ($settings->seo_keywords)
        <meta name="keywords" content="{{ $settings->seo_keywords }}">
    @endif

    @php $favicon = $settings->favicon_path; @endphp
    @if ($favicon)
        <link rel="icon" href="{{ \App\Support\Media::photoUrl($favicon) }}">
    @else
        <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><rect width='100' height='100' rx='24' fill='%234f46e5'/><text x='50' y='68' font-size='54' font-family='Arial' font-weight='bold' fill='white' text-anchor='middle'>S</text></svg>">
    @endif

    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/app.jsx'])
    @inertiaHead
</head>
<body class="h-full font-sans">
    @inertia
</body>
</html>
