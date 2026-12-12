@props(['text', 'label' => 'Copy'])
{{-- Copies plain text for pasting into Ads Manager / Google Ads. Falls back to a hidden textarea where the
     Clipboard API is unavailable (plain-HTTP installations). --}}
<button type="button" {{ $attributes->class(['inline-flex items-center gap-1 rounded px-1.5 py-0.5 text-xs font-medium text-felt-700 hover:bg-felt-50']) }}
        x-data="{ copied: false, text: @js($text) }"
        x-on:click="
            const done = () => { copied = true; setTimeout(() => copied = false, 1500) };
            const fallback = () => { const t = document.createElement('textarea'); t.value = text; t.setAttribute('readonly', ''); t.style.position = 'fixed'; t.style.opacity = '0'; document.body.appendChild(t); t.select(); document.execCommand('copy'); t.remove(); done() };
            if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(text).then(done, fallback) } else { fallback() }
        ">
    <svg class="h-3.5 w-3.5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><rect x="5" y="5" width="8.5" height="8.5" rx="1.5"/><path d="M10.5 5V3.5A1.5 1.5 0 0 0 9 2H3.5A1.5 1.5 0 0 0 2 3.5V9a1.5 1.5 0 0 0 1.5 1.5H5"/></svg>
    <span x-text="copied ? 'Copied' : @js($label)">{{ $label }}</span>
</button>
