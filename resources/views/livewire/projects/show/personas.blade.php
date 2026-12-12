@if ($this->personas->isEmpty())
    <div class="card px-6 py-12 text-center">
        <h2 class="text-lg font-semibold">No personas yet</h2>
        <p class="muted mt-1">Personas are generated from the research signals. Run the full analysis from the overview.</p>
    </div>
@else
    <dl class="mb-5 grid gap-3 text-xs text-ink-soft sm:grid-cols-3" aria-label="Evidence levels">
        @foreach (\App\Enums\EvidenceLevel::cases() as $level)
            <div class="flex items-start gap-2">
                <dt class="shrink-0"><x-evidence-badge :level="$level" /></dt>
                <dd>{{ $level->description() }}</dd>
            </div>
        @endforeach
    </dl>
    <div class="grid items-start gap-6 lg:grid-cols-2">
        @foreach ($this->personas as $persona)
            <x-persona-card :persona="$persona" wire:key="persona-{{ $persona->public_id }}" />
        @endforeach
    </div>
@endif
