{{--
    Shared <head> bits for every felt page: favicons and the theme bootstrap.
    The script runs before the stylesheet paints, so a dark-mode user never sees a light flash.
    Preference: the stored choice ("light" / "dark") if the user picked one with the toggle, otherwise the OS setting.
--}}
<link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
<meta name="theme-color" content="#faf8f5" media="(prefers-color-scheme: light)">
<meta name="theme-color" content="#141311" media="(prefers-color-scheme: dark)">
<script>
    (function () {
        var stored = null;
        try { stored = localStorage.getItem('felt-theme'); } catch (e) {}
        var dark = stored ? stored === 'dark' : window.matchMedia('(prefers-color-scheme: dark)').matches;
        document.documentElement.classList.toggle('dark', dark);
    })();
</script>
