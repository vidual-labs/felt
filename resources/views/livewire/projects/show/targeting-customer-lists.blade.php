@php
    $useLabels = ['exclusion' => 'Exclude from', 'lookalike_seed' => 'Lookalike seed for', 'persona_seed' => 'Seed for'];
    $names = collect($data['personas'] ?? [])->pluck('name', 'id');
@endphp
<section class="card p-5" aria-labelledby="customer-lists-spec-title">
    <div class="flex flex-wrap items-baseline justify-between gap-2">
        <h2 id="customer-lists-spec-title" class="text-lg font-semibold">Customer lists</h2>
        <span class="text-sm text-ink-soft">From the imported customer data · confidential</span>
    </div>
    <p class="muted mt-1">Upload the hashed files to each platform. Build them under Customers: felt does not store them.</p>
    <div class="mt-3 overflow-x-auto">
        <table class="w-full text-left text-sm">
            <thead class="text-ink-soft">
                <tr><th class="py-1.5 pr-4 font-medium">List</th><th class="py-1.5 pr-4 font-medium">Customers</th><th class="py-1.5 pr-4 font-medium">Use</th><th class="py-1.5 font-medium">Files</th></tr>
            </thead>
            <tbody class="divide-y divide-line">
                @foreach ($audiences['lists'] as $list)
                    <tr class="align-top" wire:key="cl-{{ $list['id'] }}">
                        <td class="py-2 pr-4 font-medium">{{ $list['name'] }}</td>
                        <td class="py-2 pr-4 tabular-nums">{{ number_format($list['customers']) }}</td>
                        <td class="py-2 pr-4">
                            @forelse ($list['uses'] as $use)
                                <p>{{ $useLabels[$use['use']] ?? $use['use'] }} {{ collect($use['persona_ids'])->map(fn ($id) => '“'.($names[$id] ?? $id).'”')->implode(', ') }}</p>
                            @empty
                                <p class="text-ink-soft">No persona uses it in this version.</p>
                            @endforelse
                        </td>
                        <td class="py-2">
                            @foreach ($list['files'] as $file)
                                <p><code>{{ $file['file'] }}</code>@if ($file['below_minimum']) <span class="text-warn">· below {{ \App\Enums\Platform::from($file['platform'])->label() }}'s minimum of {{ number_format($file['min_size']) }}</span>@endif</p>
                            @endforeach
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @php $notes = collect($audiences['lists'])->flatMap(fn ($l) => collect($l['files'])->map(fn ($f) => [$f['platform'], $f['notes']]))->unique(fn ($n) => $n[0])->filter(fn ($n) => $n[1] !== []); @endphp
    @if ($notes->isNotEmpty())
        <ul class="mt-3 list-disc space-y-0.5 pl-5 text-sm text-ink-soft">
            @foreach ($notes as [$platform, $platformNotes])
                <li>{{ \App\Enums\Platform::from($platform)->label() }}: {{ implode(' ', $platformNotes) }}</li>
            @endforeach
        </ul>
    @endif
</section>
