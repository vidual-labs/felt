@php use App\Support\SpecFormat as F; @endphp

@if ($this->spec === null)
    <div class="card px-6 py-12 text-center">
        <h2 class="text-lg font-semibold">No targeting spec yet</h2>
        <p class="muted mt-1">The spec is built from the personas. Run the full analysis or build a spec from the overview.</p>
    </div>
@else
    @php $data = $this->spec->spec; @endphp
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-3">
            <label for="spec-version" class="text-sm text-ink-soft">Version</label>
            <select id="spec-version" wire:model.live="version" class="input w-auto">
                @foreach ($this->specs as $s)
                    <option value="{{ $s->version }}" @selected($s->version === $this->spec->version)>v{{ $s->version }} · {{ $s->created_at->format('Y-m-d H:i') }}{{ $loop->first ? ' (latest)' : '' }}</option>
                @endforeach
            </select>
            @if ($this->specs->count() > 1)
                <label for="spec-compare" class="text-sm text-ink-soft">Compare with</label>
                <select id="spec-compare" wire:model.live="compare" class="input w-auto">
                    <option value="0">No comparison</option>
                    @foreach ($this->specs as $s)
                        @continue($s->version === $this->spec->version)
                        <option value="{{ $s->version }}">v{{ $s->version }} · {{ $s->created_at->format('Y-m-d H:i') }}</option>
                    @endforeach
                </select>
            @endif
            @if (($data['provenance']['uses_fakes'] ?? false))
                <span class="badge bg-warn-bg text-warn" title="Built with fake connectors or models. Figures are illustrative.">built on fakes</span>
            @endif
        </div>
        <a href="{{ route('projects.spec.download', ['project' => $project, 'version' => $this->spec->version]) }}" class="btn-secondary">Download JSON v{{ $this->spec->version }}</a>
    </div>
    <p class="-mt-3 mb-5 flex flex-wrap items-center gap-x-2 text-xs text-ink-soft">
        <span>API, latest version (add <code>?version=N</code> for another; token needs <code>spec:read</code>):</span>
        <code class="min-w-0 break-all rounded bg-paper px-1.5 py-0.5 font-mono text-ink">{{ route('api.projects.spec', $project) }}</code>
        <x-copy-button :text="route('api.projects.spec', $project)" label="Copy URL" />
    </p>

    @if ($this->spec->version !== $this->specs->first()?->version)
        <div class="mb-5 rounded-md border border-l-4 border-line border-l-info bg-card px-4 py-3 text-sm" role="status">
            You are viewing <strong>v{{ $this->spec->version }}</strong>, an older version. Overview, warnings, report and downloads follow this selection.
            <button type="button" wire:click="$set('version', 0)" class="ml-1 font-medium text-felt-700 hover:underline">Show latest (v{{ $this->specs->first()?->version }})</button>
        </div>
    @endif

    @if (($data['special_ad_categories'] ?? []) !== [])
        <div class="mb-5 rounded-md border border-danger/20 bg-danger-bg px-4 py-3 text-sm text-danger" role="note">
            <p class="font-medium">Special ad category: {{ collect($data['special_ad_categories'])->map(fn ($c) => \App\Enums\SpecialAdCategory::from($c)->label())->implode(', ') }}</p>
            <p class="mt-0.5">Declare it on the Meta campaign.@if (collect($data['personas'] ?? [])->contains(fn ($p) => is_array($p['linkedin'] ?? null))) LinkedIn has no such declaration; check its advertising policies (see warnings).@endif @if (collect($data['personas'] ?? [])->contains(fn ($p) => is_array($p['tiktok'] ?? null))) Declare it on the TikTok campaign as well where TikTok offers it.@endif Restricted options were removed from the spec; see “Restrictions applied” per persona.</p>
        </div>
    @endif

    @if ($this->diff !== null)
        @include('livewire.projects.show.spec-diff')
    @endif

    <div class="space-y-8">
        @if (is_array($audiences = $data['custom_audiences'] ?? null) && ($audiences['lists'] ?? []) !== [])
            @include('livewire.projects.show.targeting-customer-lists')
        @endif
        @foreach ($data['personas'] ?? [] as $entry)
            <section class="card overflow-hidden" wire:key="spec-{{ $entry['id'] }}" aria-labelledby="t-{{ $entry['id'] }}">
                <header class="flex flex-wrap items-start justify-between gap-3 border-b border-line px-5 py-4">
                    <div>
                        <h2 id="t-{{ $entry['id'] }}" class="text-xl font-semibold">{{ $entry['name'] }}</h2>
                        <p class="muted">{{ $entry['headline'] }}</p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        @if ($entry['is_negative'])
                            <span class="badge bg-danger-bg text-danger">Negative persona → exclusions</span>
                        @elseif ($entry['primary_platform'])
                            <span class="badge bg-felt-50 text-felt-800">Lead platform: {{ \App\Enums\Platform::from($entry['primary_platform'])->label() }}</span>
                        @endif
                        @if ($entry['classification'] === 'client_confidential')
                            <span class="badge bg-felt-50 text-felt-800" title="Drafted on the local model because it uses the confidential briefing.">confidential · local model</span>
                        @endif
                    </div>
                </header>

                @if ($entry['is_negative'])
                    @php $c = $entry['exclusion_contributions'] ?? []; @endphp
                    <div @class(['grid gap-6 px-5 py-4 md:grid-cols-2', 'lg:grid-cols-3' => ($c['linkedin'] ?? []) !== []])>
                        <div>
                            <h3 class="section-title font-sans">Excluded on Meta</h3>
                            <ul class="mt-2 space-y-1 text-sm">
                                @forelse (array_merge($c['meta_interests'] ?? [], $c['meta_behaviors'] ?? []) as $opt)
                                    <li>{{ $opt['name'] }} <span class="text-xs text-ink-faint">· {{ implode(' › ', $opt['path'] ?? []) }}</span></li>
                                @empty
                                    <li class="text-ink-faint">No validated interests to exclude.</li>
                                @endforelse
                            </ul>
                        </div>
                        <div>
                            <h3 class="section-title font-sans">Negative keywords on Google</h3>
                            <p class="mt-2 text-sm">
                                @forelse ($c['google_negative_keywords'] ?? [] as $kw)
                                    <span class="mr-1 mb-1 inline-block rounded bg-line/60 px-1.5 py-0.5 font-mono text-xs">{{ $kw['text'] }}</span>
                                @empty
                                    <span class="text-ink-faint">None.</span>
                                @endforelse
                            </p>
                        </div>
                        @if (($c['linkedin'] ?? []) !== [])
                            <div>
                                <h3 class="section-title font-sans">Excluded on LinkedIn</h3>
                                <ul class="mt-2 space-y-1 text-sm">
                                    @foreach ($c['linkedin'] as $e)
                                        <li>{{ $e['name'] }} <span class="text-xs text-ink-faint">· {{ \App\Targeting\LinkedInSpecBuilder::facetLabel($e['facet']) }}</span></li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    </div>
                @else
                    <div class="grid divide-y divide-line lg:grid-cols-2 lg:divide-x lg:divide-y-0">
                        {{-- Meta --}}
                        @php $m = $entry['meta']; @endphp
                        <div class="space-y-4 px-5 py-4">
                            <div class="flex items-center justify-between gap-2">
                                <h3 class="font-sans text-base font-semibold">Meta</h3>
                                @if ($m)
                                    @php $rs = $m['reach_estimate']['status'] ?? 'unavailable'; @endphp
                                    <span @class(['badge', 'bg-sourced-bg text-sourced' => $rs === 'ok', 'bg-warn-bg text-warn' => in_array($rs, ['too_small', 'too_broad'], true), 'bg-hypothesis-bg text-hypothesis' => $rs === 'unavailable'])>
                                        {{ F::reachStatus($rs) }} · {{ F::reach($m['reach_estimate'] ?? null) }}
                                    </span>
                                @endif
                            </div>
                            @if ($m === null)
                                <p class="muted">Not recommended for this persona.</p>
                            @else
                                <dl class="grid grid-cols-[6.5rem_1fr] sm:grid-cols-[8rem_1fr] gap-x-3 gap-y-2 text-sm">
                                    <dt class="text-ink-soft">Strategy</dt>
                                    <dd><span class="font-medium">{{ F::strategy($m['audience_strategy']['recommendation'] ?? null) }}</span><br><span class="text-xs text-ink-soft">{{ $m['audience_strategy']['rationale'] ?? '' }}</span></dd>
                                    <dt class="text-ink-soft">Age</dt>
                                    <dd>{{ $m['age_min'] }}–{{ $m['age_max'] }}{{ $m['age_max'] >= 65 ? '+' : '' }}</dd>
                                    <dt class="text-ink-soft">Gender</dt>
                                    <dd>{{ $m['genders'] === [] ? 'All' : implode(', ', array_map(fn ($g) => $g === 1 ? 'Men' : 'Women', $m['genders'])) }} <span class="text-xs text-ink-soft">· {{ $m['gender_rationale'] }}</span></dd>
                                    <dt class="text-ink-soft">Locations</dt>
                                    <dd>
                                        @foreach ($m['geo_locations']['countries'] ?? [] as $cc) <div>{{ \App\Targeting\Locale::countryName($cc) }}</div> @endforeach
                                        @foreach ($m['geo_locations']['custom_locations'] ?? [] as $loc) <div>{{ $loc['name'] ?? 'Point' }} +{{ $loc['radius'] }} km</div> @endforeach
                                        @if (($m['geo_locations']['zips'] ?? []) !== [])
                                            <div>{{ count($m['geo_locations']['zips']) }} postal codes</div>
                                        @endif
                                        @foreach ($m['geo_locations']['unresolved'] ?? [] as $u) <div class="text-xs text-warn">Set manually: {{ $u }}</div> @endforeach
                                    </dd>
                                    <dt class="text-ink-soft">Languages</dt>
                                    <dd>{{ collect($m['locales'])->pluck('name')->implode(', ') ?: 'All' }}</dd>
                                    <dt class="text-ink-soft">Placements</dt>
                                    <dd>{{ $m['placements']['mode'] === 'advantage_plus' ? 'Advantage+ placements' : 'Manual: '.implode(', ', $m['placements']['publisher_platforms']) }}</dd>
                                </dl>

                                <div>
                                    @php
                                        $metaOptions = array_merge($m['interests'], $m['behaviors']);
                                        $metaCopy = collect($metaOptions)->map(fn ($o) => $o['name']."\t".$o['id'])->implode("\n");
                                    @endphp
                                    <div class="flex items-baseline justify-between gap-2 border-t border-line pt-4">
                                        <h4 class="text-sm font-semibold text-ink">Interests & behaviours <span class="font-normal text-ink-soft">(validated via Meta targeting search)</span></h4>
                                        @if ($metaOptions !== [])
                                            <x-copy-button :text="$metaCopy" label="Copy names + IDs" class="shrink-0" />
                                        @endif
                                    </div>
                                    <p class="mt-0.5 text-xs text-ink-soft">Audience sizes are Meta’s worldwide estimates per option; the reach estimate above applies your locations and age.</p>
                                    <ul class="mt-1.5 space-y-1">
                                        @forelse ($metaOptions as $opt)
                                            <li class="flex items-baseline justify-between gap-3 text-sm">
                                                <span>
                                                    {{ $opt['name'] }}
                                                    @if (($opt['match'] ?? 'exact') === 'replaced')
                                                        <span class="text-xs text-ink-faint" title="The model suggested “{{ $opt['source_term'] }}”, which does not exist on Meta.">replaces “{{ $opt['source_term'] }}”</span>
                                                    @endif
                                                    <span class="block text-xs text-ink-faint">{{ implode(' › ', $opt['path'] ?? []) }} · ID <span class="font-mono">{{ $opt['id'] }}</span></span>
                                                </span>
                                                <span class="shrink-0 text-xs tabular-nums text-ink-soft">{{ F::people($opt['audience_size_lower_bound'] ?? null) }}–{{ F::people($opt['audience_size_upper_bound'] ?? null) }}</span>
                                            </li>
                                        @empty
                                            <li class="text-sm text-ink-faint">No detailed targeting — run broad.</li>
                                        @endforelse
                                    </ul>
                                </div>

                                @php $ex = $m['exclusions']; @endphp
                                @if (($ex['interests'] ?? []) !== [] || ($ex['behaviors'] ?? []) !== [] || ($ex['custom_audiences'] ?? []) !== [])
                                    <div>
                                        <h4 class="border-t border-line pt-4 text-sm font-semibold text-ink">Exclusions</h4>
                                        <ul class="mt-1.5 space-y-0.5 text-sm">
                                            @foreach (array_merge($ex['interests'] ?? [], $ex['behaviors'] ?? []) as $opt) <li>{{ $opt['name'] }}</li> @endforeach
                                            @foreach ($ex['custom_audiences'] ?? [] as $ca) <li>{{ $ca }}</li> @endforeach
                                        </ul>
                                    </div>
                                @endif

                                @if (($m['custom_audience_seeds'] ?? []) !== [])
                                    <div>
                                        <h4 class="border-t border-line pt-4 text-sm font-semibold text-ink">Custom audience seeds</h4>
                                        <ul class="mt-1.5 space-y-0.5 text-sm">
                                            @foreach ($m['custom_audience_seeds'] as $seed) <li>{{ $seed['description'] }} <span class="text-xs text-ink-faint">· {{ $seed['retention_days'] }} days</span></li> @endforeach
                                        </ul>
                                    </div>
                                @endif

                                @if (($m['lookalikes'] ?? []) !== [])
                                    <div>
                                        <h4 class="border-t border-line pt-4 text-sm font-semibold text-ink">Lookalikes</h4>
                                        <ul class="mt-1.5 space-y-1.5 text-sm">
                                            @foreach ($m['lookalikes'] as $lal)
                                                <li>
                                                    {{ $lal['percentage_tier'] }} of {{ $lal['seed_source'] }}
                                                    @if ($lal['seed_size_warning'])
                                                        <span class="badge ml-1 bg-warn-bg text-warn">seed too small (~{{ number_format($lal['estimated_seed_size']) }})</span>
                                                    @endif
                                                    <span class="block text-xs text-ink-soft">{{ $lal['rationale'] }}</span>
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endif

                                @if (($m['restrictions_applied'] ?? []) !== [])
                                    <div class="rounded-md bg-danger-bg/60 px-3 py-2">
                                        <h4 class="text-xs font-medium text-danger">Restrictions applied</h4>
                                        <ul class="mt-1 list-disc space-y-0.5 pl-4 text-xs text-danger">
                                            @foreach ($m['restrictions_applied'] as $r) <li>{{ $r }}</li> @endforeach
                                        </ul>
                                    </div>
                                @endif
                            @endif
                        </div>

                        {{-- Google --}}
                        @php $g = $entry['google']; @endphp
                        <div class="space-y-4 px-5 py-4">
                            <div class="flex items-center justify-between gap-2">
                                <h3 class="font-sans text-base font-semibold">Google</h3>
                                @if ($g)
                                    @php $vs = $g['volume_summary']; @endphp
                                    <span @class(['badge', 'bg-sourced-bg text-sourced' => $vs['status'] === 'ok', 'bg-warn-bg text-warn' => $vs['status'] !== 'ok'])>
                                        {{ number_format($vs['total_monthly_searches'] ?? 0) }} searches / month
                                    </span>
                                @endif
                            </div>
                            @if ($g === null)
                                <p class="muted">Not recommended for this persona.</p>
                            @else
                                @php
                                    $keywordCopy = collect($g['keywords'])->map(fn ($k) => F::googleKeyword($k))->implode("\n");
                                    $negativeCopy = collect($g['negative_keywords'])->map(fn ($k) => F::googleKeyword($k))->implode("\n");
                                @endphp
                                <div class="flex justify-end gap-1">
                                    <x-copy-button :text="$keywordCopy" label="Copy keywords" />
                                </div>
                                <div class="overflow-x-auto">
                                    <table class="w-full text-left text-sm">
                                        <thead class="text-xs text-ink-faint">
                                            <tr>
                                                <th scope="col" class="py-1 pr-2 font-medium">Keyword</th>
                                                <th scope="col" class="py-1 pr-2 font-medium">Match</th>
                                                <th scope="col" class="py-1 pr-2 text-right font-medium">Searches</th>
                                                <th scope="col" class="py-1 text-right font-medium">CPC</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-line">
                                            @foreach ($g['keywords'] as $kw)
                                                <tr>
                                                    <td class="py-1.5 pr-2 font-mono text-[0.8125rem]">{{ F::googleKeyword($kw) }}</td>
                                                    <td class="py-1.5 pr-2 text-ink-soft">{{ F::enumLabel($kw['match_type']) }}</td>
                                                    <td class="py-1.5 pr-2 text-right tabular-nums">{{ $kw['avg_monthly_searches'] !== null ? number_format($kw['avg_monthly_searches']) : '–' }}</td>
                                                    <td class="py-1.5 text-right tabular-nums text-ink-soft">
                                                        @if ($kw['cpc_low'] !== null)
                                                            {{ number_format($kw['cpc_low'], 2) }}–{{ number_format($kw['cpc_high'], 2) }} {{ $kw['currency'] }}
                                                        @else
                                                            –
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                                <p class="text-xs text-ink-soft">{{ $g['rationale'] }}</p>

                                @if ($g['negative_keywords'] !== [])
                                    <div>
                                        <div class="flex items-baseline justify-between gap-2 border-t border-line pt-4">
                                            <h4 class="text-sm font-semibold text-ink">Negative keywords</h4>
                                            <x-copy-button :text="$negativeCopy" label="Copy negatives" />
                                        </div>
                                        <p class="mt-1.5">
                                            @foreach ($g['negative_keywords'] as $kw)
                                                <span class="mr-1 mb-1 inline-block rounded bg-line/60 px-1.5 py-0.5 font-mono text-xs">{{ F::googleKeyword($kw) }}</span>
                                            @endforeach
                                        </p>
                                    </div>
                                @endif

                                <dl class="grid grid-cols-[6.5rem_1fr] sm:grid-cols-[8rem_1fr] gap-x-3 gap-y-2 text-sm">
                                    <dt class="text-ink-soft">Age</dt>
                                    <dd>{{ collect($g['demographics']['age_ranges'])->map(fn ($r) => F::ageRange($r))->implode(', ') ?: 'All' }}</dd>
                                    <dt class="text-ink-soft">Locations</dt>
                                    <dd>
                                        @foreach ($g['locations'] as $loc)
                                            <div>{{ $loc['name'] }}@if ($loc['type'] === 'proximity') +{{ $loc['radius_km'] }} km @endif</div>
                                        @endforeach
                                    </dd>
                                    <dt class="text-ink-soft">Languages</dt>
                                    <dd>{{ collect($g['languages'])->pluck('name')->implode(', ') }}</dd>
                                    @if ($g['ad_schedule'] !== [])
                                        <dt class="text-ink-soft">Ad schedule</dt>
                                        <dd>
                                            @foreach ($g['ad_schedule'] as $slot)
                                                <div>{{ F::enumLabel($slot['day_of_week']) }} {{ $slot['start_hour'] }}:00–{{ $slot['end_hour'] }}:00</div>
                                            @endforeach
                                        </dd>
                                    @endif
                                    @if ($g['custom_segments'] !== [])
                                        <dt class="text-ink-soft">Custom segments</dt>
                                        <dd>
                                            @foreach ($g['custom_segments'] as $seg)
                                                <div class="mb-2">
                                                    <div class="flex items-baseline justify-between gap-2">
                                                        <span>{{ $seg['name'] }}</span>
                                                        @php $segmentCopy = implode("\n", $seg['members']); @endphp
                                                        <x-copy-button :text="$segmentCopy" label="Copy terms" class="shrink-0" />
                                                    </div>
                                                    <p class="mt-0.5 text-xs text-ink-soft">{{ implode(', ', $seg['members']) }}</p>
                                                </div>
                                            @endforeach
                                        </dd>
                                    @endif
                                    @if ($g['in_market_segments'] !== [] || $g['affinity_segments'] !== [])
                                        <dt class="text-ink-soft">Audience segments</dt>
                                        <dd>
                                            @foreach ($g['in_market_segments'] as $seg) <div>In-market: {{ $seg['name'] }}</div> @endforeach
                                            @foreach ($g['affinity_segments'] as $seg) <div>Affinity: {{ $seg['name'] }}</div> @endforeach
                                            <p class="text-xs text-warn">Suggestions — not validated via API. Pick the closest segment in Google Ads.</p>
                                        </dd>
                                    @endif
                                </dl>
                            @endif
                        </div>
                    </div>
                    @if (is_array($entry['linkedin'] ?? null))
                        @include('livewire.projects.show.targeting-linkedin', ['li' => $entry['linkedin']])
                    @endif
                    @if (is_array($entry['tiktok'] ?? null))
                        @include('livewire.projects.show.targeting-tiktok', ['tt' => $entry['tiktok']])
                    @endif
                @endif
            </section>
        @endforeach
    </div>
@endif
