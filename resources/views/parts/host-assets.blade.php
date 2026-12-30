{{-- The look and the script of the back office's frame and of the staff's sign-in (cbx-host-* classes, --cbx-host-* properties) --}}
<link rel="stylesheet" href="{{ asset(trim(config('cbx.public_dir'), '/') . '/host/back-office.css') }}?version={{ app(\Rovexo\CbxLaravel\Support\Release::class)->getHostFileVersion('back-office.css') }}">
<script src="{{ asset(trim(config('cbx.public_dir'), '/') . '/host/back-office.js') }}?version={{ app(\Rovexo\CbxLaravel\Support\Release::class)->getHostFileVersion('back-office.js') }}" defer></script>
{{--
    Light or dark: where the page names none (data-bs-theme on <html>), the person's device decides, and it is
    written there before anything is drawn. CBX's screens inside and their Bootstrap read the same attribute, so
    the frame and the screen change together. An application with a switch of its own sets the attribute itself.
--}}
<script>
(() => {
    const root = document.documentElement;
    const dark = window.matchMedia('(prefers-color-scheme: dark)');
    if (root.hasAttribute('data-bs-theme')) {
        return;
    }
    const apply = () => root.setAttribute('data-bs-theme', dark.matches ? 'dark' : 'light');
    apply();
    dark.addEventListener('change', apply);
})();
</script>
