@php use App\Enums\SourceStatus; use App\Enums\SignalKind; @endphp

<section aria-labelledby="sources-title">
    <h2 id="sources-title" class="text-lg font-semibold">Sources</h2>
    @if ($this->sources->isEmpty())
        <div class="card mt-3 px-6 py-10 text-center">
            <p class="muted">No research yet. Start it from the overview.</p>
        </div>
    @else
        <div class="card mt-3 divide-y divide-line">
            @foreach ($this->sources as $source)
                <div class="flex flex-wrap items-center gap-4 px-4 py-3" wire:key="source-{{ $source->id }}">
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-medium">
                            {{ $source->type->label() }}
                            @if ($source->uses_fake)
                                <span class="ml-1 text-xs font-normal text-ink-soft" title="Runs on a fake connector because API keys are missing or fakes are forced.">· fake data</span>
                            @endif
                        </p>
                        <p class="truncate text-xs text-ink-faint">{{ $source->target }}</p>
                    </div>
                    <div class="w-full sm:w-64">
                        @php
                            $barClass = match ($source->status) {
                                SourceStatus::Completed => 'bg-felt-600',
                                SourceStatus::Failed => 'bg-danger',
                                SourceStatus::Skipped => 'bg-line-strong',
                                default => 'bg-info',
                            };
                        @endphp
                        @if (! in_array($source->status, [SourceStatus::Completed, SourceStatus::Failed, SourceStatus::Skipped], true))
                        <div class="h-1.5 overflow-hidden rounded-full bg-line" role="progressbar" aria-valuenow="{{ $source->progress }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ $source->type->label() }} progress">
                            <div class="h-full {{ $barClass }} transition-all duration-500" style="width: {{ max(2, $source->progress) }}%"></div>
                        </div>
                        @endif
                        <p @class(['mt-1 truncate text-xs', 'flex items-center gap-1.5' => $source->status === SourceStatus::Completed, 'text-danger' => $source->status === SourceStatus::Failed, 'text-ink-soft' => $source->status !== SourceStatus::Failed])>
                            @if ($source->status === SourceStatus::Completed)<svg class="h-3 w-3 shrink-0 text-felt-600" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M3.5 8.5l3 3 6-7"/></svg>@endif
                            {{ $source->status === SourceStatus::Failed ? ($source->error ?? 'Failed') : ($source->message ?: $source->status->label()) }}
                        </p>
                    </div>
                    <div class="w-20 text-right text-sm tabular-nums text-ink-soft">{{ $source->signals_count }} <span class="text-xs">signals</span></div>
                </div>
            @endforeach
        </div>
    @endif
</section>

@if (array_sum($this->signalCounts) > 0)
    <section class="mt-8" aria-labelledby="signals-title">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h2 id="signals-title" class="text-lg font-semibold">Signals</h2>
                <p class="muted">Every finding keeps its source URL and retrieval time. Confidential signals never leave the local model.</p>
            </div>
            <div>
                <label for="signal-kind" class="sr-only">Filter by kind</label>
                <select id="signal-kind" wire:model.live="signalKind" class="input w-auto">
                    <option value="">All kinds ({{ array_sum($this->signalCounts) }})</option>
                    @foreach (SignalKind::cases() as $kind)
                        @if (($this->signalCounts[$kind->value] ?? 0) > 0)
                            <option value="{{ $kind->value }}">{{ $kind->label() }} ({{ $this->signalCounts[$kind->value] }})</option>
                        @endif
                    @endforeach
                </select>
            </div>
        </div>
        <ul class="card mt-3 divide-y divide-line">
            @foreach ($this->signals as $signal)
                <li class="px-4 py-3" wire:key="signal-{{ $signal->id }}">
                    <div class="flex flex-wrap items-baseline gap-2">
                        <span class="badge bg-line/60 text-ink-soft">{{ $signal->kind->label() }}</span>
                        <p class="text-sm font-medium">{{ $signal->title }}</p>
                        @if ($signal->classification === \App\Enums\DataClassification::ClientConfidential)
                            <span class="badge border-felt-700/40 bg-card text-felt-800">confidential</span>
                        @endif
                    </div>
                    <p class="mt-1 text-sm text-ink-soft">{{ \Illuminate\Support\Str::limit($signal->content, 400) }}</p>
                    <p class="mt-1 text-xs text-ink-faint">
                        @if (str_starts_with($signal->source_url, 'http'))
                            <a href="{{ $signal->source_url }}" class="hover:text-felt-700 hover:underline" target="_blank" rel="noopener noreferrer">{{ $signal->sourceHost() }}</a>
                        @elseif ($signal->kind === \App\Enums\SignalKind::CustomerData)
                            imported customer data, aggregated locally
                        @else
                            {{ $signal->source_url }}
                        @endif
                        · retrieved {{ $signal->retrieved_at->format('Y-m-d H:i') }}
                    </p>
                </li>
            @endforeach
        </ul>
        @if ($this->signals->count() >= 300)
            <p class="mt-2 text-xs text-ink-faint">Showing the 300 strongest signals.</p>
        @endif
    </section>
@endif
