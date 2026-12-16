@php use App\Support\SpecFormat as F; @endphp

<dl class="mt-2 grid grid-cols-1 gap-x-4 gap-y-2 text-sm sm:grid-cols-[13rem_1fr]">
    @foreach ($changes as $c)
        <dt class="text-ink-soft">
            @if (isset($sections[$c['section']]))
                <span class="text-ink-faint">{{ $sections[$c['section']] }} ·</span>
            @endif
            {{ $c['label'] }}
        </dt>
        <dd>
            @if ($c['type'] === 'set')
                @foreach ($c['added'] as $item)
                    <span class="mr-1 mb-1 inline-block rounded bg-sourced-bg px-1.5 py-0.5 text-xs text-sourced" title="Added"><span aria-hidden="true">+</span><span class="sr-only">Added:</span> {{ $item['label'] }}</span>
                @endforeach
                @foreach ($c['removed'] as $item)
                    <span class="mr-1 mb-1 inline-block rounded bg-danger-bg px-1.5 py-0.5 text-xs text-danger line-through" title="Removed"><span aria-hidden="true">−</span><span class="sr-only">Removed:</span> {{ $item['label'] }}</span>
                @endforeach
            @else
                <span class="text-ink-soft">{{ F::diffValue($c['field'], $c['from']) }}</span>
                <span aria-hidden="true" class="text-ink-faint">→</span><span class="sr-only">changed to</span>
                <span class="font-medium">{{ F::diffValue($c['field'], $c['to']) }}</span>
            @endif
        </dd>
    @endforeach
</dl>
