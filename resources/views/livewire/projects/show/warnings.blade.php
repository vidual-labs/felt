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
    @php
        // Identical warnings for several personas are shown once, listing the personas.
        $grouped = $this->warnings->groupBy(fn ($w) => $w->severity->value.'|'.$w->code->value.'|'.($w->platform?->value ?? '').'|'.$w->message);
    @endphp
    <ul class="space-y-2">
        @foreach ($grouped as $key => $group)
            @php
                $warning = $group->first();
                $personas = $group->map(fn ($w) => $w->persona?->name)->filter()->unique()->values();
                $tone = match ($warning->severity) {
                    WarningSeverity::Critical => ['border-l-danger', 'text-danger'],
                    WarningSeverity::Warning => ['border-l-warn', 'text-warn'],
                    default => ['border-l-info', 'text-info'],
                };
            @endphp
            <li class="rounded-md border border-l-4 border-line bg-card px-4 py-3 {{ $tone[0] }}" wire:key="warning-{{ $warning->id }}">
                <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs">
                    <span class="font-semibold {{ $tone[1] }}">{{ $warning->severity->label() }}</span>
                    <span class="text-ink-soft">{{ $warning->code->label() }}</span>
                    @if ($warning->platform)
                        <span class="text-ink-soft">· {{ $warning->platform->label() }}</span>
                    @endif
                    @if ($personas->isNotEmpty())
                        <span class="text-ink-soft">· {{ $personas->implode(', ') }}</span>
                    @endif
                </div>
                <p class="mt-1 text-sm text-ink">{{ $warning->message }}</p>
            </li>
        @endforeach
    </ul>
@endif
