@php use App\Enums\WarningSeverity; @endphp

@if ($this->spec === null)
    <div class="card px-6 py-12 text-center">
        <h2 class="text-lg font-semibold">No warnings yet</h2>
        <p class="muted mt-1">Warnings are produced when the targeting spec is built.</p>
    </div>
@elseif ($this->warnings->isEmpty())
    <div class="card px-6 py-12 text-center">
        <h2 class="text-lg font-semibold">No warnings for v{{ $this->spec->version }}</h2>
        <p class="muted mt-1">No special ad category, sensitive attribute, reach or overlap issue was found.</p>
    </div>
@else
    <p class="muted mb-4">Warnings for spec v{{ $this->spec->version }}, most severe first.</p>
    <ul class="space-y-2">
        @foreach ($this->warnings as $warning)
            @php
                $tone = match ($warning->severity) {
                    WarningSeverity::Critical => ['border-danger/25 bg-danger-bg', 'text-danger'],
                    WarningSeverity::Warning => ['border-warn/25 bg-warn-bg', 'text-warn'],
                    default => ['border-line bg-card', 'text-info'],
                };
            @endphp
            <li class="rounded-md border px-4 py-3 {{ $tone[0] }}" wire:key="warning-{{ $warning->id }}">
                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <span class="font-semibold {{ $tone[1] }}">{{ $warning->severity->label() }}</span>
                    <span class="text-ink-soft">{{ $warning->code->label() }}</span>
                    @if ($warning->platform)
                        <span class="text-ink-faint">· {{ $warning->platform->label() }}</span>
                    @endif
                    @if ($warning->persona)
                        <span class="text-ink-faint">· {{ $warning->persona->name }}</span>
                    @endif
                </div>
                <p class="mt-1 text-sm text-ink">{{ $warning->message }}</p>
            </li>
        @endforeach
    </ul>
@endif
