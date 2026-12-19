@php
    $d = $this->diff;
    $s = $d['summary'];
    $sections = ['persona' => 'Persona', 'meta' => 'Meta', 'google' => 'Google', 'linkedin' => 'LinkedIn', 'tiktok' => 'TikTok', 'exclusions' => 'Contributed exclusions', 'project' => 'Project'];
    $diffUrl = route('api.projects.spec.diff', ['project' => $project, 'from' => $d['from']['version'], 'to' => $d['to']['version']]);
    $parts = array_filter([
        $s['personas_changed'] > 0 ? $s['personas_changed'].' '.str('persona')->plural($s['personas_changed']).' changed' : null,
        $s['personas_added'] > 0 ? $s['personas_added'].' added' : null,
        $s['personas_removed'] > 0 ? $s['personas_removed'].' removed' : null,
        $s['warnings_added'] > 0 ? $s['warnings_added'].' new '.str('warning')->plural($s['warnings_added']) : null,
        $s['warnings_resolved'] > 0 ? $s['warnings_resolved'].' '.str('warning')->plural($s['warnings_resolved']).' resolved' : null,
    ]);
@endphp

<section class="card mb-8 overflow-hidden" aria-labelledby="spec-diff-title">
    <header class="flex flex-wrap items-start justify-between gap-3 border-b border-line px-5 py-4">
        <div>
            <h2 id="spec-diff-title" class="text-xl font-semibold">Changes from v{{ $d['from']['version'] }} to v{{ $d['to']['version'] }}</h2>
            <p class="muted">{{ $parts !== [] ? implode(' · ', $parts) : 'Same personas, no changed warnings.' }}</p>
        </div>
        <button type="button" wire:click="$set('compare', 0)" class="btn-secondary">Hide comparison</button>
    </header>

    <div class="space-y-6 px-5 py-4">
        @if (! $s['has_changes'])
            <p class="text-sm text-ink-soft">No differences in targeting between v{{ $d['from']['version'] }} and v{{ $d['to']['version'] }}.</p>
        @endif

        @if ($d['project_changes'] !== [])
            <div>
                <h3 class="section-title font-sans">Project</h3>
                @include('livewire.projects.show.spec-diff-changes', ['changes' => $d['project_changes'], 'sections' => []])
            </div>
        @endif

        @foreach ($d['personas'] as $p)
            @continue($p['status'] === 'unchanged')
            <div wire:key="diff-{{ $p['status'] }}-{{ $p['id'] ?? $p['previous_id'] }}" class="border-t border-line pt-4 first:border-t-0 first:pt-0">
                <div class="flex flex-wrap items-center gap-2">
                    <h3 class="font-sans text-base font-semibold">{{ $p['name'] }}</h3>
                    @if ($p['status'] === 'added')
                        <span class="badge bg-sourced-bg text-sourced">new in v{{ $d['to']['version'] }}</span>
                    @elseif ($p['status'] === 'removed')
                        <span class="badge bg-danger-bg text-danger">not in v{{ $d['to']['version'] }}</span>
                    @else
                        <span class="badge bg-info-bg text-info">{{ count($p['changes']) }} {{ str('change')->plural(count($p['changes'])) }}</span>
                    @endif
                    @if ($p['is_negative'])
                        <span class="badge bg-danger-bg text-danger">negative persona</span>
                    @endif
                </div>
                @if ($p['previous_name'] !== null)
                    <p class="mt-0.5 text-xs text-ink-soft">Previously “{{ $p['previous_name'] }}”.</p>
                @elseif ($p['matched_by'] === 'name')
                    <p class="mt-0.5 text-xs text-ink-soft">Personas were regenerated; matched to v{{ $d['from']['version'] }} by name.</p>
                @endif
                @if ($p['changes'] !== [])
                    @include('livewire.projects.show.spec-diff-changes', ['changes' => $p['changes'], 'sections' => $sections])
                @endif
            </div>
        @endforeach

        @if ($s['personas_unchanged'] > 0)
            <p class="text-xs text-ink-soft">{{ $s['personas_unchanged'] }} {{ str('persona')->plural($s['personas_unchanged']) }} unchanged.</p>
        @endif

        @if ($d['warnings']['added'] !== [] || $d['warnings']['resolved'] !== [])
            <div class="border-t border-line pt-4">
                <h3 class="section-title font-sans">Warnings</h3>
                <ul class="mt-2 space-y-1.5 text-sm">
                    @foreach ($d['warnings']['added'] as $w)
                        <li><span class="font-medium text-warn">New:</span> {{ $w['message'] }}</li>
                    @endforeach
                    @foreach ($d['warnings']['resolved'] as $w)
                        <li class="text-ink-soft"><span class="font-medium text-sourced">Resolved:</span> {{ $w['message'] }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>

    <p class="flex flex-wrap items-center gap-x-2 border-t border-line px-5 py-3 text-xs text-ink-soft">
        <span>This comparison in the API:</span>
        <code class="min-w-0 break-all rounded bg-paper px-1.5 py-0.5 font-mono text-ink">{{ $diffUrl }}</code>
        <x-copy-button :text="$diffUrl" label="Copy URL" />
    </p>
</section>
