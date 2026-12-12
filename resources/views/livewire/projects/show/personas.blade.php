@if ($this->personas->isEmpty())
    <div class="card px-6 py-12 text-center">
        <h2 class="text-lg font-semibold">No personas yet</h2>
        <p class="muted mt-1">Personas are generated from the research signals. Run the full analysis from the overview.</p>
    </div>
@else
    <div class="mb-4 flex flex-wrap items-center gap-x-5 gap-y-2 text-xs text-ink-soft">
        <span class="font-medium text-ink">Evidence:</span>
        @foreach (\App\Enums\EvidenceLevel::cases() as $level)
            <span class="flex items-center gap-1.5"><x-evidence-badge :level="$level" /> {{ $level->description() }}</span>
        @endforeach
    </div>
    <div class="grid gap-6 lg:grid-cols-2">
        @foreach ($this->personas as $persona)
            <x-persona-card :persona="$persona" wire:key="persona-{{ $persona->public_id }}" />
        @endforeach
    </div>
@endif
