<div @if ($this->anyBusy) wire:poll.5s @endif>
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-3xl font-semibold">Clients</h1>
            <p class="muted mt-1">Research a client market, derive personas with evidence, export a targeting spec for Meta and Google.</p>
        </div>
        <a href="{{ route('projects.create') }}" class="btn-primary" wire:navigate>New client project</a>
    </div>

    @if (session('status'))
        <div class="mb-4 rounded-md border border-felt-100 bg-felt-50 px-4 py-2.5 text-sm text-felt-800" role="status">{{ session('status') }}</div>
    @endif

    @if ($this->projects->isEmpty() && $search === '')
        <div class="card flex flex-col items-center gap-3 px-6 py-16 text-center">
            <x-felt-mark class="h-10 w-10 text-felt-700/60" />
            <h2 class="text-xl font-semibold">No client projects yet</h2>
            <p class="muted max-w-md">Start with the client's website, offer and regions. felt plans the research from five market dimensions and works through it in the background.</p>
            <div class="mt-2 flex gap-2">
                <a href="{{ route('projects.create') }}" class="btn-primary" wire:navigate>Create the first project</a>
            </div>
            <p class="text-xs text-ink-faint">Want sample data? Run <code class="font-mono">php artisan felt:demo</code>.</p>
        </div>
    @else
        <div class="mb-3">
            <label for="search" class="sr-only">Search clients</label>
            <input id="search" type="search" wire:model.live.debounce.300ms="search" placeholder="Search name or website…" class="input max-w-xs">
        </div>

        <div class="card overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-line bg-paper text-xs text-ink-soft">
                    <tr>
                        <th scope="col" class="px-4 py-2.5 font-medium">Client</th>
                        <th scope="col" class="hidden px-4 py-2.5 font-medium sm:table-cell">Market</th>
                        <th scope="col" class="px-4 py-2.5 font-medium">Status</th>
                        <th scope="col" class="hidden px-4 py-2.5 text-right font-medium md:table-cell">Signals</th>
                        <th scope="col" class="hidden px-4 py-2.5 text-right font-medium md:table-cell">Personas</th>
                        <th scope="col" class="px-4 py-2.5 font-medium">Spec</th>
                        <th scope="col" class="hidden px-4 py-2.5 font-medium lg:table-cell">Updated</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @forelse ($this->projects as $project)
                        <tr wire:key="project-{{ $project->public_id }}" class="hover:bg-paper/60">
                            <td class="px-4 py-3">
                                <a href="{{ route('projects.show', $project) }}" class="font-medium text-ink hover:text-felt-700" wire:navigate>{{ $project->client_name }}</a>
                                @if ($project->website)
                                    <div class="text-xs text-ink-faint">{{ parse_url($project->website, PHP_URL_HOST) ?: $project->website }}</div>
                                @endif
                            </td>
                            <td class="hidden px-4 py-3 text-ink-soft sm:table-cell">
                                {{ $project->market_relationship->label() }} · {{ $project->campaign_goal->label() }}
                                <div class="text-xs text-ink-faint">{{ $project->reach->label() }}</div>
                            </td>
                            <td class="px-4 py-3"><x-project-status :status="$project->status" /></td>
                            <td class="hidden px-4 py-3 text-right tabular-nums text-ink-soft md:table-cell">{{ $project->signals_count }}</td>
                            <td class="hidden px-4 py-3 text-right tabular-nums text-ink-soft md:table-cell">{{ $project->personas_count }}</td>
                            <td class="px-4 py-3 text-ink-soft">
                                @if ($project->latestSpec)
                                    v{{ $project->latestSpec->version }}
                                @else
                                    <span class="text-ink-faint">–</span>
                                @endif
                            </td>
                            <td class="hidden px-4 py-3 text-ink-faint lg:table-cell" title="{{ $project->updated_at->toDayDateTimeString() }}">{{ $project->updated_at->diffForHumans() }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-10 text-center text-ink-soft">No client matches “{{ $search }}”. <button type="button" wire:click="$set('search', '')" class="font-medium text-felt-700 hover:underline">Clear search</button></td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif
</div>
