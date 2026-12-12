<form wire:submit="login" class="card space-y-4 p-6">
    <div>
        <label for="email" class="field-label">Email</label>
        <input id="email" type="email" wire:model="email" class="input" autocomplete="username" autofocus required>
        @error('email') <p class="field-error">{{ $message }}</p> @enderror
    </div>
    <div>
        <label for="password" class="field-label">Password</label>
        <input id="password" type="password" wire:model="password" class="input" autocomplete="current-password" required>
        @error('password') <p class="field-error">{{ $message }}</p> @enderror
    </div>
    <label class="flex items-center gap-2 text-sm text-ink-soft">
        <input type="checkbox" wire:model="remember" class="rounded border-line-strong text-felt-700">
        Keep me signed in
    </label>
    <button type="submit" class="btn-primary w-full" wire:loading.attr="disabled">
        <span wire:loading.remove wire:target="login">Sign in</span>
        <span wire:loading wire:target="login">Signing in…</span>
    </button>
    <p class="text-center text-xs text-ink-faint">No account? Ask the agency admin to run <code class="font-mono">php artisan felt:user</code>.</p>
</form>
