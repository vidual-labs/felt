@php
    use App\Support\SpecFormat as F;

    /** @var array<string, mixed> $tt */
    $ts = $tt['audience_size']['status'] ?? 'unavailable';
    $groups = [
        'interests' => ['Interests', $tt['interests']],
        'video_interactions' => ['Watched videos about', $tt['video_interactions']['categories']],
        'creator_interactions' => ['Follows creators of', $tt['creator_interactions']['categories']],
    ];
    $ttCopy = collect(array_merge($tt['interests'], $tt['video_interactions']['categories'], $tt['creator_interactions']['categories']))
        ->map(fn ($o) => $o['name']."\t".$o['id'])->implode("\n");
@endphp

<div class="space-y-4 border-t border-line px-5 py-4">
    <div class="flex items-center justify-between gap-2">
        <h3 class="font-sans text-base font-semibold">TikTok <span class="text-xs font-normal text-ink-soft">· secondary platform</span></h3>
        <span @class(['badge', 'bg-sourced-bg text-sourced' => $ts === 'ok', 'bg-warn-bg text-warn' => in_array($ts, ['too_small', 'too_broad'], true), 'bg-hypothesis-bg text-hypothesis' => $ts === 'unavailable'])>
            {{ F::reachStatus($ts) }} · {{ F::reach($tt['audience_size'] ?? null) }}
        </span>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <div class="space-y-3">
            <div class="flex items-baseline justify-between gap-2">
                <h4 class="text-sm font-semibold text-ink">Who <span class="font-normal text-ink-soft">(validated via TikTok targeting)</span></h4>
                @if ($ttCopy !== '')
                    <x-copy-button :text="$ttCopy" label="Copy names + IDs" class="shrink-0" />
                @endif
            </div>
            <p class="-mt-2 text-xs text-ink-soft">Interests and behaviours: any of them matches. Behaviours count {{ strtolower(implode(', ', array_map(fn ($a) => F::enumLabel($a), $tt['video_interactions']['user_actions']))) }} in the last {{ $tt['video_interactions']['period_days'] }} days.</p>
            <dl class="grid grid-cols-[6.5rem_1fr] gap-x-3 gap-y-2 text-sm sm:grid-cols-[8rem_1fr]">
                @foreach ($groups as [$label, $options])
                    @continue($options === [])
                    <dt class="text-ink-soft">{{ $label }}</dt>
                    <dd>
                        @foreach ($options as $o)
                            <span class="block">
                                {{ $o['name'] }}
                                @if ($o['match'] === 'replaced')
                                    <span class="text-xs text-ink-faint" title="The model suggested “{{ $o['source_term'] }}”, which does not exist on TikTok.">replaces “{{ $o['source_term'] }}”</span>
                                @endif
                            </span>
                        @endforeach
                    </dd>
                @endforeach
                @if ($tt['interests'] === [] && $tt['video_interactions']['categories'] === [] && $tt['creator_interactions']['categories'] === [])
                    <dt class="text-ink-soft">Audience</dt>
                    <dd class="text-ink-faint">No validated categories — broad targeting by location, language, age and gender.</dd>
                @endif
            </dl>
        </div>

        <div class="space-y-3">
            <dl class="grid grid-cols-[6.5rem_1fr] gap-x-3 gap-y-2 text-sm sm:grid-cols-[8rem_1fr]">
                <dt class="text-ink-soft">Locations</dt>
                <dd>
                    @foreach ($tt['locations'] as $loc) <div>{{ $loc['name'] }}</div> @endforeach
                    @foreach ($tt['unresolved_locations'] as $u) <div class="text-xs text-warn">Set manually: {{ $u }}</div> @endforeach
                </dd>
                <dt class="text-ink-soft">Language</dt>
                <dd>{{ collect($tt['languages'])->pluck('name')->implode(', ') ?: 'All' }}</dd>
                <dt class="text-ink-soft">Age · gender</dt>
                <dd>{{ collect($tt['age_groups'])->map(fn ($g) => F::ageRange($g))->implode(', ') }} · {{ F::tikTokGender($tt['gender']) }}</dd>
                <dt class="text-ink-soft">Targeting expansion</dt>
                <dd>{{ $tt['targeting_expansion']['enabled'] ? 'On' : 'Off' }} <span class="text-xs text-ink-soft">· {{ $tt['targeting_expansion']['rationale'] }}</span></dd>
                @if ($tt['excluded_custom_audiences'] !== [])
                    <dt class="text-ink-soft">Exclude</dt>
                    <dd>@foreach ($tt['excluded_custom_audiences'] as $e) <div>{{ $e }}</div> @endforeach</dd>
                @endif
            </dl>
            @if ($tt['rationale'] !== '')
                <p class="text-xs text-ink-soft">{{ $tt['rationale'] }}</p>
            @endif
            @if ($tt['restrictions_applied'] !== [])
                <div class="rounded-md bg-warn-bg px-3 py-2">
                    <ul class="list-disc space-y-0.5 pl-4 text-xs text-warn">
                        @foreach ($tt['restrictions_applied'] as $r) <li>{{ $r }}</li> @endforeach
                    </ul>
                </div>
            @endif
        </div>
    </div>
</div>
