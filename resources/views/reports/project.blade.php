@php
    use App\Support\SpecFormat as F;
    use App\Targeting\Locale;
    /** @var \App\Models\Project $project */
    /** @var \App\Models\TargetingSpec $spec */
    $data = $spec->spec;
    $specPersonas = collect($data['personas'] ?? [])->keyBy('id');
    $categoryLabels = [
        'demographics' => 'Demographics', 'location' => 'Location', 'job' => 'Job & role', 'goals' => 'Goals',
        'pain_points' => 'Pain points', 'objections' => 'Objections', 'triggers' => 'Triggers', 'interests' => 'Interests',
        'channels' => 'Channels', 'search_behavior' => 'Search behaviour', 'exclusion' => 'Exclude because',
    ];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $project->client_name }} · Audience report v{{ $spec->version }} · felt</title>
    <style>
        @page { margin: 22mm 18mm; }
        * { box-sizing: border-box; }
        body { font-family: {!! $pdf ? "'DejaVu Sans', Helvetica, Arial, sans-serif" : "ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif" !!}; color: #1c1b19; font-size: {{ $pdf ? '9.5pt' : '15px' }}; line-height: 1.45; margin: 0; background: {{ $pdf ? '#fff' : '#faf8f5' }}; }
        .page { max-width: 920px; margin: 0 auto; padding: {{ $pdf ? '0' : '32px 24px 64px' }}; }
        h1, h2, h3 { font-family: {!! $pdf ? "'DejaVu Serif', Georgia, serif" : "'Iowan Old Style', 'Palatino Linotype', Palatino, 'Book Antiqua', Georgia, serif" !!}; font-weight: bold; margin: 0; letter-spacing: -0.01em; }
        h1 { font-size: {{ $pdf ? '20pt' : '32px' }}; }
        h2 { font-size: {{ $pdf ? '13pt' : '22px' }}; margin-top: {{ $pdf ? '18pt' : '40px' }}; padding-bottom: 4px; border-bottom: 1px solid #e7e2da; }
        h3 { font-size: {{ $pdf ? '11pt' : '18px' }}; margin-top: {{ $pdf ? '12pt' : '24px' }}; }
        h4 { font-size: {{ $pdf ? '9.5pt' : '15px' }}; color: #1c1b19; margin: 12px 0 4px; font-weight: bold; }
        h2, h3, h4 { page-break-after: avoid; }
        tr, .keep { page-break-inside: avoid; }
        p { margin: 4px 0; }
        .muted { color: #57534c; }
        .faint { color: #6f6a62; font-size: 0.85em; }
        .toolbar { display: flex; gap: 8px; justify-content: space-between; align-items: center; margin-bottom: 24px; font-size: 14px; }
        .toolbar a { color: #2f5d50; text-decoration: none; }
        .btn { display: inline-block; border: 1px solid #d4cdc2; background: #fff; border-radius: 6px; padding: 8px 14px; font-weight: 500; color: #1c1b19 !important; }
        .card { background: #fff; border: 1px solid #e7e2da; border-radius: 8px; padding: {{ $pdf ? '8pt 10pt' : '16px 20px' }}; margin-top: 10px; }
        table { width: 100%; border-collapse: collapse; margin-top: 4px; }
        th, td { text-align: left; vertical-align: top; padding: 3px 6px 3px 0; border-bottom: 1px solid #efebe4; }
        th { font-weight: bold; color: #57534c; font-size: 0.85em; }
        td.num, th.num { text-align: right; white-space: nowrap; }
        .kv td:first-child { width: 28%; color: #57534c; }
        .badge { display: inline-block; border-radius: 9px; padding: 0 6px; font-size: 0.8em; font-weight: bold; white-space: nowrap; }
        .sourced { background: #e8f2ea; color: #2f6b45; }
        .plausible { background: #fbf1de; color: #8a5a12; }
        .hypothesis { background: #f3f1ed; color: #6b675f; border: 1px dashed #b7b2a9; }
        .critical { background: #fbecea; color: #a33a2c; }
        .warning { background: #fbf1de; color: #8a5a12; }
        .info { background: #e9f0f5; color: #2f5470; }
        .notice { border-radius: 6px; padding: 8px 10px; margin-top: 10px; }
        .notice.critical, .notice.warning { border: 1px solid rgba(0,0,0,.06); }
        .chip { display: inline-block; background: #f1ede6; border-radius: 4px; padding: 0 5px; margin: 0 3px 3px 0; font-family: DejaVu Sans Mono, monospace; font-size: 0.85em; }
        .cols { width: 100%; }
        .cols td { width: 50%; border: 0; padding-right: 12px; }
        .break { page-break-before: always; }
        #pdf-footer { position: fixed; bottom: -14mm; left: 0; right: 0; font-size: 7.5pt; color: #6f6a62; border-top: 1px solid #e7e2da; padding-top: 3pt; }
        #pdf-footer .pagenum:after { content: counter(page); }
        @media (max-width: 640px) { table { table-layout: fixed; } td, th { overflow-wrap: anywhere; } .kv td:first-child { width: 36%; } }
        @media print { .toolbar { display: none; } body { background: #fff; } }
    </style>
</head>
<body>
@if ($pdf)
    <div id="pdf-footer">{{ $project->client_name }} · audience report v{{ $spec->version }} · {{ $spec->created_at->format('Y-m-d') }}<span style="float:right">Page <span class="pagenum"></span></span></div>
@endif
<div class="page">
    @unless ($pdf)
        <div class="toolbar">
            <a href="{{ route('projects.show', $project) }}">← Back to {{ $project->client_name }}</a>
            <span>
                <a class="btn" href="{{ route('projects.report.pdf', ['project' => $project, 'version' => $spec->version]) }}">Download PDF</a>
                <a class="btn" href="{{ route('projects.spec.download', ['project' => $project, 'version' => $spec->version]) }}">JSON spec</a>
            </span>
        </div>
    @endunless

    <p class="faint">Audience report · felt {{ $data['generator']['version'] ?? '' }}</p>
    <h1>{{ $project->client_name }}</h1>
    <p class="muted">Targeting spec v{{ $spec->version }} · generated {{ $spec->created_at->format('Y-m-d H:i') }} · schema {{ $spec->schema_version }}</p>

    @if ($data['provenance']['uses_fakes'] ?? false)
        <div class="notice warning">This report was built with fake connectors or models. Audience sizes, search volumes and sources are illustrative only.</div>
    @endif

    <h2>Brief</h2>
    <table class="kv">
        <tr><td>Offer</td><td>{{ $project->offer_description }}</td></tr>
        <tr><td>Website</td><td>{{ $project->website ?? '–' }}</td></tr>
        <tr><td>Market</td><td>{{ $project->market_relationship->label() }} · {{ $project->reach->label() }} · {{ $project->decision_mode->label() }} decision · {{ $project->ticket_size->label() }} ticket</td></tr>
        <tr><td>Campaign goal</td><td>{{ $project->campaign_goal->label() }}</td></tr>
        <tr><td>Regions</td><td>{{ collect($project->regionList())->map->describe()->implode('; ') }}</td></tr>
        <tr><td>Language</td><td>{{ Locale::languageName($project->language) }}</td></tr>
        @if (($data['special_ad_categories'] ?? []) !== [])
            <tr><td>Special ad category</td><td><span class="badge critical">{{ collect($data['special_ad_categories'])->map(fn ($c) => \App\Enums\SpecialAdCategory::from($c)->label())->implode(', ') }}</span> Declare on the Meta campaign (LinkedIn has its own policy for these categories); restricted targeting removed.</td></tr>
        @endif
    </table>

    @if ($customerImport !== null)
        @php
            $customerAggregates = $customerImport->aggregates ?? ['rows' => 0, 'fields' => [], 'highlights' => []];
            $customerPersonaNames = $personas->pluck('name', 'public_id');
        @endphp
        <h2>Customer data <span class="badge info" style="vertical-align:middle">confidential</span></h2>
        <p class="muted">{{ number_format((int) $customerAggregates['rows'], 0, ',', '.') }} customers from the client's own customer list, aggregated locally on {{ $customerImport->processed_at?->format('Y-m-d') }}. Only groups of at least 5 customers are shown; the file itself was deleted after aggregation. Share this section only with the client.</p>
        <table class="kv">
            @foreach ($customerAggregates['fields'] as $field)
                <tr class="keep"><td>{{ $field['label'] }}</td><td>{{ \Illuminate\Support\Str::after(\App\Customers\CustomerAggregator::describeField($field), ': ') }}</td></tr>
            @endforeach
            @foreach ($customerAggregates['highlights'] as $highlight)
                <tr class="keep"><td>{{ $loop->first ? 'Behaviour' : '' }}</td><td>{{ $highlight }}</td></tr>
            @endforeach
        </table>
        @if ($customerImport->segmentList() !== [])
            <h4>Segments</h4>
            <table>
                <thead><tr><th style="width:18%">Segment</th><th class="num" style="width:12%">Share</th><th>What sets it apart</th><th style="width:28%">Persona</th></tr></thead>
                <tbody>
                    @foreach ($customerImport->segmentList() as $segment)
                        <tr>
                            <td>{{ $segment['name'] }}</td>
                            <td class="num">{{ (int) round($segment['share'] * 100) }}%</td>
                            <td>{{ implode('; ', $segment['traits']) }}</td>
                            <td>
                                @switch($segment['coverage'])
                                    @case('matched') {{ $customerPersonaNames[$segment['persona_id']] ?? '–' }} @break
                                    @case('new_persona') {{ $customerPersonaNames[$segment['persona_id']] ?? '–' }} (built from this segment) @break
                                    @case('not_covered') <span class="badge warning">not covered</span> @break
                                    @default <span class="faint">not matched</span>
                                @endswitch
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    <h2>How to read the evidence</h2>
    <p>
        @foreach (\App\Enums\EvidenceLevel::cases() as $level)
            <span class="badge {{ $level->value }}">{{ $level->label() }}</span> {{ $level->description() }}&nbsp;&nbsp;
        @endforeach
    </p>

    <h2>Personas</h2>
    @if ($personasReplaced)
        <p class="muted">The personas have been regenerated since version {{ $spec->version }} was built. Attribute details are shown only for personas that still exist; the targeting below is unchanged from this version.</p>
    @endif
    @foreach ($personas as $persona)
        @php $counts = $persona->evidenceCounts(); @endphp
        <div class="card">
            <div class="keep">
                <p class="faint">{{ $persona->type->label() }}@if ($persona->isNegative()) · used for exclusions @endif</p>
                <h3 style="margin-top:2px">{{ $persona->name }}</h3>
                <p class="muted">{{ $persona->headline }}</p>
                <p>{{ $persona->summary }}</p>
                <p class="faint">{{ $counts['sourced'] }} sourced · {{ $counts['plausible'] }} plausible · {{ $counts['hypothesis'] }} hypothesis</p>
            </div>
            <table>
                <thead><tr><th style="width:22%">Category</th><th>Attribute</th><th class="num" style="width:16%">Evidence</th></tr></thead>
                <tbody>
                    @foreach ($categoryLabels as $category => $label)
                        @foreach ($persona->attributesInCategory($category) as $attribute)
                            <tr>
                                <td class="muted">{{ $loop->first ? $label : '' }}</td>
                                <td>
                                    @unless (in_array(\Illuminate\Support\Str::lower($attribute->label), [\Illuminate\Support\Str::lower($label), \Illuminate\Support\Str::lower(\Illuminate\Support\Str::singular($label))], true)){{ $attribute->label }}: @endunless{{ $attribute->value }}
                                    @foreach ($attribute->signals->take(2) as $signal)
                                        <br><span class="faint">↳ {{ str_starts_with($signal->source_url, 'http') ? $signal->sourceHost() : ($signal->kind === \App\Enums\SignalKind::CustomerData ? 'customer data' : 'confidential briefing') }}: {{ \Illuminate\Support\Str::limit($signal->title, 90) }}</span>
                                    @endforeach
                                </td>
                                <td class="num"><span class="badge {{ $attribute->evidence_level->value }}">{{ $attribute->evidence_level->label() }}</span></td>
                            </tr>
                        @endforeach
                    @endforeach
                </tbody>
            </table>
        </div>
    @endforeach

    <h2 @class(['break' => $pdf])>Targeting</h2>
    @foreach ($data['personas'] ?? [] as $entry)
        <div class="card">
            <h3 style="margin-top:0">{{ $entry['name'] }}</h3>
            <p class="muted">{{ $entry['headline'] }}@if (! $entry['is_negative'] && $entry['primary_platform']) · lead platform: {{ \App\Enums\Platform::from($entry['primary_platform'])->label() }}@endif</p>

            @if ($entry['is_negative'])
                @php $c = $entry['exclusion_contributions'] ?? []; @endphp
                <h4>Excluded on Meta</h4>
                <p>{{ collect(array_merge($c['meta_interests'] ?? [], $c['meta_behaviors'] ?? []))->pluck('name')->implode(', ') ?: 'None' }}</p>
                <h4>Negative keywords on Google</h4>
                <p>@forelse ($c['google_negative_keywords'] ?? [] as $kw)<span class="chip">{{ $kw['text'] }}</span>@empty None @endforelse</p>
                @if (($c['linkedin'] ?? []) !== [])
                    <h4>Excluded on LinkedIn</h4>
                    <p>{{ collect($c['linkedin'])->map(fn ($e) => $e['name'].' ('.\App\Targeting\LinkedInSpecBuilder::facetLabel($e['facet']).')')->implode(', ') }}</p>
                @endif
            @else
                @if ($m = $entry['meta'])
                    <h4>Meta · {{ F::reachStatus($m['reach_estimate']['status'] ?? null) }} ({{ F::reach($m['reach_estimate'] ?? null) }})</h4>
                    <table class="kv">
                        <tr><td>Strategy</td><td>{{ F::strategy($m['audience_strategy']['recommendation'] ?? null) }} — {{ $m['audience_strategy']['rationale'] ?? '' }}</td></tr>
                        <tr><td>Age / gender</td><td>{{ $m['age_min'] }}–{{ $m['age_max'] }}{{ $m['age_max'] >= 65 ? '+' : '' }} · {{ $m['genders'] === [] ? 'all genders' : implode(', ', array_map(fn ($g) => $g === 1 ? 'men' : 'women', $m['genders'])) }}</td></tr>
                        <tr><td>Locations</td><td>
                            {{ collect($m['geo_locations']['countries'] ?? [])->map(fn ($c) => Locale::countryName($c))
                                ->merge(collect($m['geo_locations']['custom_locations'] ?? [])->map(fn ($l) => ($l['name'] ?? 'Point').' +'.$l['radius'].' km'))
                                ->merge(($m['geo_locations']['zips'] ?? []) !== [] ? [count($m['geo_locations']['zips']).' postal codes'] : [])
                                ->implode('; ') }}
                        </td></tr>
                        <tr><td>Languages</td><td>{{ collect($m['locales'])->pluck('name')->implode(', ') ?: 'all' }}</td></tr>
                        <tr><td>Interests</td><td>{{ collect(array_merge($m['interests'], $m['behaviors']))->map(fn ($o) => $o['name'].' ('.F::people($o['audience_size_lower_bound'] ?? null).'+)')->implode(', ') ?: 'none — broad' }}</td></tr>
                        @php $ex = $m['exclusions']; $exList = collect(array_merge($ex['interests'] ?? [], $ex['behaviors'] ?? []))->pluck('name')->merge($ex['custom_audiences'] ?? []); @endphp
                        @if ($exList->isNotEmpty())
                            <tr><td>Exclusions</td><td>{{ $exList->implode(', ') }}</td></tr>
                        @endif
                        @if (($m['lookalikes'] ?? []) !== [])
                            <tr><td>Lookalikes</td><td>
                                @foreach ($m['lookalikes'] as $lal)
                                    {{ $lal['percentage_tier'] }} of {{ $lal['seed_source'] }}@if ($lal['seed_size_warning']) <span class="badge warning">seed too small</span>@endif<br>
                                @endforeach
                            </td></tr>
                        @endif
                        <tr><td>Placements</td><td>{{ $m['placements']['mode'] === 'advantage_plus' ? 'Advantage+ placements' : implode(', ', $m['placements']['publisher_platforms']) }}</td></tr>
                        @if (($m['restrictions_applied'] ?? []) !== [])
                            <tr><td>Restrictions</td><td>{{ implode(' ', $m['restrictions_applied']) }}</td></tr>
                        @endif
                    </table>
                @endif

                @if ($g = $entry['google'])
                    <h4>Google · {{ number_format($g['volume_summary']['total_monthly_searches'] ?? 0) }} searches / month</h4>
                    <table>
                        <thead><tr><th>Keyword</th><th>Match</th><th class="num">Searches</th><th class="num">CPC</th></tr></thead>
                        <tbody>
                            @foreach ($g['keywords'] as $kw)
                                <tr>
                                    <td>{{ $kw['text'] }}</td>
                                    <td class="muted">{{ F::enumLabel($kw['match_type']) }}</td>
                                    <td class="num">{{ $kw['avg_monthly_searches'] !== null ? number_format($kw['avg_monthly_searches']) : '–' }}</td>
                                    <td class="num">{{ $kw['cpc_low'] !== null ? number_format($kw['cpc_low'], 2).'–'.number_format($kw['cpc_high'], 2).' '.$kw['currency'] : '–' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    @if ($g['negative_keywords'] !== [])
                        <p style="margin-top:6px"><span class="faint">Negative keywords:</span> @foreach ($g['negative_keywords'] as $kw)<span class="chip">{{ $kw['text'] }}</span>@endforeach</p>
                    @endif
                    <p class="faint">Age: {{ collect($g['demographics']['age_ranges'])->map(fn ($r) => F::ageRange($r))->implode(', ') ?: 'all' }} · Locations: {{ collect($g['locations'])->map(fn ($l) => $l['name'].($l['type'] === 'proximity' ? ' +'.$l['radius_km'].' km' : ''))->implode('; ') }}</p>
                    @if ($g['in_market_segments'] !== [] || $g['affinity_segments'] !== [])
                        <p class="faint">Segment suggestions (not API-validated): {{ collect($g['in_market_segments'])->merge($g['affinity_segments'])->pluck('name')->implode(', ') }}</p>
                    @endif
                @endif

                @if (is_array($l = $entry['linkedin'] ?? null))
                    <h4>LinkedIn · {{ F::audienceStatus($l['audience_count']['status'] ?? null) }} ({{ F::audienceCount($l['audience_count'] ?? null) }})</h4>
                    <table class="kv">
                        @foreach (['job_titles' => 'Job titles', 'skills' => 'Skills', 'job_functions' => 'Job functions', 'seniorities' => 'Seniority', 'industries' => 'Industries', 'company_sizes' => 'Company size'] as $key => $label)
                            @if (($l[$key] ?? []) !== [])
                                <tr><td>{{ $label }}</td><td>{{ collect($l[$key])->pluck('name')->implode(', ') }}</td></tr>
                            @endif
                        @endforeach
                        <tr><td>Locations</td><td>{{ collect($l['locations'])->pluck('name')->implode('; ') ?: 'none' }}@if ($l['unresolved_locations'] !== []) <span class="badge warning">not resolved: {{ implode(', ', $l['unresolved_locations']) }}</span>@endif</td></tr>
                        <tr><td>Profile language</td><td>{{ collect($l['interface_locales'])->pluck('name')->implode(', ') ?: 'all' }}</td></tr>
                        @if ($l['exclusions'] !== [])
                            <tr><td>Exclusions</td><td>{{ collect($l['exclusions'])->pluck('name')->implode(', ') }}</td></tr>
                        @endif
                        <tr><td>Audience expansion</td><td>{{ $l['audience_expansion']['enabled'] ? 'On' : 'Off' }}@if ($l['audience_expansion']['rationale'] !== '') — {{ $l['audience_expansion']['rationale'] }}@endif</td></tr>
                        @if (($l['restrictions_applied'] ?? []) !== [])
                            <tr><td>Restrictions</td><td>{{ implode(' ', $l['restrictions_applied']) }}</td></tr>
                        @endif
                    </table>
                    <p class="faint">Job titles, skills and job functions together describe the role (any of them matches); the other groups narrow it. Every option was checked against LinkedIn's targeting search.</p>
                @endif

                @if (is_array($t = $entry['tiktok'] ?? null))
                    <h4>TikTok (secondary) · {{ F::reachStatus($t['audience_size']['status'] ?? null) }} ({{ F::reach($t['audience_size'] ?? null) }})</h4>
                    <table class="kv">
                        @foreach (['interests' => ['Interests', $t['interests']], 'video' => ['Watched videos about', $t['video_interactions']['categories']], 'creator' => ['Follows creators of', $t['creator_interactions']['categories']]] as [$label, $options])
                            @if ($options !== [])
                                <tr><td>{{ $label }}</td><td>{{ collect($options)->pluck('name')->implode(', ') }}</td></tr>
                            @endif
                        @endforeach
                        <tr><td>Locations</td><td>{{ collect($t['locations'])->pluck('name')->implode('; ') ?: 'none' }}@if ($t['unresolved_locations'] !== []) <span class="badge warning">not resolved: {{ implode(', ', $t['unresolved_locations']) }}</span>@endif</td></tr>
                        <tr><td>Language</td><td>{{ collect($t['languages'])->pluck('name')->implode(', ') ?: 'all' }}</td></tr>
                        <tr><td>Age · gender</td><td>{{ collect($t['age_groups'])->map(fn ($g) => F::ageRange($g))->implode(', ') }} · {{ F::tikTokGender($t['gender']) }}</td></tr>
                        @if ($t['excluded_custom_audiences'] !== [])
                            <tr><td>Exclude</td><td>{{ implode('; ', $t['excluded_custom_audiences']) }}</td></tr>
                        @endif
                        <tr><td>Targeting expansion</td><td>{{ $t['targeting_expansion']['enabled'] ? 'On' : 'Off' }}@if ($t['targeting_expansion']['rationale'] !== '') — {{ $t['targeting_expansion']['rationale'] }}@endif</td></tr>
                        @if (($t['restrictions_applied'] ?? []) !== [])
                            <tr><td>Restrictions</td><td>{{ implode(' ', $t['restrictions_applied']) }}</td></tr>
                        @endif
                    </table>
                    <p class="faint">Interests and behaviours: any of them matches. Every category was checked against TikTok's targeting options.</p>
                @endif
            @endif
        </div>
    @endforeach

    @if (is_array($audiences = $data['custom_audiences'] ?? null) && ($audiences['lists'] ?? []) !== [])
        @php $names = collect($data['personas'] ?? [])->pluck('name', 'id'); $useLabels = ['exclusion' => 'Exclude from', 'lookalike_seed' => 'Lookalike seed for', 'persona_seed' => 'Seed for']; @endphp
        <h2>Customer lists <span class="badge info" style="vertical-align:middle">confidential</span></h2>
        <p class="muted">Hashed lists from the imported customer data, uploaded by the agency to each platform. felt builds them on demand and does not store them.</p>
        <table>
            <tr><th>List</th><th>Customers</th><th>Use</th><th>Files</th></tr>
            @foreach ($audiences['lists'] as $list)
                <tr>
                    <td>{{ $list['name'] }}</td>
                    <td>{{ number_format($list['customers']) }}</td>
                    <td>@forelse ($list['uses'] as $use){{ $useLabels[$use['use']] ?? $use['use'] }} {{ collect($use['persona_ids'])->map(fn ($id) => $names[$id] ?? $id)->implode(', ') }}@if (! $loop->last)<br>@endif @empty — @endforelse</td>
                    <td>{{ collect($list['files'])->map(fn ($f) => \App\Enums\Platform::from($f['platform'])->label().($f['below_minimum'] ? ' (below minimum)' : ''))->implode(', ') }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    <h2>Warnings</h2>
    @forelse ($warnings as $warning)
        <p><span class="badge {{ $warning->severity->value }}">{{ $warning->severity->label() }}</span> {{ $warning->message }}@if ($warning->persona) <span class="faint">({{ $warning->persona->name }})</span>@endif</p>
    @empty
        <p class="muted">No warnings.</p>
    @endforelse

    <h2>Method</h2>
    <p class="muted">felt researched public signals (website, web research with citations, keyword data, reviews, ad library) and kept the source URL and retrieval time for each. Personas were generated from those signals; every attribute carries an evidence level. Every Meta interest and every LinkedIn targeting option was checked against the platform's targeting search and replaced by the closest real option or dropped. Sensitive attributes (health, religion, politics, sexual orientation, ethnicity, trade union membership) are never used for targeting. Client data from the confidential briefing and from the customer list was processed by a local model only; customer data was reduced to aggregates of at least 5 customers before any use.</p>
    <p class="faint">Connectors: {{ collect($data['provenance']['connectors'] ?? [])->map(fn ($mode, $name) => str_replace('_', ' ', $name).' '.$mode)->implode(', ') }} · Models: cloud {{ $data['provenance']['llm']['cloud'] ?? '–' }}, local {{ $data['provenance']['llm']['local'] ?? '–' }}</p>
</div>
</body>
</html>
