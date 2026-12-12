@props(['status'])
@php
    /** @var \App\Enums\ProjectStatus $status */
    $classes = match ($status) {
        \App\Enums\ProjectStatus::Ready => 'bg-sourced-bg text-sourced',
        \App\Enums\ProjectStatus::Failed => 'bg-danger-bg text-danger',
        \App\Enums\ProjectStatus::Draft => 'bg-hypothesis-bg text-hypothesis',
        default => $status->isBusy() ? 'bg-info-bg text-info' : 'bg-felt-50 text-felt-800',
    };
@endphp
<span {{ $attributes->class(['badge', $classes]) }}>
    @if ($status->isBusy())
        <svg class="h-3 w-3 animate-spin motion-reduce:animate-none" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3" opacity=".25"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
    @endif
    {{ $status->label() }}
</span>
