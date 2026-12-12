@php
    use App\Enums\ProjectStatus;
    $status = $project->status;
    $hasSources = $this->sources->isNotEmpty();
    $hasPersonas = $this->personas->isNotEmpty();
    $hasSpec = $this->spec !== null;
    $step = function (bool $done, bool $running, bool $failed): string {
        return match (true) {
            $running => 'running',
            $failed => 'failed',
            $done => 'done',
            default => 'todo',
        };
    };
    $failedStep = $status === ProjectStatus::Failed;
    $steps = [
        [
            'title' => 'Research',
            'text' => $hasSources
                ? sprintf('%d sources, %d signals', $this->sources->count(), array_sum($this->signalCounts)).($this->failedSources > 0 ? sprintf(' · %d failed', $this->failedSources) : '')
                : 'Website, web research, keywords, reviews and ad library — chosen from the market dimensions.',
            'state' => $step($hasSources && ! in_array($status, [ProjectStatus::Researching], true), $status === ProjectStatus::Researching, $failedStep && ! $hasPersonas && ! array_sum($this->signalCounts)),
        ],
        [
            'title' => 'Personas',
            'text' => $hasPersonas
                ? $this->personas->map(fn ($p) => $p->name)->implode(', ')
                : '3–6 personas with evidence levels, including a negative persona for exclusions.',
            'state' => $step($hasPersonas && $status !== ProjectStatus::GeneratingPersonas, $status === ProjectStatus::GeneratingPersonas, $failedStep && array_sum($this->signalCounts) > 0 && ! $hasPersonas),
        ],
        [
            'title' => 'Targeting spec',
            'text' => $hasSpec
                ? sprintf('Version %d · %s', $this->spec->version, $this->spec->created_at->diffForHumans())
                : 'Validated Meta and Google targeting per persona, with reach checks and warnings.',
            'state' => $step($hasSpec && $status !== ProjectStatus::BuildingSpec, $status === ProjectStatus::BuildingSpec, $failedStep && $hasPersonas),
        ],
    ];
@endphp

<div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
    <section class="card min-w-0 p-6 lg:col-span-2" aria-labelledby="pipeline-title">
        <h2 id="pipeline-title" class="text-lg font-semibold">Pipeline</h2>
        <ol class="mt-4 space-y-4">
            @foreach ($steps as $i => $s)
                <li class="flex gap-3" wire:key="step-{{ $i }}">
                    @php if ($i === 0 && $s['state'] === 'done' && $this->failedSources > 0) { $s['state'] = 'partial'; } @endphp
                    <span @class([
                        'mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-semibold',
                        'bg-felt-700 text-on-felt' => $s['state'] === 'done',
                        'bg-info-bg text-info' => $s['state'] === 'running',
                        'bg-danger-bg text-danger' => $s['state'] === 'failed',
                        'bg-warn-bg text-warn' => $s['state'] === 'partial',
                        'border border-line-strong text-ink-faint' => $s['state'] === 'todo',
                    ])>
                        @if ($s['state'] === 'done')
                            <svg class="h-3.5 w-3.5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M3.5 8.5l3 3 6-7"/></svg>
                            <span class="sr-only">Done</span>
                        @elseif ($s['state'] === 'running')
                            <svg class="h-3.5 w-3.5 animate-spin motion-reduce:animate-none" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3" opacity=".25"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                            <span class="sr-only">Running</span>
                        @elseif ($s['state'] === 'partial')
                            !<span class="sr-only">Completed with failures</span>
                        @elseif ($s['state'] === 'failed')
                            !<span class="sr-only">Failed</span>
                        @else
                            {{ $i + 1 }}
                        @endif
                    </span>
                    <div class="min-w-0">
                        <p class="font-medium">{{ $s['title'] }}</p>
                        <p class="muted truncate">{{ $s['text'] }}</p>
                    </div>
                </li>
            @endforeach
        </ol>

        @if ($this->failedSources > 0 && ! $status->isBusy())
            <p class="mt-4 rounded-md border border-l-4 border-line border-l-warn bg-card px-3 py-2 text-sm">
                {{ $this->failedSources }} of {{ $this->sources->count() }} research {{ \Illuminate\Support\Str::plural('source', $this->sources->count()) }} failed; personas were built from the rest.
                <button type="button" wire:click="selectTab('research')" class="font-medium text-felt-700 hover:underline">See why</button>
            </p>
        @endif

        <div class="mt-6 flex flex-wrap items-center gap-2 border-t border-line pt-5">
            @if ($status->isBusy())
                <p class="muted">Working in the background — this page updates by itself.</p>
            @else
                <button type="button" wire:click="runAll" class="btn-primary" wire:loading.attr="disabled" wire:target="runAll"
                        @if ($hasSources) wire:confirm="This re-runs the research and replaces the current signals and personas. Earlier spec versions are kept. Continue?" @endif>
                    <span wire:loading wire:target="runAll"><svg class="h-4 w-4 animate-spin motion-reduce:animate-none" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3" opacity=".25"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg></span>
                    <span wire:loading.remove wire:target="runAll">{{ $hasSources ? 'Re-run full analysis' : 'Run full analysis' }}</span>
                    <span wire:loading wire:target="runAll">Starting…</span>
                </button>
                @if ($hasSources)
                    <button type="button" wire:click="generatePersonas" class="btn-secondary" wire:loading.attr="disabled" @disabled(! $this->canGeneratePersonas)
                            @unless ($this->canGeneratePersonas) title="Needs at least one research signal." @endunless
                            wire:confirm="This replaces the current personas and builds a new spec version. Continue?">Regenerate personas</button>
                @endif
                @if ($hasPersonas)
                    <button type="button" wire:click="buildSpec" class="btn-secondary" wire:loading.attr="disabled" @disabled(! $this->canBuildSpec)>Build new spec version</button>
                @endif
                @if (! $hasSources)
                    <button type="button" wire:click="runResearch" class="btn-ghost" wire:loading.attr="disabled">Research only</button>
                @endif
            @endif
        </div>
        @unless ($status->isBusy())
            <p class="mt-2 text-xs text-ink-soft">
                {{ $hasSources ? 'Full analysis = research, personas and a new spec version.' : 'Full analysis = research, personas and the targeting spec. “Research only” collects signals so you can review them first.' }}
            </p>
        @endunless
    </section>

    <section class="card min-w-0 p-6" aria-labelledby="brief-title">
        <h2 id="brief-title" class="text-lg font-semibold">Brief</h2>
        <dl class="mt-4 space-y-3 text-sm">
            <div>
                <dt class="text-ink-soft">Offer</dt>
                <dd class="mt-0.5 whitespace-pre-line">{{ $project->offer_description }}</dd>
            </div>
            <div>
                <dt class="text-ink-soft">Regions</dt>
                <dd class="mt-0.5">
                    <ul>
                        @foreach ($project->regionList() as $region)
                            <li>{{ $region->describe() }}</li>
                        @endforeach
                    </ul>
                </dd>
            </div>
            <div>
                <dt class="text-ink-soft">Language</dt>
                <dd class="mt-0.5">{{ \App\Targeting\Locale::languageName($project->language) }}</dd>
            </div>
            @if ($project->competitorList() !== [])
                <div>
                    <dt class="text-ink-soft">Competitors</dt>
                    <dd class="mt-0.5">{{ collect($project->competitorList())->pluck('name')->implode(', ') }}</dd>
                </div>
            @endif
        </dl>
    </section>
</div>

@if ($hasSpec)
    @php $specData = $this->spec->spec; @endphp
    <section class="mt-6 grid gap-6 sm:grid-cols-3">
        <div class="card p-5">
            <p class="text-xs text-ink-faint">Personas in spec</p>
            <p class="mt-1 text-2xl font-semibold tabular-nums">{{ count($specData['personas'] ?? []) }}</p>
        </div>
        <div class="card p-5">
            <p class="text-xs text-ink-faint">Special ad categories</p>
            <p class="mt-1 text-sm font-medium">
                {{ ($specData['special_ad_categories'] ?? []) === [] ? 'None' : collect($specData['special_ad_categories'])->map(fn ($c) => \App\Enums\SpecialAdCategory::from($c)->label())->implode(', ') }}
            </p>
        </div>
        <button type="button" wire:click="selectTab('warnings')" class="card p-5 text-left transition-colors hover:border-line-strong">
            <p class="text-xs text-ink-faint">Warnings <span aria-hidden="true">→</span></p>
            <p class="mt-1 text-sm">
                @php $bySeverity = $this->warnings->groupBy(fn ($w) => $w->severity->value)->map->count(); @endphp
                <span class="font-semibold text-danger tabular-nums">{{ $bySeverity['critical'] ?? 0 }}</span> critical ·
                <span class="font-semibold text-warn tabular-nums">{{ $bySeverity['warning'] ?? 0 }}</span> warning ·
                <span class="font-semibold text-info tabular-nums">{{ $bySeverity['info'] ?? 0 }}</span> info
            </p>
        </button>
    </section>
@endif

@can('delete', $project)
    <section class="mt-10 flex flex-wrap items-center justify-between gap-3 border-t border-line pt-6">
        <p class="muted">Deleting removes the project, its research, personas and all spec versions.</p>
        <button type="button" wire:click="delete" class="btn-danger"
                wire:confirm="Delete “{{ $project->client_name }}” with all research, personas and spec versions? This cannot be undone.">Delete project</button>
    </section>
@endcan
