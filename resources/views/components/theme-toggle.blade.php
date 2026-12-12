{{--
    Light/dark switch. Plain button handled in resources/js/app.js (no Livewire round trip, so it
    works on every page and survives wire:navigate). The label is kept in sync by the same script.
--}}
<button type="button" data-theme-toggle {{ $attributes->class(['btn-ghost h-8 w-8 p-0']) }} aria-label="Switch to dark mode" title="Switch to dark mode">
    {{-- Moon in light mode, sun in dark mode. --}}
    <svg class="h-4 w-4 dark:hidden" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16.5 12.2A7 7 0 0 1 7.8 3.5a7 7 0 1 0 8.7 8.7Z"/></svg>
    <svg class="hidden h-4 w-4 dark:block" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><circle cx="10" cy="10" r="3.4"/><path d="M10 2v1.6M10 16.4V18M2 10h1.6M16.4 10H18M4.3 4.3l1.15 1.15M14.55 14.55l1.15 1.15M4.3 15.7l1.15-1.15M14.55 5.45l1.15-1.15"/></svg>
</button>
