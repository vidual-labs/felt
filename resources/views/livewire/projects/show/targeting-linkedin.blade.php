@php
    use App\Support\SpecFormat as F;

    /** @var array<string, mixed> $li */
    $as = $li['audience_count']['status'] ?? 'unavailable';
    $facets = [
        'job_titles' => 'Job titles',
        'skills' => 'Skills',
        'job_functions' => 'Job functions',
        'seniorities' => 'Seniority',
        'industries' => 'Industries',
        'company_sizes' => 'Company size',
    ];
    $role = array_merge($li['job_titles'], $li['skills'], $li['job_functions']);
    $liCopy = collect(array_merge($role, $li['seniorities'], $li['industries'], $li['company_sizes']))
        ->map(fn ($e) => $e['name']."\t".$e['urn'])->implode("\n");
@endphp

<div class="space-y-4 border-t border-line px-5 py-4">
    <div class="flex items-center justify-between gap-2">
        <h3 class="font-sans text-base font-semibold">LinkedIn</h3>
        <span @class(['badge', 'bg-sourced-bg text-sourced' => $as === 'ok', 'bg-warn-bg text-warn' => in_array($as, ['too_small', 'too_broad'], true), 'bg-hypothesis-bg text-hypothesis' => $as === 'unavailable'])>
            {{ F::audienceStatus($as) }} · {{ F::audienceCount($li['audience_count'] ?? null) }}
        </span>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <div class="space-y-3">
            <div class="flex items-baseline justify-between gap-2">
                <h4 class="text-sm font-semibold text-ink">Who <span class="font-normal text-ink-soft">(validated via LinkedIn targeting)</span></h4>
                @if ($liCopy !== '')
                    <x-copy-button :text="$liCopy" label="Copy names + URNs" class="shrink-0" />
                @endif
            </div>
            <p class="-mt-2 text-xs text-ink-soft">Job titles, skills and job functions together form the role (any of them). Role, seniority, industry, company size and location must all match.</p>
            <dl class="grid grid-cols-[6.5rem_1fr] gap-x-3 gap-y-2 text-sm sm:grid-cols-[8rem_1fr]">
                @foreach ($facets as $key => $label)
                    @continue($li[$key] === [])
                    <dt class="text-ink-soft">{{ $label }}</dt>
                    <dd>
                        @foreach ($li[$key] as $e)
                            <span class="block">
                                {{ $e['name'] }}
                                @if ($e['match'] === 'replaced')
                                    <span class="text-xs text-ink-faint" title="The model suggested “{{ $e['source_term'] }}”, which does not exist on LinkedIn.">replaces “{{ $e['source_term'] }}”</span>
                                @endif
                            </span>
                        @endforeach
                    </dd>
                @endforeach
                @if ($role === [] && $li['seniorities'] === [] && $li['industries'] === [] && $li['company_sizes'] === [])
                    <dt class="text-ink-soft">Audience</dt>
                    <dd class="text-ink-faint">No validated criteria — everyone in the locations.</dd>
                @endif
            </dl>
        </div>

        <div class="space-y-3">
            <dl class="grid grid-cols-[6.5rem_1fr] gap-x-3 gap-y-2 text-sm sm:grid-cols-[8rem_1fr]">
                <dt class="text-ink-soft">Locations</dt>
                <dd>
                    @foreach ($li['locations'] as $loc) <div>{{ $loc['name'] }}</div> @endforeach
                    @foreach ($li['unresolved_locations'] as $u) <div class="text-xs text-warn">Set manually: {{ $u }}</div> @endforeach
                </dd>
                <dt class="text-ink-soft">Profile language</dt>
                <dd>{{ collect($li['interface_locales'])->pluck('name')->implode(', ') ?: 'All' }}</dd>
                <dt class="text-ink-soft">Audience expansion</dt>
                <dd>{{ $li['audience_expansion']['enabled'] ? 'On' : 'Off' }} <span class="text-xs text-ink-soft">· {{ $li['audience_expansion']['rationale'] }}</span></dd>
                @if ($li['exclusions'] !== [])
                    <dt class="text-ink-soft">Exclusions</dt>
                    <dd>@foreach ($li['exclusions'] as $e) <div>{{ $e['name'] }} <span class="text-xs text-ink-faint">· {{ \App\Targeting\LinkedInSpecBuilder::facetLabel($e['facet']) }}</span></div> @endforeach</dd>
                @endif
            </dl>
            @if ($li['rationale'] !== '')
                <p class="text-xs text-ink-soft">{{ $li['rationale'] }}</p>
            @endif
            @if ($li['restrictions_applied'] !== [])
                <div class="rounded-md bg-warn-bg px-3 py-2">
                    <ul class="list-disc space-y-0.5 pl-4 text-xs text-warn">
                        @foreach ($li['restrictions_applied'] as $r) <li>{{ $r }}</li> @endforeach
                    </ul>
                </div>
            @endif
        </div>
    </div>
</div>
