@php
    use App\Customers\CustomerAggregator;
    use App\Enums\CustomerField;
    use App\Enums\CustomerImportStatus;

    $import = $this->customerImport;
    $canEdit = auth()->user()?->can('update', $project) ?? false;
    $personaNames = $this->personas->pluck('name', 'public_id');
@endphp

<div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
    <div class="min-w-0 lg:col-span-2">
        @if ($import === null || $import->status === CustomerImportStatus::Failed)
            {{-- Upload --}}
            <section class="card p-5" aria-labelledby="customers-upload-title">
                <h2 id="customers-upload-title" class="text-lg font-semibold">Add the client's customer data</h2>
                <p class="muted mt-1">A CSV export from the shop, CRM or booking system. felt aggregates it locally to sharpen the personas, find customer segments and size the lookalike seed.</p>

                @if ($import?->status === CustomerImportStatus::Failed)
                    <div class="mt-4 rounded-md border border-danger/20 bg-danger-bg px-4 py-3 text-sm text-danger" role="alert">
                        <p class="font-medium">“{{ $import->filename }}” could not be aggregated.</p>
                        <p class="mt-0.5">{{ $import->error }}</p>
                        <p class="mt-1 text-ink-soft">The uploaded file has been deleted. Upload it again.</p>
                    </div>
                @endif

                @if ($canEdit)
                    <div class="mt-4" x-data="{ uploading: false }" x-on:livewire-upload-start="uploading = true" x-on:livewire-upload-finish="uploading = false" x-on:livewire-upload-error="uploading = false">
                        <label for="customer-file" class="block text-sm font-medium">CSV file <span class="font-normal text-ink-soft">(at most 10 MB, separated by ; , or tab)</span></label>
                        <input id="customer-file" type="file" wire:model="customerFile" accept=".csv,.txt,text/csv,text/plain"
                               class="mt-1.5 block w-full text-sm file:mr-3 file:rounded-md file:border file:border-line-input file:bg-card file:px-3 file:py-1.5 file:text-sm file:font-medium hover:file:bg-paper"
                               @error('customerFile') aria-invalid="true" aria-describedby="customer-file-error" @enderror>
                        @error('customerFile')<p id="customer-file-error" class="field-error mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                        <p class="mt-2 text-sm text-ink-soft" x-show="uploading" x-cloak role="status">Uploading and checking the columns…</p>
                        <p class="mt-2 text-sm text-ink-soft" wire:loading wire:target="customerFile" role="status">Checking the columns…</p>
                    </div>
                @else
                    <p class="mt-4 text-sm text-ink-soft">You can view this project but not change its customer data.</p>
                @endif
            </section>
        @elseif ($import->status === CustomerImportStatus::AwaitingMapping)
            {{-- Column check --}}
            <section class="card p-5" aria-labelledby="customers-columns-title">
                <h2 id="customers-columns-title" class="text-lg font-semibold">Check the columns</h2>
                <p class="muted mt-1">“{{ $import->filename }}” · {{ number_format((int) $import->row_count) }} customers. felt suggested what each column means; correct anything that is wrong, then aggregate.</p>

                <div class="-mx-5 mt-4 overflow-x-auto">
                    <table class="w-full min-w-[34rem] text-sm">
                        <thead>
                            <tr class="border-y border-line bg-paper/60 text-left text-xs text-ink-soft">
                                <th scope="col" class="px-5 py-2 font-medium">Column</th>
                                <th scope="col" class="px-3 py-2 font-medium">Common values</th>
                                <th scope="col" class="px-5 py-2 font-medium">Use as</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($import->columns ?? [] as $column)
                                <tr wire:key="column-{{ $column['index'] }}" @class(['bg-paper/40' => $column['locked'] !== null])>
                                    <th scope="row" class="px-5 py-2.5 text-left font-medium">
                                        {{ $column['header'] }}
                                        <span class="block text-xs font-normal text-ink-faint">{{ (int) round($column['filled'] * 100) }}% filled</span>
                                    </th>
                                    <td class="px-3 py-2.5 text-ink-soft">
                                        @if ($column['locked'] !== null)
                                            <span class="text-xs">not shown</span>
                                        @elseif ($column['examples'] === [])
                                            <span class="text-xs text-ink-faint">no value shared by 5+ customers</span>
                                        @else
                                            {{ implode(' · ', $column['examples']) }}
                                        @endif
                                    </td>
                                    <td class="px-5 py-2.5">
                                        @if ($column['locked'] === 'identifier')
                                            <span class="badge border-line bg-card text-ink-soft" title="Names, e-mail addresses, phone numbers, addresses and customer numbers identify people. They are never read.">Personal identifier · not read</span>
                                        @elseif ($column['locked'] === 'sensitive')
                                            <span class="badge border-line bg-card text-ink-soft" title="Health, religion, politics, sexual orientation, ethnicity and trade union membership are special categories of personal data, and free-text notes can hold anything. Such columns are never read or targeted.">Sensitive · not read</span>
                                        @else
                                            <label for="map-{{ $column['index'] }}" class="sr-only">Use “{{ $column['header'] }}” as</label>
                                            <select id="map-{{ $column['index'] }}" wire:model="customerMapping.{{ $column['index'] }}" class="input w-full sm:w-60" @disabled(! $canEdit)>
                                                @foreach (CustomerField::cases() as $field)
                                                    <option value="{{ $field->value }}">{{ $field->label() }}</option>
                                                @endforeach
                                            </select>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($canEdit)
                    <div class="mt-5 flex flex-wrap items-center gap-3">
                        <button type="button" wire:click="confirmCustomerColumns" wire:loading.attr="disabled" class="btn-primary">Aggregate customer data</button>
                        <button type="button" wire:click="removeCustomerData" wire:confirm="Discard this file? It is deleted right away." class="btn-ghost">Discard file</button>
                    </div>
                @endif
            </section>
        @elseif ($import->status === CustomerImportStatus::Processing)
            <section class="card px-6 py-10 text-center" role="status" aria-live="polite">
                <svg class="mx-auto h-6 w-6 animate-spin text-felt-700" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".25" stroke-width="3"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                <h2 class="mt-3 text-lg font-semibold">Aggregating {{ number_format((int) $import->row_count) }} customers…</h2>
                <p class="muted mt-1">The uploaded file is deleted as soon as this is done.</p>
            </section>
        @else
            {{-- Results --}}
            @php $aggregates = $import->aggregates ?? ['rows' => 0, 'fields' => [], 'highlights' => []]; @endphp
            <section aria-labelledby="customers-result-title">
                <h2 id="customers-result-title" class="text-lg font-semibold">{{ number_format((int) $aggregates['rows']) }} customers</h2>
                <p class="muted">From “{{ $import->filename }}”, aggregated {{ $import->processed_at?->format('Y-m-d H:i') }}. The file itself has been deleted.</p>

                @if (($aggregates['highlights'] ?? []) !== [])
                    <ul class="mt-3 flex flex-wrap gap-2">
                        @foreach ($aggregates['highlights'] as $highlight)
                            <li class="rounded-md border border-line bg-card px-3 py-1.5 text-sm">{{ $highlight }}</li>
                        @endforeach
                    </ul>
                @endif

                <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                    @foreach ($aggregates['fields'] as $field)
                        <div class="card min-w-0 p-4" wire:key="field-{{ $field['key'] }}">
                            <h3 class="text-sm font-semibold">{{ $field['label'] }}</h3>
                            <p class="text-xs text-ink-faint">known for {{ (int) round($field['filled'] * 100) }}%</p>
                            @if ($field['type'] === 'number')
                                <p class="mt-2 text-2xl font-semibold tabular-nums">{{ CustomerAggregator::formatNumber((float) $field['median'], (string) $field['unit']) }}</p>
                                <p class="text-xs text-ink-soft">median · middle half {{ CustomerAggregator::formatNumber((float) $field['p25'], (string) $field['unit']) }} – {{ CustomerAggregator::formatNumber((float) $field['p75'], (string) $field['unit']) }}</p>
                            @else
                                <dl class="mt-2 space-y-1.5">
                                    @foreach ($field['buckets'] as $bucket)
                                        <div class="grid grid-cols-[minmax(0,1fr)_3rem] items-center gap-x-3 text-sm">
                                            <dt class="truncate" title="{{ $bucket['value'] }}">{{ $bucket['value'] }}</dt>
                                            <dd class="text-right tabular-nums text-ink-soft">{{ (int) round($bucket['share'] * 100) }}%</dd>
                                            <div class="col-span-2 h-1.5 overflow-hidden rounded-full bg-line" aria-hidden="true"><div class="h-full bg-felt-600" style="width: {{ max(1, $bucket['share'] * 100) }}%"></div></div>
                                        </div>
                                    @endforeach
                                </dl>
                                @if ($field['other'] > 0)
                                    <p class="mt-2 text-xs text-ink-faint">{{ number_format($field['other']) }} more in smaller groups (fewer than 5 each, not shown)</p>
                                @endif
                            @endif
                        </div>
                    @endforeach
                </div>
            </section>

            <section class="mt-8" aria-labelledby="segments-title">
                <h2 id="segments-title" class="text-lg font-semibold">Segments</h2>
                @if ($import->segmentList() === [])
                    <p class="muted mt-1">No distinct customer groups: either fewer than 50 customers, or the customers are too similar to split.</p>
                @else
                    <p class="muted mt-1">Groups of similar customers, found locally. Each is described only by what sets it apart.</p>
                    <div class="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-2">
                        @foreach ($import->segmentList() as $segment)
                            <div class="card min-w-0 p-4" wire:key="segment-{{ $segment['index'] }}">
                                <div class="flex items-baseline justify-between gap-3">
                                    <h3 class="font-semibold">{{ $segment['name'] }}</h3>
                                    <span class="text-sm tabular-nums text-ink-soft">{{ (int) round($segment['share'] * 100) }}% · {{ number_format($segment['size']) }}</span>
                                </div>
                                <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-line" aria-hidden="true"><div class="h-full bg-felt-600" style="width: {{ max(1, $segment['share'] * 100) }}%"></div></div>
                                @if ($segment['traits'] !== [])
                                    <ul class="mt-3 list-disc space-y-0.5 pl-5 text-sm">
                                        @foreach ($segment['traits'] as $trait)
                                            <li>{{ $trait }}</li>
                                        @endforeach
                                    </ul>
                                @endif
                                <p class="mt-3 text-sm">
                                    @switch($segment['coverage'])
                                        @case('matched')
                                            <span class="text-felt-800">Described by persona “{{ $personaNames[$segment['persona_id']] ?? 'unknown' }}”</span>
                                            @break
                                        @case('new_persona')
                                            <span class="text-felt-800">New persona “{{ $personaNames[$segment['persona_id']] ?? 'unknown' }}” built from this segment</span>
                                            @break
                                        @case('not_covered')
                                            <span class="text-warn">Not described by any persona</span>
                                            @break
                                        @default
                                            <span class="text-ink-soft">{{ $this->customerModelStep ? 'Not matched yet: generate the personas to match it.' : 'Not matched: needs a local model.' }}</span>
                                    @endswitch
                                </p>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>

            @if ($canEdit)
                <section class="card mt-8 p-5" aria-labelledby="customer-lists-title">
                    <h2 id="customer-lists-title" class="text-lg font-semibold">Hashed customer lists</h2>
                    <p class="muted mt-1">@php($listPlatforms = collect(\App\Audiences\CustomerAudiencePlanner::platforms(app(\App\Targeting\PlatformRecommender::class)->includesLinkedIn($project), app(\App\Targeting\PlatformRecommender::class)->includesTikTok($project)))->map(fn ($p) => $p === \App\Enums\Platform::Google ? 'Google Customer Match' : $p->label()))Customer lists to upload to {{ $listPlatforms->count() > 1 ? $listPlatforms->slice(0, -1)->implode(', ').' and '.$listPlatforms->last() : $listPlatforms->first() }}: to exclude existing customers, as a lookalike seed, and one per segment for its persona. Choose the customer file again, with its e-mail column (and names, postal code and country if you have them). felt hashes it with SHA-256 and hands you a ZIP. Nothing is stored.</p>

                    <ul class="mt-3 divide-y divide-line rounded-md border border-line text-sm">
                        @foreach ($this->customerLists as $list)
                            <li class="flex items-baseline justify-between gap-3 px-3 py-2" wire:key="customer-list-{{ $list['id'] }}">
                                <span class="min-w-0">
                                    <span class="font-medium">{{ $list['name'] }}</span>
                                    @if ($list['segment'] === null)
                                        <span class="text-ink-soft">· exclusion and lookalike seed</span>
                                    @elseif ($list['persona_id'] !== null && isset($personaNames[$list['persona_id']]))
                                        <span class="text-ink-soft">· seed for “{{ $personaNames[$list['persona_id']] }}”</span>
                                    @else
                                        <span class="text-ink-soft">· no persona yet</span>
                                    @endif
                                </span>
                                <span class="shrink-0 tabular-nums text-ink-soft">{{ number_format($list['customers']) }}</span>
                            </li>
                        @endforeach
                    </ul>
                    @if ($import->segmentList() !== [] && $import->assignmentModel() === null)
                        <p class="mt-2 text-sm text-warn">This customer data was imported before felt could sort customers into segments: upload it again above to get one list per segment.</p>
                    @endif

                    <form method="POST" action="{{ route('projects.customer-lists', $project) }}" enctype="multipart/form-data" class="mt-4 space-y-3">
                        @csrf
                        <div>
                            <label for="customer-lists-file" class="block text-sm font-medium">Customer CSV file <span class="font-normal text-ink-soft">(the same export, at most 10 MB)</span></label>
                            <input id="customer-lists-file" name="customer_file" type="file" required accept=".csv,.txt,text/csv,text/plain"
                                   class="mt-1.5 block w-full text-sm file:mr-3 file:rounded-md file:border file:border-line-input file:bg-card file:px-3 file:py-1.5 file:text-sm file:font-medium hover:file:bg-paper"
                                   @error('customer_file', 'audiences') aria-invalid="true" aria-describedby="customer-lists-file-error" @enderror>
                            @error('customer_file', 'audiences')<p id="customer-lists-file-error" class="field-error mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="flex items-start gap-2 text-sm">
                                <input type="checkbox" name="legal_basis" value="1" required class="mt-0.5"
                                       @error('legal_basis', 'audiences') aria-invalid="true" aria-describedby="customer-lists-legal-error" @enderror>
                                <span>The client may use these customers' contact data for advertising (consent or another legal basis) and has informed them, and the client's data processing agreement covers it.</span>
                            </label>
                            @error('legal_basis', 'audiences')<p id="customer-lists-legal-error" class="field-error mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                        </div>
                        <button type="submit" class="btn-primary">Build hashed lists (ZIP)</button>
                    </form>
                </section>
            @endif
        @endif
    </div>

    <aside class="min-w-0 space-y-4">
        @if ($import?->isReady())
            <div class="card p-4">
                <h2 class="text-sm font-semibold">Use it</h2>
                @if ($this->customerModelStep)
                    <p class="mt-1 text-sm text-ink-soft">The local model adds facts from the customer data to the personas, matches segments to them and builds a persona for an uncovered segment while there is room.</p>
                @else
                    <p class="mt-1 text-sm text-ink-soft">No local model is configured, so the customer data is used as statistics only: lookalike seed size, where customers are, and this page. Set <code>LOCAL_LLM_BASE_URL</code> to refine the personas with it.</p>
                @endif
                @can('run', $project)
                    <button type="button" wire:click="{{ $this->personas->isEmpty() ? 'runAll' : 'generatePersonas' }}" @disabled($project->status->isBusy() || ($this->personas->isEmpty() ? false : ! $this->canGeneratePersonas)) class="btn-primary mt-3 w-full">
                        {{ $this->personas->isEmpty() ? 'Run full analysis' : 'Regenerate personas and spec' }}
                    </button>
                @endcan
                @if ($canEdit)
                    <button type="button" wire:click="removeCustomerData" wire:confirm="Remove the customer data and everything derived from it (attributes and personas from segments)?" class="btn-ghost mt-2 w-full text-danger">Remove customer data</button>
                @endif
            </div>
        @endif
        <div class="card p-4 text-sm">
            <h2 class="font-semibold">How customer data is handled</h2>
            <ul class="mt-2 list-disc space-y-1.5 pl-5 text-ink-soft">
                <li>Columns with names, e-mail addresses, phone numbers, addresses or customer numbers, and sensitive columns, are recognised and never read.</li>
                <li>Only aggregates are kept, encrypted. Every group shown covers at least 5 customers.</li>
                <li>The uploaded file is stored encrypted until it is aggregated and then deleted.</li>
                <li>Customer data is confidential: it only ever reaches the local model, never the cloud model.</li>
                <li>Upload customer data only with a legal basis and a data processing agreement with the client.</li>
                <li>Hashed lists are built from a file chosen for that purpose, in memory, and handed over as a ZIP. Neither the file nor the hashes are kept.</li>
            </ul>
        </div>
    </aside>
</div>
