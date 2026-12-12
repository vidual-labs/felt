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
            <span @class(['badge', 'bg-danger-bg text-danger' => $persona->isNegative(), 'bg-felt-50 text-felt-800' => ! $persona->isNegative()])>{{ $persona->type->label() }}</span>
            @if ($persona->personaAttributes->contains(fn ($a) => $a->classification === \App\Enums\DataClassification::ClientConfidential))
                <span class="badge bg-felt-50 text-felt-800" title="Refined with the confidential briefing on the local model.">confidential</span>
            @endif
            @if ($persona->isHypothesisHeavy())
                <span class="badge bg-warn-bg text-warn" title="More than half of the attributes are hypotheses. Validate before spending budget.">mostly hypotheses</span>
            @endif
        </div>
        <h3 id="persona-{{ $persona->public_id }}" class="mt-2 text-xl font-semibold">{{ $persona->name }}</h3>
        <p class="text-sm text-ink-soft">{{ $persona->headline }}</p>
        <p class="mt-2 text-sm">{{ $persona->summary }}</p>

        <div class="mt-3">
            <div class="flex h-1.5 overflow-hidden rounded-full bg-line" aria-hidden="true">
                <div class="bg-sourced" style="width: {{ $counts['sourced'] / $total * 100 }}%"></div>
                <div class="bg-plausible/70" style="width: {{ $counts['plausible'] / $total * 100 }}%"></div>
                <div class="bg-hypothesis/30" style="width: {{ $counts['hypothesis'] / $total * 100 }}%"></div>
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
                    <dt class="text-xs font-medium text-ink-faint">{{ $label }}</dt>
                    <dd class="mt-1.5 space-y-2">
                        @foreach ($groups[$category] as $attribute)
                            <div class="text-sm" wire:key="attr-{{ $attribute->id }}">
                                <div class="flex items-start justify-between gap-3">
                                    <p><span class="text-ink-soft">{{ $attribute->label }}:</span> {{ $attribute->value }}</p>
                                    <x-evidence-badge :level="$attribute->evidence_level" class="mt-0.5 shrink-0" />
                                </div>
                                @if ($attribute->signals->isNotEmpty() || $attribute->rationale)
                                    <details class="group mt-1">
                                        <summary class="cursor-pointer list-none text-xs text-ink-faint hover:text-felt-700">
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
