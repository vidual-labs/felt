<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ isset($title) ? $title.' · felt' : 'felt' }}</title>
    @include('partials.head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="relative flex min-h-screen items-center justify-center font-sans">
    <x-theme-toggle class="absolute right-4 top-4" />
    <main class="w-full max-w-sm px-4">
        <div class="mb-8 flex flex-col items-center gap-2 text-center">
            <h1 class="text-2xl font-semibold">
                <a href="{{ url('/') }}" class="flex flex-col items-center gap-2">
                    <x-felt-mark class="h-11 w-11 text-felt-700" />
                    felt
                </a>
            </h1>
            <p class="muted">Audience research and targeting specs for your clients.</p>
        </div>
        {{ $slot }}
    </main>
    @livewireScripts
</body>
</html>
