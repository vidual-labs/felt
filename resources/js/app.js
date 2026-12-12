/*
 * Theme toggle. The initial class is set inline in partials/head.blade.php before first paint;
 * this only handles clicks and keeps the button label honest.
 * Without a stored choice felt follows the OS setting, live.
 */
const KEY = 'felt-theme';
const media = window.matchMedia('(prefers-color-scheme: dark)');

function stored() {
    try {
        return localStorage.getItem(KEY);
    } catch {
        return null;
    }
}

function apply(dark) {
    document.documentElement.classList.toggle('dark', dark);
    const label = dark ? 'Switch to light mode' : 'Switch to dark mode';
    document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
        button.setAttribute('aria-label', label);
        button.setAttribute('title', label);
    });
}

function current() {
    const choice = stored();
    return choice ? choice === 'dark' : media.matches;
}

document.addEventListener('click', (event) => {
    if (!event.target.closest('[data-theme-toggle]')) {
        return;
    }
    const dark = !document.documentElement.classList.contains('dark');
    try {
        // Picking the OS default again clears the override, so felt keeps following the OS.
        if (dark === media.matches) {
            localStorage.removeItem(KEY);
        } else {
            localStorage.setItem(KEY, dark ? 'dark' : 'light');
        }
    } catch {
        // Storage blocked: the switch still works for this page.
    }
    apply(dark);
});

media.addEventListener('change', () => {
    if (!stored()) {
        apply(media.matches);
    }
});

document.addEventListener('DOMContentLoaded', () => apply(current()));
document.addEventListener('livewire:navigated', () => apply(current()));
