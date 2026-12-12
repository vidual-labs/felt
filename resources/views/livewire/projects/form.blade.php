<div>
    <div class="mb-6">
        <a href="{{ $project ? route('projects.show', $project) : route('projects.index') }}" class="text-sm text-ink-soft hover:text-ink" wire:navigate>← {{ $project ? $project->client_name : 'Clients' }}</a>
        <h1 class="mt-2 text-3xl font-semibold">{{ $project ? 'Edit project' : 'New client project' }}</h1>
        <p class="muted mt-1">Everything except the confidential briefing is treated as public information and may be processed by the cloud model.</p>
    </div>

    <form wire:submit="save" class="space-y-6">
        @if ($errors->any())
            <div role="alert" tabindex="-1" class="rounded-md border border-l-4 border-line border-l-danger bg-card px-4 py-3 text-sm"
                 x-data x-init="$el.focus(); $el.scrollIntoView({ block: 'center', behavior: 'smooth' })">
                <p class="font-semibold text-danger">Please fix {{ $errors->count() === 1 ? 'one field' : $errors->count().' fields' }} before saving.</p>
                <ul class="mt-1 list-disc pl-5 text-ink-soft">
                    @foreach (collect($errors->all())->unique()->take(6) as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        {{-- Client --}}
        <section class="card p-6" aria-labelledby="sec-client">
            <h2 id="sec-client" class="text-lg font-semibold">Client</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="client_name" class="field-label">Client name</label>
                    <input id="client_name" type="text" wire:model="client_name" class="input" required @error('client_name') aria-invalid="true" aria-describedby="client_name-error" @enderror>
                    @error('client_name') <p id="client_name-error" class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="website" class="field-label">Website <span class="font-normal text-ink-faint">(optional)</span></label>
                    <input id="website" type="url" wire:model="website" class="input" placeholder="https://" @error('website') aria-invalid="true" aria-describedby="website-error" @enderror>
                    <p class="field-hint">Crawled for offer, audience and tone signals (respects robots.txt).</p>
                    @error('website') <p id="website-error" class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-2">
                    <label for="offer" class="field-label">Offer</label>
                    <textarea id="offer" rows="4" wire:model="offer_description" class="input" required @error('offer_description') aria-invalid="true" aria-describedby="offer-error" @enderror
                              placeholder="What does the client sell, to whom, at what price, and what makes it different?"></textarea>
                    @error('offer_description') <p id="offer-error" class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="language" class="field-label">Campaign language</label>
                    <select id="language" wire:model="language" class="input">
                        @foreach ($languages as $code => $name)
                            <option value="{{ $code }}">{{ $name }}</option>
                        @endforeach
                    </select>
                    @error('language') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>
        </section>

        {{-- Market dimensions --}}
        <section class="card p-6" aria-labelledby="sec-dimensions">
            <h2 id="sec-dimensions" class="text-lg font-semibold">Market dimensions</h2>
            <p class="muted mt-1">These five choices decide which sources felt researches, which persona types it builds and which platform it recommends.</p>
            <div class="mt-4 space-y-6">
                @foreach ($dimensions as $field => [$label, $cases])
                    <fieldset wire:key="dim-{{ $field }}">
                        <legend class="field-label">{{ $label }}</legend>
                        <div @class(['grid auto-rows-fr gap-2', 'sm:grid-cols-3' => count($cases) === 3, 'sm:grid-cols-3 lg:grid-cols-5' => count($cases) === 5, 'sm:grid-cols-2 lg:grid-cols-4' => ! in_array(count($cases), [3, 5], true)])>
                            @foreach ($cases as $case)
                                <label wire:key="{{ $field }}-{{ $case->value }}"
                                       class="flex cursor-pointer items-start gap-2 rounded-md border border-line p-2.5 text-sm transition-colors has-checked:border-felt-600 has-checked:bg-felt-50 hover:border-line-strong">
                                    <input type="radio" wire:model.live="{{ $field }}" value="{{ $case->value }}" class="mt-0.5 shrink-0">
                                    <span>
                                        <span class="block font-medium">{{ $case->label() }}</span>
                                        <span class="block text-xs text-ink-soft">{{ $case->description() }}</span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                        @error($field) <p class="field-error">{{ $message }}</p> @enderror
                    </fieldset>
                @endforeach
            </div>
            @if ($campaign_goal === 'recruiting')
                <p class="mt-4 rounded-md bg-warn-bg px-3 py-2 text-sm text-warn">Recruiting campaigns fall under Meta's employment special ad category. felt will widen age ranges, drop gender, postal code, exclusion and lookalike targeting automatically.</p>
            @endif
        </section>

        {{-- Regions --}}
        <section class="card p-6" aria-labelledby="sec-regions">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <h2 id="sec-regions" class="text-lg font-semibold">Regions</h2>
                    <p class="muted mt-1">Where the campaign runs. DACH is the default market.</p>
                </div>
                <button type="button" wire:click="addRegion" class="btn-secondary">Add region</button>
            </div>
            @error('regions') <p class="field-error">{{ $message }}</p> @enderror
            <div class="mt-4 space-y-3">
                @foreach ($regions as $i => $region)
                    <div wire:key="region-{{ $i }}" class="rounded-md border border-line p-4">
                        <div class="grid gap-3 sm:grid-cols-6">
                            <div class="sm:col-span-2">
                                <label for="region-{{ $i }}-type" class="field-label">Type</label>
                                <select id="region-{{ $i }}-type" wire:model.live="regions.{{ $i }}.type" class="input">
                                    @foreach ($regionTypes as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="sm:col-span-2">
                                <label for="region-{{ $i }}-country" class="field-label">Country</label>
                                <select id="region-{{ $i }}-country" wire:model="regions.{{ $i }}.country" class="input">
                                    @foreach ($countries as $code => $name)
                                        <option value="{{ $code }}">{{ $name }}</option>
                                    @endforeach
                                </select>
                                @error("regions.$i.country") <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                            @if ($region['type'] !== 'country')
                                <div class="sm:col-span-2">
                                    <label for="region-{{ $i }}-label" class="field-label">{{ $region['type'] === 'postal_codes' ? 'Area name' : 'Name' }}</label>
                                    <input id="region-{{ $i }}-label" type="text" wire:model="regions.{{ $i }}.label" class="input"
                                           placeholder="{{ $region['type'] === 'region' ? 'e.g. Bavaria' : 'e.g. Munich' }}">
                                    @error("regions.$i.label") <p class="field-error">{{ $message }}</p> @enderror
                                </div>
                            @endif
                            @if (in_array($region['type'], ['radius', 'city'], true))
                                <div class="sm:col-span-2">
                                    <label for="region-{{ $i }}-lat" class="field-label">Latitude @if ($region['type'] === 'city')<span class="font-normal text-ink-faint">(optional)</span>@endif</label>
                                    <input id="region-{{ $i }}-lat" type="text" inputmode="decimal" wire:model="regions.{{ $i }}.latitude" class="input" placeholder="e.g. 48.1374">
                                    @error("regions.$i.latitude") <p class="field-error">{{ $message }}</p> @enderror
                                </div>
                                <div class="sm:col-span-2">
                                    <label for="region-{{ $i }}-lng" class="field-label">Longitude @if ($region['type'] === 'city')<span class="font-normal text-ink-faint">(optional)</span>@endif</label>
                                    <input id="region-{{ $i }}-lng" type="text" inputmode="decimal" wire:model="regions.{{ $i }}.longitude" class="input" placeholder="e.g. 11.5755">
                                    @error("regions.$i.longitude") <p class="field-error">{{ $message }}</p> @enderror
                                </div>
                                <div class="sm:col-span-2">
                                    <label for="region-{{ $i }}-radius" class="field-label">Radius (km) @if ($region['type'] === 'city')<span class="font-normal text-ink-faint">(optional)</span>@endif</label>
                                    <input id="region-{{ $i }}-radius" type="number" min="1" max="500" wire:model="regions.{{ $i }}.radius_km" class="input" placeholder="e.g. 10">
                                    @error("regions.$i.radius_km") <p class="field-error">{{ $message }}</p> @enderror
                                </div>
                            @endif
                            @if ($region['type'] === 'postal_codes')
                                <div class="sm:col-span-6">
                                    <label for="region-{{ $i }}-zips" class="field-label">Postal codes</label>
                                    <input id="region-{{ $i }}-zips" type="text" wire:model="regions.{{ $i }}.postal_codes" class="input" placeholder="e.g. 80331, 80333">
                                    <p class="field-hint">Separate with commas or spaces.</p>
                                    @error("regions.$i.postal_codes") <p class="field-error">{{ $message }}</p> @enderror
                                </div>
                            @endif
                        </div>
                        @if (count($regions) > 1)
                            <div class="mt-3 text-right">
                                <button type="button" wire:click="removeRegion({{ $i }})" class="text-xs text-ink-soft hover:text-danger">Remove region</button>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Competitors --}}
        <section class="card p-6" aria-labelledby="sec-competitors">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <h2 id="sec-competitors" class="text-lg font-semibold">Competitors <span class="font-sans text-sm font-normal text-ink-soft">(optional, up to 5)</span></h2>
                    <p class="muted mt-1">Used for the Meta Ad Library and review research.</p>
                </div>
                @if (count($competitors) < 5)
                    <button type="button" wire:click="addCompetitor" class="btn-secondary">Add competitor</button>
                @endif
            </div>
            @if ($competitors !== [])
                <div class="mt-4 space-y-3">
                    @foreach ($competitors as $i => $competitor)
                        <div wire:key="competitor-{{ $i }}" class="grid items-start gap-3 sm:grid-cols-[1fr_1fr_auto]">
                            <div>
                                <label for="competitor-{{ $i }}-name" class="sr-only">Competitor name</label>
                                <input id="competitor-{{ $i }}-name" type="text" wire:model="competitors.{{ $i }}.name" class="input" placeholder="Name">
                                @error("competitors.$i.name") <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label for="competitor-{{ $i }}-website" class="sr-only">Competitor website</label>
                                <input id="competitor-{{ $i }}-website" type="url" wire:model="competitors.{{ $i }}.website" class="input" placeholder="https:// (optional)">
                                @error("competitors.$i.website") <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                            <button type="button" wire:click="removeCompetitor({{ $i }})" class="btn-ghost" aria-label="Remove competitor {{ $i + 1 }}">Remove</button>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- Confidential briefing --}}
        <section class="card border-felt-100 p-6" aria-labelledby="sec-confidential">
            <div class="flex items-start gap-3">
                <svg class="mt-1 h-5 w-5 shrink-0 text-felt-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
                <div class="w-full">
                    <h2 id="sec-confidential" class="text-lg font-semibold">Confidential briefing <span class="text-sm font-normal text-ink-faint">(optional)</span></h2>
                    <p class="muted mt-1">Customer insights, sales notes or numbers from the client. Stored encrypted and processed <strong class="font-medium text-ink">only by the local model</strong>, never sent to a cloud service. Personas refined with it are marked as confidential.</p>
                    <label for="confidential" class="sr-only">Confidential briefing</label>
                    <textarea id="confidential" rows="4" wire:model="confidential_notes" class="input mt-3"></textarea>
                    @error('confidential_notes') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>
        </section>

        <div class="flex items-center justify-end gap-3">
            <a href="{{ $project ? route('projects.show', $project) : route('projects.index') }}" class="btn-ghost" wire:navigate>Cancel</a>
            <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="save">
                <span wire:loading.remove wire:target="save">{{ $project ? 'Save changes' : 'Create project' }}</span>
                <span wire:loading wire:target="save">Saving…</span>
            </button>
        </div>
    </form>
</div>
