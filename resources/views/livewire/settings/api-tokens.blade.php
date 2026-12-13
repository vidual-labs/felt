<div class="max-w-3xl">
    <h1 class="text-3xl font-semibold">API tokens</h1>
    <p class="muted mt-1">Other vidual labs tools read targeting specs with a token. Tokens can only read specs.</p>

    <form wire:submit="create" class="card mt-6 flex flex-wrap items-end gap-3 p-5">
        <div class="min-w-60 flex-1">
            <label for="token-name" class="field-label">Token name</label>
            <input id="token-name" type="text" wire:model="name" class="input" placeholder="e.g. vigilo production">
            @error('name') <p class="field-error">{{ $message }}</p> @enderror
        </div>
        <button type="submit" class="btn-primary">Create token</button>
    </form>

    @if ($plainToken)
        <div class="mt-4 rounded-md border border-felt-100 bg-felt-50 p-4" role="status">
            <p class="text-sm font-medium text-felt-800">Copy this token now. It will not be shown again.</p>
            <div class="mt-2 flex items-center gap-2" x-data="{ copied: false }">
                <code class="block flex-1 overflow-x-auto rounded bg-card px-3 py-2 font-mono text-sm">{{ $plainToken }}</code>
                <button type="button" class="btn-secondary" x-on:click="navigator.clipboard.writeText(@js($plainToken)); copied = true; setTimeout(() => copied = false, 2000)">
                    <span x-show="! copied">Copy</span><span x-show="copied" x-cloak>Copied</span>
                </button>
            </div>
            <p class="mt-3 text-xs text-ink-soft">Usage:</p>
            <pre class="mt-1 overflow-x-auto rounded bg-card px-3 py-2 font-mono text-xs">curl -H "Authorization: Bearer {{ $plainToken }}" \
     -H "Accept: application/json" \
     {{ url('/api/projects/{project-id}/spec') }}</pre>
        </div>
    @endif

    <div class="card mt-6 overflow-hidden">
        <table class="w-full text-left text-sm">
            <thead class="border-b border-line bg-paper text-xs text-ink-soft">
                <tr>
                    <th scope="col" class="px-4 py-2.5 font-medium">Name</th>
                    <th scope="col" class="px-4 py-2.5 font-medium">Created</th>
                    <th scope="col" class="px-4 py-2.5 font-medium">Last used</th>
                    <th scope="col" class="px-4 py-2.5 font-medium">Expires</th>
                    <th scope="col" class="px-4 py-2.5"><span class="sr-only">Actions</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-line">
                @forelse ($this->tokens as $token)
                    <tr wire:key="token-{{ $token->id }}">
                        <td class="px-4 py-3 font-medium">{{ $token->name }}</td>
                        <td class="px-4 py-3 text-ink-soft">{{ $token->created_at?->format('Y-m-d') }}</td>
                        <td class="px-4 py-3 text-ink-soft">{{ $token->last_used_at?->diffForHumans() ?? 'Never' }}</td>
                        <td class="px-4 py-3 text-ink-soft">{{ $token->expires_at?->format('Y-m-d') ?? 'Never' }}</td>
                        <td class="px-4 py-3 text-right">
                            <button type="button" wire:click="revoke({{ $token->id }})" wire:confirm="Revoke “{{ $token->name }}”? Tools using it lose access immediately." class="text-sm text-danger hover:underline">Revoke</button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-8 text-center text-ink-soft">No tokens yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
