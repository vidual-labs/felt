<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ isset($title) ? $title.' · felt' : 'felt' }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="flex min-h-screen items-center justify-center font-sans">
    <main class="w-full max-w-sm px-4">
        <div class="mb-8 flex flex-col items-center gap-2 text-center">
            <x-felt-mark class="h-10 w-10 text-felt-700" />
            <h1 class="text-2xl font-semibold">felt</h1>
            <p class="muted">Audience research and targeting specs for your clients.</p>
        </div>
        {{ $slot }}
    </main>
    @livewireScripts
</body>
</html>
