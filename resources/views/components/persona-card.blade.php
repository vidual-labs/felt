@props(['persona'])
@php
    /** @var \App\Models\Persona $persona */
    $counts = $persona->evidenceCounts();
    $total = max(1, array_sum($counts));
    $categoryLabels = [
        'demographics' => 'Demographics',
        'location' => 'Location',
        'job' => 'Job & role',
        'goals' => 'Goals',
        'pain_points' => 'Pain points',
        'objections' => 'Objections',
        'triggers' => 'Triggers',
        'interests' => 'Interests',
        'channels' => 'Channels',
        'search_behavior' => 'Search behaviour',
        'exclusion' => 'Exclude because',
    ];
    $groups = $persona->personaAttributes->groupBy('category');
@endphp
<article {{ $attributes->class(['card overflow-hidden', 'border-dashed border-line-strong' => $persona->isNegative()]) }} aria-labelledby="persona-{{ $persona->public_id }}">
    <header @class(['border-b border-line px-5 py-4', 'bg-paper' => $persona->isNegative()])>
        <div class="flex flex-wrap items-center gap-2">
            <span @class(['badge', 'bg-danger-bg text-danger' => $persona->isNegative(), 'bg-line/60 text-ink-soft' => ! $persona->isNegative()])>{{ $persona->type->label() }}</span>
            @if ($persona->personaAttributes->contains(fn ($a) => $a->classification === \App\Enums\DataClassification::ClientConfidential))
                <span class="badge border-felt-700/40 bg-card text-felt-800" title="Refined with confidential input (briefing or customer data) on the local model."><svg class="h-3 w-3" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><rect x="3" y="7" width="10" height="7" rx="1.5"/><path d="M5.5 7V5a2.5 2.5 0 0 1 5 0v2"/></svg>confidential</span>
            @endif
            @if ($persona->customer_segment !== null)
                <span class="badge bg-felt-50 text-felt-800" title="Proposed from a segment found in the imported customer data.">from customer data</span>
            @endif
            @if ($persona->isHypothesisHeavy())
                <span class="badge bg-warn-bg text-warn" title="More than half of the attributes are hypotheses. Validate before spending budget.">mostly hypotheses</span>
            @endif
        </div>
        <h3 id="persona-{{ $persona->public_id }}" class="mt-2 text-lg font-semibold">{{ $persona->name }}</h3>
        <p class="text-sm text-ink-soft">{{ $persona->headline }}</p>
        <p class="mt-2 text-sm">{{ $persona->summary }}</p>

        <div class="mt-3">
            <div class="flex h-1.5 overflow-hidden rounded-full bg-line" aria-hidden="true">
                <div class="bg-sourced" style="width: {{ $counts['sourced'] / $total * 100 }}%"></div>
                <div class="bg-plausible" style="width: {{ $counts['plausible'] / $total * 100 }}%"></div>
                <div class="bg-hypothesis/60" style="width: {{ $counts['hypothesis'] / $total * 100 }}%"></div>
            </div>
            <p class="mt-1 text-xs text-ink-soft">
                {{ $counts['sourced'] }} sourced · {{ $counts['plausible'] }} plausible · {{ $counts['hypothesis'] }} hypothesis
            </p>
        </div>
    </header>

    <dl class="divide-y divide-line">
        @foreach ($categoryLabels as $category => $label)
            @if ($groups->has($category))
                <div class="px-5 py-3" wire:key="{{ $persona->public_id }}-{{ $category }}">
                    <dt class="text-xs font-semibold text-ink-soft">{{ $label }}</dt>
                    <dd class="mt-1.5 space-y-2">
                        @foreach ($groups[$category] as $attribute)
                            <div class="text-sm" wire:key="attr-{{ $attribute->id }}">
                                <div class="flex items-start justify-between gap-3">
                                    <p>@unless (in_array(\Illuminate\Support\Str::lower($attribute->label), [\Illuminate\Support\Str::lower($label), \Illuminate\Support\Str::lower(\Illuminate\Support\Str::singular($label))], true))<span class="text-ink-soft">{{ $attribute->label }}:</span> @endunless{{ $attribute->value }}</p>
                                    <x-evidence-badge :level="$attribute->evidence_level" quiet class="mt-0.5 shrink-0" />
                                </div>
                                @if ($attribute->signals->isNotEmpty() || $attribute->rationale)
                                    <details class="group mt-1">
                                        <summary class="cursor-pointer list-none text-xs text-felt-700 underline-offset-2 hover:underline">
                                            <span class="group-open:hidden">Why? {{ $attribute->signals->count() > 0 ? $attribute->signals->count().' '.\Illuminate\Support\Str::plural('source', $attribute->signals->count()) : '' }}</span>
                                            <span class="hidden group-open:inline">Hide evidence</span>
                                        </summary>
                                        <div class="mt-1.5 space-y-1.5 border-l-2 border-line pl-3 text-xs text-ink-soft">
                                            @if ($attribute->rationale)
                                                <p>{{ $attribute->rationale }}</p>
                                            @endif
                                            @foreach ($attribute->signals as $signal)
                                                <p wire:key="attr-{{ $attribute->id }}-sig-{{ $signal->id }}">
                                                    “{{ \Illuminate\Support\Str::limit($signal->title, 120) }}”
                                                    @if (str_starts_with($signal->source_url, 'http'))
                                                        — <a href="{{ $signal->source_url }}" class="text-felt-700 hover:underline" target="_blank" rel="noopener noreferrer">{{ $signal->sourceHost() }}</a>
                                                    @elseif ($signal->kind === \App\Enums\SignalKind::CustomerData)
                                                        — imported customer data (aggregated)
                                                    @else
                                                        — confidential briefing
                                                    @endif
                                                </p>
                                            @endforeach
                                        </div>
                                    </details>
                                @endif
                            </div>
                        @endforeach
                    </dd>
                </div>
            @endif
        @endforeach
    </dl>
</article>
