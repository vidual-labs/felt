<div @if ($project->status->isBusy() || $this->customerImport?->status === \App\Enums\CustomerImportStatus::Processing) wire:poll.2s="refreshStatus" @endif>
    {{-- Header --}}
    <div class="mb-6">
        <a href="{{ route('projects.index') }}" class="text-sm text-ink-soft hover:text-ink" wire:navigate>← Clients</a>
        <div class="mt-2 flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-3">
                    <h1 class="text-3xl font-semibold">{{ $project->client_name }}</h1>
                    <x-project-status :status="$project->status" />
                    @if ($this->customerImport?->isReady())
                        <span class="badge border-felt-700/40 bg-card text-felt-800" title="Aggregated customer data is processed by the local model only.">Customer data · local only</span>
                    @endif
                    @if ($project->hasConfidentialNotes())
                        <span class="badge border-felt-700/40 bg-card text-felt-800" title="The confidential briefing is processed by the local model only.">Confidential briefing · local only</span>
                    @endif
                </div>
                <p class="muted mt-1">
                    {{ $project->market_relationship->label() }} · {{ $project->reach->label() }} · {{ $project->decision_mode->label() }} decision · {{ $project->ticket_size->label() }} ticket · Goal: {{ $project->campaign_goal->label() }}
                </p>
                @if ($project->website)
                    <a href="{{ $project->website }}" class="text-sm text-felt-700 hover:underline" target="_blank" rel="noopener noreferrer">{{ $project->website }}</a>
                @endif
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if ($this->spec)
                    <a href="{{ route('projects.report', ['project' => $project, 'version' => $this->spec->version]) }}" class="btn-secondary" target="_blank">Report</a>
                    <a href="{{ route('projects.report.pdf', ['project' => $project, 'version' => $this->spec->version]) }}" class="btn-secondary">PDF</a>
                    <a href="{{ route('projects.spec.download', ['project' => $project, 'version' => $this->spec->version]) }}" class="btn-secondary">JSON spec</a>
                @endif
                @can('update', $project)
                    <a href="{{ route('projects.edit', $project) }}" class="btn-ghost" wire:navigate>Edit</a>
                @endcan
            </div>
        </div>
    </div>

    @if (session('status'))
        <div class="mb-4 rounded-md border border-felt-100 bg-felt-50 px-4 py-2.5 text-sm text-felt-800" role="status">{{ session('status') }}</div>
    @endif
    @if ($error)
        <div class="mb-4 rounded-md border border-danger/20 bg-danger-bg px-4 py-2.5 text-sm text-danger" role="alert">{{ $error }}</div>
    @endif
    @if ($project->status === \App\Enums\ProjectStatus::Failed && $project->last_error)
        <div class="mb-4 rounded-md border border-danger/20 bg-danger-bg px-4 py-3 text-sm text-danger" role="alert">
            <p class="font-medium">The last step failed.</p>
            <p class="mt-0.5">{{ $project->last_error }}</p>
        </div>
    @endif

    {{-- Tabs --}}
    @php
        $tabs = [
            'overview' => 'Overview',
            'research' => 'Research',
            'customers' => 'Customers',
            'personas' => 'Personas',
            'targeting' => 'Targeting',
            'warnings' => 'Warnings',
        ];
        $tabCounts = [
            'research' => array_sum($this->signalCounts),
            'personas' => $this->personas->count(),
            'warnings' => $this->warnings->count(),
        ];
    @endphp
    <div class="mb-6 border-b border-line">
        <div class="-mb-px flex gap-1 overflow-x-auto" role="tablist" aria-label="Project sections"
             x-data x-on:keydown.right.prevent="$focus.wrap().next()" x-on:keydown.left.prevent="$focus.wrap().previous()"
             x-on:keydown.home.prevent="$focus.first()" x-on:keydown.end.prevent="$focus.last()">
            @foreach ($tabs as $key => $label)
                <button type="button" role="tab" id="tab-{{ $key }}" aria-controls="tabpanel" tabindex="{{ $tab === $key ? '0' : '-1' }}"
                        wire:click="selectTab('{{ $key }}')" aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                        @class([
                            'whitespace-nowrap border-b-2 px-3 py-2 text-sm transition-colors',
                            'border-felt-700 font-medium text-ink' => $tab === $key,
                            'border-transparent text-ink-soft hover:text-ink' => $tab !== $key,
                        ])>
                    {{ $label }}
                    @if (($tabCounts[$key] ?? 0) > 0)
                        <span class="ml-1 rounded-full bg-line/70 px-1.5 text-xs tabular-nums text-ink-soft">{{ $tabCounts[$key] }}</span>
                    @endif
                </button>
            @endforeach
        </div>
    </div>

    <div role="tabpanel" id="tabpanel" aria-labelledby="tab-{{ $tab }}" tabindex="0" class="focus-visible:outline-none"
         wire:loading.class="opacity-60 transition-opacity" wire:target="selectTab, version">
        @include('livewire.projects.show.'.$tab)
    </div>
</div>
