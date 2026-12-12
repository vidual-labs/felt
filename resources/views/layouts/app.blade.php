<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ isset($title) ? $title.' · felt' : 'felt' }}</title>
    @include('partials.head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen font-sans">
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded focus:bg-card focus:px-3 focus:py-2">Skip to content</a>

    <header class="sticky top-0 z-30 border-b border-line bg-card/85 backdrop-blur supports-[backdrop-filter]:bg-card/75">
        <div class="mx-auto flex h-14 max-w-6xl items-center gap-3 px-4 sm:gap-6 sm:px-6">
            <a href="{{ route('projects.index') }}" class="flex items-center gap-2" wire:navigate>
                <x-felt-mark class="h-7 w-7 text-felt-700" />
                <span class="font-serif text-lg font-semibold tracking-tight max-sm:sr-only">felt</span>
            </a>
            <nav class="flex items-center gap-1 text-sm" aria-label="Main">
                <a href="{{ route('projects.index') }}" wire:navigate
                   @class(['whitespace-nowrap rounded-md px-2.5 py-1.5 sm:px-3', 'bg-felt-50 text-felt-800 font-medium' => request()->routeIs('projects.*'), 'text-ink-soft hover:text-ink' => ! request()->routeIs('projects.*')])>Clients</a>
                <a href="{{ route('settings.tokens') }}" wire:navigate
                   @class(['whitespace-nowrap rounded-md px-2.5 py-1.5 sm:px-3', 'bg-felt-50 text-felt-800 font-medium' => request()->routeIs('settings.*'), 'text-ink-soft hover:text-ink' => ! request()->routeIs('settings.*')])>API tokens</a>
            </nav>
            <div class="ml-auto flex items-center gap-2 text-sm sm:gap-3">
                @if (app(\App\Support\RuntimeMode::class)->usesFakes())
                    <span class="badge bg-warn-bg text-warn" title="{{ app(\App\Support\RuntimeMode::class)->summary() }}"><span class="hidden lg:inline">Demo data: fake connectors active</span><span class="hidden sm:inline lg:hidden">Demo data</span><span class="sm:hidden">Demo</span></span>
                @endif
                <span class="hidden text-ink-soft sm:inline">{{ auth()->user()?->name }}</span>
                <x-theme-toggle />
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="btn-ghost whitespace-nowrap px-2 py-1">Sign out</button>
                </form>
            </div>
        </div>
    </header>

    <main id="main" class="mx-auto max-w-6xl px-4 py-8 sm:px-6">
        {{ $slot }}
    </main>

    <footer class="mx-auto max-w-6xl px-4 pb-8 text-xs text-ink-faint sm:px-6">
        felt {{ config('felt.version') }} · outside-in audience research for the <a href="{{ config('felt.brand.vidual_url') }}" class="underline-offset-2 hover:text-ink hover:underline" target="_blank" rel="noopener noreferrer">vidual labs</a> suite
    </footer>

    @livewireScripts
</body>
</html>
